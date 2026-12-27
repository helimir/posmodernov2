<?php

namespace App\Domain\Fiscal;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Fiscal\ValueObjects\DeliveryOutcome;
use App\Domain\Fiscal\ValueObjects\DeliveryRecipient;
use App\Jobs\DeliverReceipt;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Connection;

/**
 * La ENTREGA del comprobante al cliente.
 *
 * REGLA que fija esta clase: *la entrega la hace el EMISOR, no el canal
 * fiscal*. El canal fiscal (el Portal, la imprenta) emite y consolida; la
 * entrega al cliente es otro acto, con otro destinatario y otro acuse. Por
 * eso `LocalPrinterProvider::deliver()` sigue lanzando: un acuse de entrega
 * de ese canal mentiria sobre lo que hizo.
 *
 * Y EL DESTINATARIO ES EL CLIENTE, con su correo. El CONSUMIDOR FINAL no
 * tiene correo (lo que declara es su documento), y un cliente sin correo no
 * tiene donde recibir el comprobante: en ese caso NO se intenta la entrega y
 * NO se escribe acuse, porque un acuse que no describe ninguna entrega es
 * peor que un error.
 *
 * Y EL ACUSE ES EL DE TODOS (F3-76): esta clase NO tiene tabla propia. El
 * comprobante es un documento mas que se entrega, y su acuse vive en la tabla
 * general (`document_deliveries`), con su tipo de documento
 * (`fiscal_document`) y su tipo de mensaje (`receipt`). Un acuse es una cosa,
 * y una cosa vive en una tabla.
 *
 * Y EL REENVIO ES UN SEGUNDO MENSAJE: un acuse resuelto (`sent` o `dead`) es
 * un HECHO, y la base de datos prohibe editarlo. Por eso el reenvio de un
 * comprobante ya entregado NO re-arma su acuse: abre otro, con su propio tipo
 * de mensaje (`receipt_resend_N`), y el anterior se queda como esta. Asi el
 * historico dice las DOS cosas: que salio, y que se volvio a mandar.
 *
 * Y LA ENTREGA SE DECIDE CUANDO EL DOCUMENTO SE EMITE, no en el cobro: un
 * borrador no es un comprobante, y un borrador no se entrega. La costura es
 * la emision (`FiscalIssuanceCoordinator`).
 *
 * Y EL ESTADO DEL ACUSE DICE SOLO LO QUE EL TRANSPORTE SABE: `sent` (lo
 * acepto) y NUNCA `delivered`, porque no hay confirmacion de entrega. La
 * columna `delivered_at` queda en `null` siempre, y el `CHECK` del esquema lo
 * prohibe.
 *
 * Y EL ACUSE TIENE LEASE, COMO LOS TRABAJOS DE IMPRESION: si el proceso muere
 * entre el reclamo y el envio, el lease caduca y el acuse vuelve a estar
 * disponible. Sin lease, un `sending` es un callejon sin salida.
 *
 * Y LOS INTENTOS TIENEN TOPE: un acuse que falla una y otra vez no se
 * reintenta PARA SIEMPRE. Al tope, el acuse queda `dead`: no se reintenta y
 * no se pierde en silencio, queda escrito y a la vista.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: la entrega ocurre EN SEGUNDO
 * PLANO (el trabajador de la cola, y el comando que la reprise), y su fallo
 * NO lo ve ninguna persona: lo ve el operador en la consola o en el log. Por
 * eso su frase viaja en el `detail` del codigo, que es texto libre, y no en
 * el catalogo. El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una
 * persona puede leer en una pantalla es copy; una frase que solo ve el
 * operador en la consola o en el log es un diagnostico.
 *
 * @frases diagnostico
 */
