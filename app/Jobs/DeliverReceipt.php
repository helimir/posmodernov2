<?php

namespace App\Jobs;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Fiscal\PublicReceiptToken;
use App\Domain\Fiscal\ReceiptTemplate;
use App\Mail\ReceiptDeliveryMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * El TRABAJO que entrega el comprobante al cliente.
 *
 * REGLA que fija este trabajo: *el acuse dice lo que el TRANSPORTE sabe, y
 * solo eso*. Si el transporte acepta el envio, el acuse queda en `sent`; si
 * lo rechaza, queda en `failed` con su motivo. Nunca en `delivered`: no hay
 * confirmacion de entrega, y un acuse que la da sin saberlo es una mentira.
 *
 * Y EL RECLAMO DEL ACUSE ES ATOMICO: el trabajo que consigue pasar el acuse
 * a `sending` es el que envia, y los demas no hacen nada. Dos trabajos del
 * mismo acuse (el automatico y el reenvio) no pueden mandar el mismo correo
 * dos veces.
 *
 * Y UN FALLO NO SE PROPAGA: el motivo queda escrito en el acuse, y el
 * reproductor (`ops:deliver-receipts`) lo recoge como trabajo pendiente. Un
 * fallo que se relanza cinco veces no arregla un transporte caido, y ademas
 * deja el acuse en `sending`, que ya no es un estado que el reproductor sepa
 * leer.
 *
 * Y EL TRABAJO VA A LA COLA POR DEFECTO, como los trabajos de impresion: el
 * trabajador documentado (`php artisan queue:listen`) escucha la cola por
 * defecto, y una cola con nombre propio que nadie escucha es una cola
 * donde las entregas NO SE ENVIAN NUNCA.
 */ final class DeliverReceipt implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $deliveryId,
    ) {}

    /**
     * Envia el comprobante y deja el acuse.
     */
    public function handle(
        DocumentDelivery $delivery,
        Connection $connection,
        PublicReceiptToken $tokens,
    ): void {
        $acuse = $delivery->reclamar($this->deliveryId);

        if ($acuse === null) {
            // El acuse ya se envio, o otro trabajo lo tiene: no se envia dos
            // veces.
            return;
        }

        $documentId = (int) $acuse->document_id;

        try {
            $documento = $connection->table('fiscal_documents')->where('id', $documentId)->first();

            if ($documento === null) {
                throw new \RuntimeException(
                    "El documento fiscal {$documentId} no existe: no se puede entregar su comprobante."
                );
            }

            $plantilla = ReceiptTemplate::fromDocument($connection, $documentId);

            $token = $tokens->ensure($documentId);

            Mail::to((string) $acuse->address)->send(new ReceiptDeliveryMail(
                recipientName: $this->nombreDelCliente($connection, $documento),
                denomination: $plantilla->denomination,
                documentNumber: $plantilla->documentNumber,
                controlNumber: $plantilla->controlNumber,
                total: $plantilla->totalAmount,
                currencyCode: $plantilla->currencyCode,
                consultationUrl: $tokens->url($token),
            ));

            // El ACUSE va DENTRO del `try`: si el `marcarEnviado` fallara, el
            // `catch` lo dejaria en `failed` (y el reproductor lo volveria a
            // intentar) en vez de dejarlo en `sending` para siempre.
            $delivery->marcarEnviado($this->deliveryId);
        } catch (Throwable $fallo) {
            $delivery->marcarFallido($this->deliveryId, $fallo->getMessage());
        }
    }

    /**
     * El NOMBRE del cliente: el que recibe el correo.
     *
     * Y SI NO HAY CLIENTE, EL NOMBRE ES EL DEL RECEPTOR DEL COMPROBANTE (el
     * consumidor final): el correo se dirige a alguien, y un correo sin
     * destinatario en el texto es un correo a nadie.
     */
    private function nombreDelCliente(Connection $connection, object $documento): string
    {
        if ($documento->customer_id !== null) {
            $nombre = $connection->table('customers')
                ->where('id', (int) $documento->customer_id)
                ->value('name');

            if (is_string($nombre) && trim($nombre) !== '') {
                return trim($nombre);
            }
        }

        $receptor = $connection->table('fiscal_document_parties')
            ->where('fiscal_document_id', (int) $documento->id)
            ->where('role', 'receiver')
            ->value('name');

        return is_string($receptor) ? $receptor : '';
    }
}
