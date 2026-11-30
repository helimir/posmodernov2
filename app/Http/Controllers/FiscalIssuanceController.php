<?php

namespace App\Http\Controllers;

use App\Domain\Fiscal\FiscalIssuanceRunner;
use App\Domain\Fiscal\ValueObjects\FiscalIssuanceOutcome;
use App\Support\Fiscal\StoreAccess;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La EMISION FISCAL de una venta: el REINTENTO.
 *
 * REGLA que fija esta clase: *un reintento de emision NO puede hacer perder
 * una venta*. El reintento usa el mismo camino que la emision (el
 * `FiscalIssuanceRunner`), que reutiliza la reserva y no quema numeros: si
 * el canal vuelve a fallar, la venta sigue existiendo y la respuesta dice
 * POR QUE.
 *
 * Y EL INTERRUPTOR APAGADO ES UNA EMISION QUE NO OCURRE: con el interruptor
 * apagado no se entra en T2, ni en el cobro ni en el reintento. Es el modo de
 * puesta en marcha.
 *
 * Y LA VENTA ES DE UNA TIENDA: un reintento sobre una venta de otra tienda
 * es un 404, como el comprobante.
 *
 * Y UNA VENTA ANULADA NO SE REINTENTA: el comprobante de una venta anulada
 * esta anulado, con su nota de credito, y reintentar su emision emitiria
 * ante la autoridad un comprobante que ya no esta en pie.
 */
final class FiscalIssuanceController extends Controller
{
    public function __construct(
        private readonly Connection $connection,
        private readonly FiscalIssuanceRunner $emision,
        private readonly StoreAccess $access,
    ) {}

    /**
     * El REINTENTO de la emision fiscal de una venta.
     *
     * Responde 200 con `{ fiscal }`: el estado fiscal de la venta DESPUES del
     * reintento, con el MISMO vocabulario que la respuesta del cobro.
     */
    public function reintentar(Request $request, int $sale): JsonResponse
    {
        $model = $this->connection->table('sales')->where('id', $sale)->first();

        abort_if($model === null, 404);

        abort_if(
            ! $this->access->allows($request->user()?->id, (int) $model->store_id),
            404
        );

        // UNA VENTA ANULADA NO SE REINTENTA: la anulacion es un HECHO, y el
        // comprobante de una venta anulada esta anulado con su nota de
        // credito. Reintentar la emision de un comprobante anulado emitiria
        // un comprobante que la autoridad ya tiene por anulado.
        if ((string) $model->status === 'cancelled') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('fiscal.issuance.venta_anulada', [
                    'sale' => $sale,
                ]),
            ], 422);
        }

        if (! config('fiscal.emission_enabled')) {
            return response()->json(['fiscal' => FiscalIssuanceOutcome::noEmitido()->aArray()]);
        }

        $resultado = $this->emision->issue($sale, $request->user()?->id);

        return response()->json(['fiscal' => $resultado->aArray()]);
    }
}
