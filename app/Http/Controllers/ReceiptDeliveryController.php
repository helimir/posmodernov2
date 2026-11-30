<?php

namespace App\Http\Controllers;

use App\Domain\Fiscal\ReceiptDelivery;
use App\Domain\Fiscal\ValueObjects\DeliveryOutcome;
use App\Models\Sale;
use App\Support\I18n\TranslationCatalog;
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
                'errorMsg' => app(TranslationCatalog::class)->trans('fiscal.delivery.sin_comprobante'),
            ], 422);
        }

        $outcome = $this->delivery->resend((int) $documentId);

        if ($outcome->status !== DeliveryOutcome::ENCOLADO) {
            return response()->json([
                'errorMsg' => $outcome->message ?? app(TranslationCatalog::class)->trans('fiscal.delivery.no_entregado'),
            ], 422);
        }

        // Y EL ACUSE, con su estado y sus intentos: es lo que dice si el
        // comprobante llego (o si se agotaron los intentos y no llego).
        $acuse = $outcome->deliveryId === null
            ? null
            : $this->delivery->acuseDe($outcome->deliveryId);

        return response()->json([
            'delivery' => [
                'status' => $outcome->status,
                'channel' => $outcome->channel,
                'address' => $outcome->address,
                'document_id' => (int) $documentId,
                'message' => $outcome->message,
                'ack' => $acuse === null ? null : [
                    'status' => (string) $acuse->status,
                    'attempts' => (int) $acuse->attempts,
                    'failure_reason' => $acuse->failure_reason === null ? null : (string) $acuse->failure_reason,
                ],
            ],
        ]);
    }
}
