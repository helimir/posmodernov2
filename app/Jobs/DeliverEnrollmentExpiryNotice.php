<?php

namespace App\Jobs;

use App\Domain\Delivery\DocumentDelivery;
use App\Mail\EnrollmentExpiryMail;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * El TRABAJO que avisa a quien pidio el alta de que su solicitud CADUCO.
 *
 * REGLA que fija este trabajo: *el aviso se manda en segundo plano, y su
 * fallo NO es un fallo del planificador*. Quien pidio el alta ya tiene su
 * solicitud CERRADA: un correo que no sale no puede tirar el cierre, porque
 * el cierre es un hecho y no se deshace. Por eso el fallo NO se propaga, y
 * por eso queda escrito en el ACUSE.
 *
 * Y EL ACUSE SE RECLAMA ATOMICAMENTE: el trabajo que consigue pasar el acuse
 * a `sending` es el que envia, y los demas no hacen nada. Dos trabajos del
 * mismo acuse no pueden mandar el mismo correo dos veces.
 *
 * Y EL COPY SALE DEL CATALOGO: el trabajo pide los textos al catalogo (en el
 * idioma de la instalacion, que es el de quien no tiene sesion) y la vista
 * no escribe ni una frase.
 *
 * Y EL TRABAJO VA A LA COLA POR DEFECTO, como el de la entrega del
 * comprobante: el trabajador documentado (`php artisan queue:listen`) escucha
 * la cola por defecto, y una cola con nombre propio que nadie escucha es una
 * cola donde los avisos NO SE ENVIAN NUNCA.
 */
final class DeliverEnrollmentExpiryNotice implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $deliveryId,
    ) {}

    /**
     * Envia el aviso de la caducidad y deja el acuse.
     */
    public function handle(
        DocumentDelivery $delivery,
        Connection $connection,
        TranslationCatalog $catalogo,
    ): void {
        $acuse = $delivery->reclamar($this->deliveryId);

        if ($acuse === null) {
            // El acuse ya se envio, o otro trabajo lo tiene: no se envia dos
            // veces.
            return;
        }

        try {
            $solicitud = $connection->table('enrollment_requests')
                ->where('id', (int) $acuse->document_id)
                ->first();

            if ($solicitud === null) {
                throw new RuntimeException(
                    "La solicitud {$acuse->document_id} no existe: no se puede avisar de su caducidad."
                );
            }

            $idioma = $catalogo->currentLocale();

            Mail::to((string) $acuse->address)->send(new EnrollmentExpiryMail(
                subject: $catalogo->trans('mail.enrollment_expiry.asunto', [], $idioma),
                greeting: $catalogo->trans('mail.enrollment_expiry.saludo', [
                    'name' => (string) $solicitud->name,
                ], $idioma),
                body: $catalogo->trans('mail.enrollment_expiry.cuerpo', [], $idioma),
                signature: $catalogo->trans('mail.enrollment_expiry.firma', [], $idioma),
                locale: $idioma,
            ));

            // El ACUSE va DENTRO del `try`: si el `marcarEnviado` fallara, el
            // `catch` lo dejaria en `failed` (y el reproductor lo volveria a
            // intentar) en vez de dejarlo en `sending` para siempre.
            $delivery->marcarEnviado($this->deliveryId);
        } catch (Throwable $fallo) {
            $delivery->marcarFallido($this->deliveryId, $fallo->getMessage());
        }
    }
}
