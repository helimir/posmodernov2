<?php

namespace App\Jobs;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Quotation\QuotationTemplate;
use App\Mail\QuotationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * El TRABAJO que lleva la cotizacion al cliente por correo.
 *
 * REGLA que fija este trabajo: *el acuse dice lo que el TRANSPORTE sabe, y
 * solo eso*. Si el transporte acepta el envio, el acuse queda en `sent`; si
 * lo rechaza, queda en `failed` con su motivo. Nunca en `delivered`: no hay
 * confirmacion de entrega, y un acuse que la da sin saberlo es una mentira.
 *
 * Y EL RECLAMO DEL ACUSE ES ATOMICO: el trabajo que consigue pasar el acuse
 * a `sending` es el que envia, y los demas no hacen nada. Dos trabajos del
 * mismo acuse (el que se lanzo y el que se reencola) no pueden mandar el
 * mismo correo dos veces.
 *
 * Y EL CORREO VA A LA DIRECCION DEL ACUSE, no a la que trae el trabajo: el
 * acuse dice a quien se le mando, y si el trabajo y el acuse no coinciden,
 * manda el acuse.
 *
 * Y UN FALLO NO SE PROPAGA: el motivo queda escrito en el acuse, que es donde
 * queda todo. Un fallo que se relanza cinco veces no arregla un transporte
 * caido, y ademas deja el acuse en `sending`, que solo se puede reintentar
 * cuando su lease caduca.
 *
 * Y EL TRABAJO VA A LA COLA POR DEFECTO, como el de la entrega del
 * comprobante y el del aviso del alta: el trabajador documentado
 * (`php artisan queue:listen`) escucha la cola por defecto, y una cola con
 * nombre propio que nadie escucha es una cola donde los correos NO SE ENVIAN
 * NUNCA.
 */
final class DeliverQuotationMail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $deliveryId,
        public readonly QuotationTemplate $plantilla,
        public readonly string $documentUrl,
    ) {}

    /**
     * Envia el correo de la cotizacion y deja el acuse.
     */
    public function handle(DocumentDelivery $delivery): void
    {
        $acuse = $delivery->reclamar($this->deliveryId);

        if ($acuse === null) {
            // El acuse ya se envio, o otro trabajo lo tiene: no se envia dos
            // veces.
            return;
        }

        try {
            Mail::to((string) $acuse->address)->send(new QuotationMail(
                recipientName: $this->plantilla->customerName,
                referenceNo: $this->plantilla->referenceNo,
                total: $this->plantilla->grandTotal,
                currencyCode: $this->plantilla->currencyCode,
                validUntil: $this->plantilla->validUntil,
                storeName: $this->plantilla->storeName,
                documentUrl: $this->documentUrl,
            ));

            // El ACUSE va DENTRO del `try`: si el `marcarEnviado` fallara, el
            // `catch` lo dejaria en `failed` (y se podria volver a intentar)
            // en vez de dejarlo en `sending` para siempre.
            $delivery->marcarEnviado($this->deliveryId);
        } catch (Throwable $fallo) {
            $delivery->marcarFallido($this->deliveryId, $fallo->getMessage());
        }
    }
}
