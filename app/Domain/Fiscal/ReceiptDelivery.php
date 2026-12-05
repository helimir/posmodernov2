<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\ValueObjects\DeliveryOutcome;
use App\Domain\Fiscal\ValueObjects\DeliveryReceipt;
use App\Domain\Fiscal\ValueObjects\DeliveryRecipient;
use App\Domain\Fiscal\ValueObjects\ProviderStatus;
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
 * Y EL ACUSE ES UNA FILA POR DOCUMENTO Y CANAL: el estado de la entrega de
 * ese comprobante por ese canal, con sus intentos dentro. El reenvio es un
 * intento MAS del mismo acuse, no un acuse nuevo.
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
     * El CANAL de la entrega: el correo.
     *
     * Y ES GENERICO POR DISEÑO: el acuse lo dice, y asi el sistema no tiene
     * que adivinar por donde se entrego. Hoy solo hay un canal (el correo);
     * el SMS y el Whatsapp son otra cosa, y no se inventan aqui.
     */
    public const CANAL_CORREO = 'email';

    /**
     * La entrega esta DECIDIDA y todavia no se ha enviado.
     */
    public const ESTADO_PENDIENTE = 'pending';

    /**
     * Un trabajo ha RECLAMADO el acuse y esta enviando.
     */
    public const ESTADO_SENDING = 'sending';

    /**
     * El TRANSPORTE acepto el envio.
     */
    public const ESTADO_SENT = 'sent';

    /**
     * El TRANSPORTE rechazo el envio, y el motivo quedo escrito.
     */
    public const ESTADO_FAILED = 'failed';

    /**
     * Se AGOTARON los intentos: el acuse no se reintenta y no se pierde en
     * silencio.
     */
    public const ESTADO_MUERTO = 'dead';

    /**
     * El TOPE de intentos AUTOMATICOS de una entrega.
     *
     * Y ES UN TOPE, NO UN INFINITO: sin el, un transporte caido reintentaria
     * cada cinco minutos, para siempre. Al tope el acuse queda `dead`, con su
     * motivo, y el reenvio es un ACTO HUMANO (el que decide si el cliente lo
     * recibe otra vez).
     */
    public const MAX_INTENTOS = 5;

    /**
     * El PLAZO del lease: mientras expira, un trabajo tiene el acuse.
     *
     * Y SON CINCO MINUTOS: es lo que tarda un envio de correo, y es lo que
     * tarda el reproductor en volver a mirar. Un lease mas corto haria que un
     * envio lento se duplicara; uno mas largo dejaria un acuse `sending` mas
     * tiempo sin poder reintentarse.
     */
    public const LEASE_SEGUNDOS = 300;

    public function __construct(
        private Connection $connection,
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

        $acuse = $this->acuse($documento, $recipient);

        if ((string) $acuse->status === self::ESTADO_SENT) {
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
     * acuse como un intento mas.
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

        $acuse = $this->acuse($documento, $recipient);

        return $this->encola($acuse, $recipient, true);
    }

    /**
     * RECLAMA el acuse para enviarlo.
     *
     * Y EL RECLAMO ES ATOMICO: el estado pasa a `sending` en una sola
     * sentencia, y solo la que lo cambia envia. Dos trabajos del mismo acuse
     * (el automatico y el reenvio, o dos pasadas del reproductor) no pueden
     * mandar el mismo correo dos veces.
     *
     * Y RECLAMA TAMBIEN EL ACUSE CUYO LEASE CADUCO: si el proceso murio en
     * pleno envio, el acuse se queda en `sending` con el lease vencido, y
     * sin este reclamo seria un callejon sin salida.
     *
     * Y DEVUELVE `null` cuando el acuse no se puede reclamar: ya se envio, o
     * ya lo tiene otro trabajo con su lease en vigor.
     */
    public function claim(int $deliveryId): ?object
    {
        $reclamado = $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->where(function ($consulta): void {
                $consulta->where('status', self::ESTADO_PENDIENTE)
                    ->orWhere(function ($consulta): void {
                        $consulta->where('status', self::ESTADO_SENDING)
                            ->whereNotNull('lease_expires_at')
                            ->where('lease_expires_at', '<', now());
                    });
            })
            ->update([
                'status' => self::ESTADO_SENDING,
                'attempts' => $this->connection->raw('attempts + 1'),
                // El LEASE: mientras expira, este trabajo tiene el acuse.
                'lease_expires_at' => now()->addSeconds(self::LEASE_SEGUNDOS),
                'updated_at' => now(),
            ]);

        if ($reclamado === 0) {
            return null;
        }

        return $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->first();
    }

    /**
     * El ACUSE del envio: el transporte lo acepto.
     *
     * Y EL ESTADO ES `sent`, NUNCA `delivered`: no hay confirmacion de
     * entrega, asi que `delivered_at` queda en `null` y el `CHECK` del esquema
     * lo prohibe.
     */
    public function markSent(int $deliveryId): DeliveryReceipt
    {
        $acuse = $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->first();

        if ($acuse === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_ACUSE_INEXISTENTE, [
                'detail' => "El acuse de entrega {$deliveryId} no existe.",
            ]);
        }

        $instante = now()->toDateTimeImmutable();

        $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status' => self::ESTADO_SENT,
                'sent_at' => $instante,
                'failed_at' => null,
                'failure_reason' => null,
                // El lease se cae: el acuse ya no lo tiene nadie.
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);

        return new DeliveryReceipt(
            channel: (string) $acuse->channel,
            address: (string) $acuse->address,
            status: new ProviderStatus(self::ESTADO_SENT, null, false),
            sentAt: $instante,
            // Y LA ENTREDA REAL NO SE CONFIRMA: no hay quien la confirme, asi
            // que el instante de la entrega es `null` y no se inventa.
            deliveredAt: null,
        );
    }

    /**
     * El ACUSE del fallo: el transporte no lo acepto, y el motivo queda.
     *
     * Y AL TOPE DE INTENTOS EL ACUSE QUEDA MUERTO: no se reintenta mas (el
     * reproductor lo saltaria) y no se pierde en silencio, queda escrito con
     * su motivo. El reenvio a mano es la unica salida, y es un acto de quien
     * esta en el mostrador.
     */
    public function markFailed(int $deliveryId, string $reason): void
    {
        $acuse = $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->first();

        if ($acuse === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_ACUSE_INEXISTENTE, [
                'detail' => "El acuse de entrega {$deliveryId} no existe.",
            ]);
        }

        $motivo = $reason === ''
            ? 'El transporte no acepto el envio y no dijo por que.'
            : $reason;

        $intentos = (int) $acuse->attempts;

        if ($intentos >= self::MAX_INTENTOS) {
            $this->connection->table('fiscal_document_deliveries')
                ->where('id', $deliveryId)
                ->update([
                    'status' => self::ESTADO_MUERTO,
                    'failed_at' => now(),
                    'failure_reason' => 'Se agotaron los '.$intentos.' intentos de entrega. '
                        .'Ultimo motivo: '.rtrim($motivo, '.')
                        .'. El comprobante no llego al cliente: reenvialo a mano.',
                    'lease_expires_at' => null,
                    'updated_at' => now(),
                ]);

            return;
        }

        $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->update([
                'status' => self::ESTADO_FAILED,
                'failed_at' => now(),
                'failure_reason' => $motivo,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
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
            channel: self::CANAL_CORREO,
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
        return $this->connection->table('fiscal_document_deliveries')
            ->where('id', $deliveryId)
            ->first();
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
     * Y LA CREACION ES ATOMICA: el `ON CONFLICT` de PostgreSQL no deja dos
     * acuses del mismo documento y canal, que seria una segunda verdad sobre
     * la misma entrega.
     */
    private function acuse(object $documento, DeliveryRecipient $recipient): object
    {
        $this->connection->statement(
            <<<'SQL'
                INSERT INTO fiscal_document_deliveries
                    (fiscal_document_id, channel, address, status, attempts, created_at, updated_at)
                VALUES (?, ?, ?, ?, 0, ?, ?)
                ON CONFLICT (fiscal_document_id, channel) DO NOTHING
            SQL,
            [
                (int) $documento->id,
                $recipient->channel,
                $recipient->address,
                self::ESTADO_PENDIENTE,
                now(),
                now(),
            ]
        );

        $acuse = $this->connection->table('fiscal_document_deliveries')
            ->where('fiscal_document_id', (int) $documento->id)
            ->where('channel', $recipient->channel)
            ->first();

        if ($acuse === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_ACUSE_NO_ESCRITO, [
                'detail' => "El acuse de entrega del comprobante {$documento->id} no se pudo escribir.",
            ]);
        }

        return $acuse;
    }

    /**
     * Pone el acuse EN ESPERA y encola el trabajo que lo envia.
     *
     * Y EL `UPDATE` ESTA GUARDADO POR EL ESTADO DE ORIGEN: un acuse ya
     * entregado o ya en curso NO se re-arma, y en ese caso NO se despacha
     * nada. Sin la guarda, un `UPDATE` a pelo re-armaba un acuse `sent` y
     * mandaba el mismo correo dos veces.
     *
     * Y LA GUARDA TIENE DOS PUERTAS, porque las dos decisiones son distintas:
     *
     *  - la entrega AUTOMATICA solo re-arma lo que esta PENDIENTE o lo que
     *    FALLO (o lo que tiene el lease CADUCADO): lo que ya se entrego no se
     *    vuelve a enviar solo;
     *  - el REENVIO re-arma tambien lo que ya se entrego (el cliente dice que
     *    no le llego) y lo que quedo MUERTO (el reenvio es la salida del
     *    tope de intentos). Pero NO lo que esta EN CURSO: ese ya se esta
     *    mandando.
     *
     * @param  bool  $reenvio  `true` cuando es el ACTO EXPLICITO de quien lo
     *                         pide, y `false` cuando es la entrega
     *                         automatica.
     */
    private function encola(object $acuse, DeliveryRecipient $recipient, bool $reenvio): DeliveryOutcome
    {
        $origenes = $reenvio
            ? [
                self::ESTADO_PENDIENTE,
                self::ESTADO_FAILED,
                self::ESTADO_MUERTO,
                self::ESTADO_SENT,
            ]
            : [
                self::ESTADO_PENDIENTE,
                self::ESTADO_FAILED,
            ];

        $actualizadas = $this->connection->table('fiscal_document_deliveries')
            ->where('id', (int) $acuse->id)
            ->where(function ($consulta) use ($origenes): void {
                $consulta->whereIn('status', $origenes)
                    ->orWhere(function ($consulta): void {
                        // El acuse EN CURSO cuyo LEASE CADUCO: el proceso
                        // murio en pleno envio y lo vuelve a recoger el
                        // reproductor.
                        $consulta->where('status', self::ESTADO_SENDING)
                            ->whereNotNull('lease_expires_at')
                            ->where('lease_expires_at', '<', now());
                    });
            })
            ->update([
                'status' => self::ESTADO_PENDIENTE,
                'address' => $recipient->address,
                'sent_at' => null,
                'failed_at' => null,
                'failure_reason' => null,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);

        if ($actualizadas === 0) {
            // El acuse cambio de estado entre la lectura y el `UPDATE`: otro
            // proceso lo tiene, o ya se entrego. NO se re-arma y NO se
            // despacha: el cliente no puede recibir el mismo correo dos
            // veces.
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
        $estado = (string) $this->connection->table('fiscal_document_deliveries')
            ->where('id', (int) $acuse->id)
            ->value('status');

        if ($estado === self::ESTADO_SENT) {
            return DeliveryOutcome::yaEnviado(
                $recipient->channel,
                $recipient->address,
                (int) $acuse->id,
                'El comprobante ya se entrego antes: no se vuelve a enviar solo.'
            );
        }

        if ($estado === self::ESTADO_MUERTO) {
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
