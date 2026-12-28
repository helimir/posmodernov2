<?php

namespace App\Domain\Quotation;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Exceptions\DomainException;
use App\Jobs\DeliverQuotationMail;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Connection;
use Throwable;

/**
 * LA ENTREGA de la cotizacion al cliente: el correo con el enlace a su papel.
 *
 * REGLA que fija esta clase: *el correo de la cotizacion deja ACUSE, y el
 * acuse es el GENERAL*. Una fila por (documento, canal, mensaje) en
 * `document_deliveries`, que dice si el TRANSPORTE lo acepto y con que
 * resultado.
 *
 * Y POR QUE NO UNA TABLA PROPIA: un acuse es una cosa, y una cosa vive en
 * una tabla. La machinery del acuse (el reclamo atomico, el lease, el tope de
 * intentos, el append-only) ya esta hecha (F3-73 y F3-76), y el correo de la
 * cotizacion la ADOPTA: no inventa ni una tabla ni una clase de acuse.
 *
 * Y LOS DOS TIPOS, Y POR QUE SON ESTOS:
 *
 *  - el TIPO DE DOCUMENTO es `quotation`: el puntero a la fila de la que
 *    habla el acuse, y esa fila es una cotizacion (la tabla `quotations`). El
 *    tipo dice DE QUE FILLA del negocio habla, no que clase de documento es;
 *  - el TIPO DE MENSAJE es `quotation_email`: QUE MENSAJE salio. El mensaje
 *    entra en la clave porque un documento puede tener VARIOS mensajes por el
 *    mismo canal (este y sus reenvios), y cada uno necesita su fila para
 *    decir SI LLEGO.
 *
 * Y EL CORREO NO ES LA PUERTA: si el transporte lo rechaza, la cotizacion
 * SIGUE EXISTIENDO (el correo es un EFECTO del documento, no el documento) y
 * el fallo queda en el acuse, no en un 500. Un correo que se pierde no puede
 * tirar la oferta.
 *
 * Y EL REENVIO ES UN SEGUNDO MENSAJE: un acuse resuelto (`sent` o `dead`) es
 * un HECHO, y la base de datos prohibe editarlo. Por eso el reenvio NO
 * re-arma el acuse del primer envio: abre otro, con su propio tipo de
 * mensaje (`quotation_email_resend_N`), y el anterior se queda como esta. Asi
 * el historico dice las DOS cosas: que salio, y que se volvio a mandar.
 *
 * Y EL ACUSE SE ESCRIBE ANTES DE ENCOLAR: si el proceso muere entre las dos
 * cosas, el acuse queda y dice que el correo no ha salido. Al reves, un
 * correo que se decidio y no llego a la cola no deja rastro, y se pierde en
 * silencio.
 */
