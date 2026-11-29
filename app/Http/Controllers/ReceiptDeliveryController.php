<?php

namespace App\Http\Controllers;

use App\Domain\Fiscal\ReceiptDelivery;
use App\Domain\Fiscal\ValueObjects\DeliveryOutcome;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;

/**
 * El REENVIO del comprobante al cliente: el acto de quien esta en el
 * mostrador.
 *
 * REGLA que fija este controlador: *enviar el comprobante es un ACTO, y ver
 * el comprobante es otro*. Verlo es `receipt.read` (ya existe); enviarlo es
 * `receipt.deliver`, y por eso la ruta lo declara por su cuenta. Quien mira
 * un comprobante no puede, por el hecho de mirarlo, mandarlo por correo.
 *
 * Y EL REENVIO ES EXPLICITO: el comprobante ya se entrego (o se intento), y
 * el cliente dice que no le llego. Volver a mandarlo es una decision de quien
 * esta en el mostrador, y queda en el acuse como un intento mas.
 *
 * Y LA VENTA ES DE LA TIENDA DE QUIEN PREGUNTA: el alcance global de la
 * tabla de ventas lo acota, asi que una venta de otra tienda es un 404 (no
 * se le dice que existe).
 */
final class ReceiptDeliveryController extends Controller
{
    public function __construct(
        private readonly ReceiptDelivery $delivery,
    ) {}

    /**
     * Reenvia el comprobante de la venta al cliente.
     */
    public function reenviar(int $sale): JsonResponse
    {
        $model = Sale::query()->find($sale);

        abort_if($model === null, 404);

        $documentId = $model->fiscal_document_id;

        if ($documentId === null) {
            return response()->json([
                'errorMsg' => 'La venta no tiene comprobante fiscal: no hay nada que entregar.',
            ], 422);
        }

        $outcome = $this->delivery->resend((int) $documentId);

        if ($outcome->status !== DeliveryOutcome::ENCOLADO) {
            return response()->json([
                'errorMsg' => $outcome->message ?? 'No se pudo entregar el comprobante.',
            ], 422);
        }

        return response()->json([
            'delivery' => [
                'status' => $outcome->status,
                'channel' => $outcome->channel,
                'address' => $outcome->address,
                'document_id' => (int) $documentId,
            ],
        ]);
    }
}