final readonly class ReceiptDelivery
{
    /**
     * El TIPO DE DOCUMENTO del acuse: el COMPROBANTE FISCAL.
     *
     * Y ES EL NOMBRE DE LA TABLA, como el del aviso del alta
     * (`enrollment_request`): el tipo dice de que fila del negocio habla el
     * acuse, no que clase de comprobante es.
     */
    public const TIPO_DOCUMENTO = 'fiscal_document';

    /**
     * El TIPO DE MENSAJE del acuse: el CORREO DEL COMPROBANTE.
     *
     * Y EL MENSAJE ENTRA EN LA CLAVE del acuse: un documento puede tener
     * VARIOS mensajes por el mismo canal (este y sus reenvios), y cada uno
     * necesita su fila para decir SI LLEGO.
     */
    public const TIPO_MENSAJE = 'receipt';

    /**
     * El TIPO DE MENSAJE del REENVIO: el mismo correo, otra vez.
     */
    public const TIPO_MENSAJE_REENVIO = 'receipt_resend';

    public function __construct(
        private Connection $connection,
        private DocumentDelivery $delivery,
        private Dispatcher $bus,
    ) {}

    /**
     * La ENTREGA AUTOMATICA: la que se dispara al emitir el comprobante.
     *
     * Y NO REPITE UNA ENTREGA YA HECHA: el reproductor se puede pasar cada
     * cinco minutos, y reenviar sin que nadie lo pida es mandar el correo dos
     * veces.
     */
    public function schedule(int $documentId): DeliveryOutcome
    {
        if (! $this->habilitada()) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::APAGADO,
                'La entrega del comprobante esta apagada: no se envia ningun correo.'
            );
        }

        $documento = $this->documentoEmitido($documentId);

        if ($documento === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::NO_EMITIDO,
                'El comprobante todavia no esta emitido: no se entrega.'
            );
        }

        $recipient = $this->recipient($documento);

        if ($recipient === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::SIN_DESTINATARIO,
                'El comprobante no tiene destinatario: el cliente no tiene correo.'
            );
        }

        $acuse = $this->acuse($documento, $recipient, false);

        if ((string) $acuse->status === DocumentDelivery::ESTADO_SENT) {
            return DeliveryOutcome::yaEnviado(
                $recipient->channel,
                $recipient->address,
                (int) $acuse->id,
                'El comprobante ya se entrego antes: no se vuelve a enviar solo.'
            );
        }

        return $this->encola($acuse, $recipient, false);
    }

    /**
     * El REENVIO: el ACTO EXPLICITO de quien lo pide.
     *
     * Y ES DISTINTO DE LA ENTREGA AUTOMATICA: el reenvio vuelve a mandar un
     * comprobante que YA se entrego, porque el cliente dice que no le
     * llego. Es una decision de quien esta en el mostrador, y queda en el
     * acuse como un mensaje mas.
     */
    public function resend(int $documentId): DeliveryOutcome
    {
        if (! $this->habilitada()) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::APAGADO,
                'La entrega del comprobante esta apagada: no se envia ningun correo.'
            );
        }

        $documento = $this->documentoEmitido($documentId);

        if ($documento === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::NO_EMITIDO,
                'El comprobante todavia no esta emitido: no se entrega.'
            );
        }

        $recipient = $this->recipient($documento);

        if ($recipient === null) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::SIN_DESTINATARIO,
                'El comprobante no tiene destinatario: el cliente no tiene correo.'
            );
        }

        $acuse = $this->acuse($documento, $recipient, true);

        return $this->encola($acuse, $recipient, true);
    }

    /**
     * REPRODUCE la entrega que quedo sin enviar.
     *
     * Y EL ACUSE QUE HAY ES EL QUE SE REARMA: si el reenvio quedo a medias y
     * el primer envio ya salio, el que hay que repetir es el reenvio. Y si no
     * hay acuse, el proceso murio entre la emision y el acuse: se abre el del
     * primer envio.
     */
    public function reproducir(int $documentId): DeliveryOutcome
    {
        $acuse = $this->delivery->acusePendiente(
            self::TIPO_DOCUMENTO,
            $documentId,
            DocumentDelivery::CANAL_CORREO
        );

        if ($acuse === null) {
            return $this->schedule($documentId);
        }

        $rearmado = $this->delivery->rearmar((int) $acuse->id, (string) $acuse->address);

        if (! $rearmado) {
            return $this->enCurso($acuse, new DeliveryRecipient(
                channel: (string) $acuse->channel,
                address: (string) $acuse->address,
            ));
        }

        $this->bus->dispatch(new DeliverReceipt((int) $acuse->id));

        return DeliveryOutcome::encolado(
            (string) $acuse->channel,
            (string) $acuse->address,
            (int) $acuse->id
        );
    }

    /**
     * El RECIPIENTE: el cliente del comprobante, con su correo.
     *
     * Y SIN CORREO NO HAY RECIPIENTE: el consumidor final no lo tiene (lo que
     * declara es su documento), y un cliente sin correo no tiene donde
     * recibir el comprobante.
     */
    public function recipient(object $documento): ?DeliveryRecipient
    {
        if ($documento->customer_id === null) {
            return null;
        }

        $correo = $this->connection->table('customers')
            ->where('id', (int) $documento->customer_id)
            ->value('email');

        if (! is_string($correo) || trim($correo) === '') {
            return null;
        }

        return new DeliveryRecipient(
            channel: DocumentDelivery::CANAL_CORREO,
            address: trim($correo),
        );
    }

    /**
     * El ACUSE tal como esta AHORA, para quien lo consulta.
     *
     * Y ES LA FORMA DE VER UN ACUSE MUERTO: el estado `dead` con su motivo
     * dice que se agotaron los intentos y que el comprobante no llego al
     * cliente. Un acuse que se muere en silencio es un comprobante que se
     * pierde en silencio.
     */
    public function acuseDe(int $deliveryId): ?object
    {
        return $this->delivery->acuseDe($deliveryId);
    }

    /**
     * El DOCUMENTO EMITIDO, o `null` si no lo esta.
     */
    private function documentoEmitido(int $documentId): ?object
    {
        $documento = $this->connection->table('fiscal_documents')
            ->where('id', $documentId)
            ->first();

        if ($documento === null || (string) $documento->status !== 'issued') {
            return null;
        }

        return $documento;
    }

    /**
     * El ACUSE del documento y el canal, CREANDO el que no existe.
     *
     * Y EL TIPO DE MENSAJE es el del primer envio, o el del REENVIO: un
     * acuse resuelto es un hecho y no se re-arma, asi que el reenvio abre su
     * propia fila (con su tipo de mensaje), y el anterior se queda como esta.
     */
    private function acuse(object $documento, DeliveryRecipient $recipient, bool $reenvio): object
    {
        $mensajeDelReenvio = $reenvio
            ? $this->tipoDelReenvio((int) $documento->id)
            : null;

        return $this->delivery->abrir(
            self::TIPO_DOCUMENTO,
            (int) $documento->id,
            DocumentDelivery::CANAL_CORREO,
            $mensajeDelReenvio ?? self::TIPO_MENSAJE,
            $recipient->address
        );
    }

    /**
     * Pone el acuse EN ESPERA y encola el trabajo que lo envia.
     *
     * Y EL RE-ARMO ESTA GUARDADO POR EL ESTADO DEL ACUSE: un acuse ya
     * entregado o ya muerto NO se re-arma (es un hecho), y el que esta en
     * curso con su lease EN VIGOR tampoco (ese trabajo lo tiene).
     */
    private function encola(object $acuse, DeliveryRecipient $recipient, bool $reenvio): DeliveryOutcome
    {
        $rearmado = $this->delivery->rearmar((int) $acuse->id, $recipient->address);

        if (! $rearmado) {
            return $this->enCurso($acuse, $recipient);
        }

        $this->bus->dispatch(new DeliverReceipt((int) $acuse->id));

        return DeliveryOutcome::encolado(
            $recipient->channel,
            $recipient->address,
            (int) $acuse->id
        );
    }

    /**
     * Lo que pasa cuando el acuse NO se puede re-armar.
     *
     * Y EL MOTIVO ES EL REAL: un acuse `sent` no esta "en curso", y un acuse
     * `dead` no se reintenta. Decir "en curso" para los dos seria mentirle
     * a quien esta en el mostrador.
     */
    private function enCurso(object $acuse, DeliveryRecipient $recipient): DeliveryOutcome
    {
        $estado = (string) $this->delivery->acuseDe((int) $acuse->id)?->status;

        if ($estado === DocumentDelivery::ESTADO_SENT) {
            return DeliveryOutcome::yaEnviado(
                $recipient->channel,
                $recipient->address,
                (int) $acuse->id,
                'El comprobante ya se entrego antes: no se vuelve a enviar solo.'
            );
        }

        if ($estado === DocumentDelivery::ESTADO_MUERTO) {
            return DeliveryOutcome::sinEntrega(
                DeliveryOutcome::MUERTO,
                'Se agotaron los intentos de entrega de este comprobante: no se reintenta solo. '
                .'Reenvialo a mano.'
            );
        }

        return DeliveryOutcome::enCurso(
            $recipient->channel,
            $recipient->address,
            (int) $acuse->id,
            'La entrega ya esta en curso: el correo se esta enviando ahora mismo.'
        );
    }

    /**
     * El TIPO DE MENSAJE del reenvio: el numero del reenvio, o `null` si el
     * acuse del primer envio NO esta resuelto.
     *
     * Y `null` ES EL RE-ARMO: un acuse pendiente o fallido no es un hecho, y
     * el reenvio es un intento mas del MISMO acuse.
     *
     * Y NUMERADO, porque el acuse entregado es un hecho y no se re-arma: cada
     * reenvio es un mensaje MAS, con su fila. El numero dice cuantos han
     * salido, y asi el historico se lee entero.
     */
    private function tipoDelReenvio(int $documentId): ?string
    {
        $acuse = $this->delivery->acuseDelDocumento(
            self::TIPO_DOCUMENTO,
            $documentId,
            DocumentDelivery::CANAL_CORREO,
            self::TIPO_MENSAJE
        );

        if ($acuse === null || ! in_array(
            (string) $acuse->status,
            [DocumentDelivery::ESTADO_SENT, DocumentDelivery::ESTADO_MUERTO],
            true
        )) {
            return null;
        }

        $previos = $this->connection->table('document_deliveries')
            ->where('document_type', self::TIPO_DOCUMENTO)
            ->where('document_id', $documentId)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->pluck('message_type')
            ->filter(static fn (string $tipo): bool => str_starts_with($tipo, self::TIPO_MENSAJE_REENVIO))
            ->count();

        return self::TIPO_MENSAJE_REENVIO.'_'.($previos + 1);
    }

    /**
     * ¿La entrega esta HABILITADA?
     *
     * Y EL INTERRUPTOR NO ES EL DE LA EMISION: apagar la emision no apaga
     * la entrega de un comprobante que YA esta emitido. Un documento emitido
     * es un hecho, y su entrega no depende de que se emitan mas.
     */
    private function habilitada(): bool
    {
        return (bool) config('fiscal.delivery_enabled', true);
    }
}