final readonly class QuotationDelivery
{
    /**
     * El TIPO de documento del acuse: la cotizacion (la tabla `quotations`).
     *
     * Y ES EL NOMBRE DE LA FILA, como el del aviso del alta
     * (`enrollment_request`) y el del comprobante (`fiscal_document`): el
     * tipo dice de que fila del negocio habla el acuse.
     */
    public const TIPO_DOCUMENTO = 'quotation';

    /**
     * El TIPO de MENSAJE del acuse: el CORREO DE LA COTIZACION.
     */
    public const TIPO_MENSAJE = 'quotation_email';

    /**
     * El TIPO de MENSAJE del REENVIO: el mismo correo, otra vez.
     */
    public const TIPO_MENSAJE_REENVIO = 'quotation_email_resend';

    public function __construct(
        private Connection $connection,
        private DocumentDelivery $delivery,
        private Dispatcher $bus,
    ) {}

    /**
     * Encola el correo de una cotizacion, y deja su acuse.
     *
     * Y EL CORREO NO VIAJA EN LA CARGA UTIL: el trabajo lleva solo el acuse, y
     * compone el correo al enviarlo (con el modelo del documento, que se lee
     * de la base). Asi el REPRODUCTOR puede volver a encolar el correo de una
     * cotizacion sin necesitar el modelo, y el correo sale con la cifra que se
     * compone al enviar y no con una foto del momento del encolado.
     *
     * Y SI LA COLA ESTA CAIDA, NO SE PROPAGA: la cotizacion ya existe y no se
     * deshace. El fallo queda en el acuse, que es donde queda todo.
     *
     * @return int|null El identificador del acuse, o `null` si la cola esta
     *                  caida (el fallo queda escrito en el acuse).
     */
    public function send(int $quotationId, string $address): ?int
    {
        $acuse = $this->delivery->abrir(
            self::TIPO_DOCUMENTO,
            $quotationId,
            DocumentDelivery::CANAL_CORREO,
            $this->tipoDelMensaje($quotationId),
            $address
        );

        try {
            $this->bus->dispatch(new DeliverQuotationMail((int) $acuse->id));
        } catch (DomainException $fallo) {
            // EL FALLO TIPADO NO SE TRAGA: su codigo se pierde si se mezcla
            // con el generico (F3-24).
            throw $fallo;
        } catch (Throwable $fallo) {
            // LA COLA ESTA CAIDA: el correo no sale, pero la cotizacion ya
            // existe y no se deshace. El fallo queda en el acuse.
            $this->delivery->marcarFallido((int) $acuse->id, $fallo->getMessage());

            return null;
        }

        return (int) $acuse->id;
    }

    /**
     * REPRODUCE el correo de una cotizacion que no salio.
     *
     * Y LOS TRES CASOS QUE SON TRABAJO PENDIENTE:
     *
     *  - NO HAY ACUSE PENDIENTE: no hay nada que reintentar (o el proceso
     *    murio antes de abrir el acuse, y no se fabrica uno: un `sent`
     *    inventado seria una mentira);
     *  - el acuse esta FALLIDO: el transporte no lo acepto;
     *  - el acuse esta EN CURSO con el LEASE CADUCADO: el proceso murio en
     *    pleno envio, y el lease es lo que evita que ese acuse sea un callejon
     *    sin salida.
     *
     * Y LO QUE NO SE TOCA: un acuse `sent` (el correo ya salio, y la segunda
     * pasada NO vuelve a enviar) ni uno `dead` (sus intentos se agotaron).
     *
     * Y EL TOPE DE INTENTOS ES EL TOPE: un acuse que ya los agoto no se
     * reintenta, y queda MUERTO, a la vista. El reenvio es un acto de quien
     * esta en el mostrador.
     *
     * Y UNA CAIDA DE LA COLA NO ES UN INTENTO: el contador lo sube el
     * RECLAMO (que solo hace el trabajo que va a enviar), asi que una cola
     * caida no quema intentos y el correo sale en la pasada siguiente.
     *
     * @return int|null El identificador del acuse reencolado, o `null` si no
     *                  hay nada que reintentar (o si la cola esta caida: el
     *                  fallo queda escrito en el acuse).
     */
    public function reproducir(int $quotationId): ?int
    {
        $acuse = $this->delivery->acusePendiente(
            self::TIPO_DOCUMENTO,
            $quotationId,
            DocumentDelivery::CANAL_CORREO
        );

        if ($acuse === null) {
            return null;
        }

        if ((int) $acuse->attempts >= DocumentDelivery::MAX_INTENTOS) {
            // EL TOPE DE INTENTOS ES EL TOPE: el acuse no se reintenta, y
            // queda muerto con su motivo, a la vista.
            $this->delivery->marcarFallido(
                (int) $acuse->id,
                $this->motivoDelIntento((int) $acuse->id)
            );

            return null;
        }

        $rearmado = $this->delivery->rearmar((int) $acuse->id, (string) $acuse->address);

        if (! $rearmado) {
            // OTRO TRABAJO LO TIENE: el lease esta en vigor, y el reclamo es
            // atomico. No se roba el acuse: si se robara, el mismo correo
            // podria salir dos veces.
            return null;
        }

        try {
            $this->bus->dispatch(new DeliverQuotationMail((int) $acuse->id));
        } catch (DomainException $fallo) {
            // EL FALLO TIPADO NO SE TRAGA: su codigo se pierde si se mezcla
            // con el generico (F3-24).
            throw $fallo;
        } catch (Throwable $fallo) {
            // LA COLA ESTA CAIDA: el correo no sale. La cotizacion sigue
            // existiendo (el correo es un efecto, no el documento), y el
            // fallo queda en el acuse.
            $this->delivery->marcarFallido((int) $acuse->id, $fallo->getMessage());

            return null;
        }

        return (int) $acuse->id;
    }

    /**
     * EL MOTIVO del intento que se agoto: el que dejo el acuse, o el del
     * proceso que murio en pleno envio.
     *
     * Y ES UN DIAGNOSTICO DE OPERADOR: lo lee quien esta en la consola, no
     * una pantalla.
     */
    private function motivoDelIntento(int $deliveryId): string
    {
        $motivo = $this->delivery->acuseDe($deliveryId)?->failure_reason;

        if (! is_string($motivo) || trim($motivo) === '') {
            return 'El proceso termino en pleno envio: no se sabe si el correo salio.';
        }

        return $motivo;
    }

    /**
     * EL ACUSE del correo de la cotizacion: el ULTIMO, que es el que dice
     * como quedo el ultimo envio.
     *
     * Y EL ULTIMO, y no el primero: el reenvio abre su propia fila, y el
     * historico se lee de mas nuevo a mas viejo. La pantalla quiere saber
     * COMO QUEDO EL ULTIMO, no como quedo el primero.
     *
     * Y `null` cuando no hay ninguno: una cotizacion a la que nunca se le
     * mando un correo no tiene nada que decir del correo.
     */
    public function acuseDelCorreo(int $quotationId): ?object
    {
        return $this->connection->table('document_deliveries')
            ->where('document_type', self::TIPO_DOCUMENTO)
            ->where('document_id', $quotationId)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * El TIPO DE MENSAJE del acuse: el del PRIMER envio, o el del REENVIO.
     *
     * Y EL PRIMER ENVIO mientras no este RESUELTO: un acuse pendiente o
     * fallido no es un hecho, y el reenvio es un intento mas del MISMO acuse
     * (lo reclama el trabajo, de forma atomica: dos correos del mismo acuse
     * no pueden salir a la vez).
     *
     * Y NUMERADO cuando el primero ya esta RESUELTO: el acuse entregado es un
     * hecho y no se re-arma (la base de datos lo prohibe), asi que cada
     * reenvio es un mensaje MAS, con su fila. El numero dice cuantos han
     * salido, y asi el historico se lee entero.
     */
    private function tipoDelMensaje(int $quotationId): string
    {
        $acuse = $this->delivery->acuseDelDocumento(
            self::TIPO_DOCUMENTO,
            $quotationId,
            DocumentDelivery::CANAL_CORREO,
            self::TIPO_MENSAJE
        );

        if ($acuse === null || ! in_array(
            (string) $acuse->status,
            [DocumentDelivery::ESTADO_SENT, DocumentDelivery::ESTADO_MUERTO],
            true
        )) {
            return self::TIPO_MENSAJE;
        }

        $previos = $this->connection->table('document_deliveries')
            ->where('document_type', self::TIPO_DOCUMENTO)
            ->where('document_id', $quotationId)
            ->where('channel', DocumentDelivery::CANAL_CORREO)
            ->pluck('message_type')
            ->filter(static fn (string $tipo): bool => str_starts_with($tipo, self::TIPO_MENSAJE_REENVIO))
            ->count();

        return self::TIPO_MENSAJE_REENVIO.'_'.($previos + 1);
    }
}
