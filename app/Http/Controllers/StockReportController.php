<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Inventory\LowStock;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * El REPORTE de stock bajo: los productos de la tienda que se estan acabando.
 *
 * REGLA que fija esta clase: *el reporte mira el stock REAL*. La verdad del
 * stock son los LOTES (`inventory_lots.available`), no el cache
 * `product_stores.quantity_in_stock`: el cache es una copia, y una copia
 * puede estar desfasada. Un reporte que ensena la copia es un reporte que
 * puede no avisar de lo que se acaba.
 *
 * Y LA REGLA VIVE EN EL DOMINIO (`App\Domain\Inventory\LowStock`), y no
 * aqui: el PANEL del negocio mira lo mismo, y dos reglas de "que es stock
 * bajo" son dos verdades que divergen. Aqui esta clase solo pagina.
 *
 * LAS OTRAS REGLAS (que el DOMINIO aplica):
 *
 *  - SOLO productos ACTIVOS y con FICHA en la tienda activa: un producto que
 *    no se vende en esa tienda no tiene nada que reponer alli, y el stock de
 *    otra tienda es de otra tienda.
 *  - Un producto SIN LOTES tiene stock CERO, y APARECE: lo que no tiene
 *    stock no se puede vender, y esconderlo seria un fallo del reporte.
 *  - Un SERVICIO no tiene almacen: se vende sin stock, asi que no entra. Un
 *    servicio no se repone.
 *  - El ORDEN es por stock ASCENDENTE: lo mas urgente primero.
 *  - El UMBRAL sale de la configuracion (`config/pos.php`), no de un literal
 *    de la pantalla.
 *
 * Los importes viajan como TEXTO decimal (`'25.0000'`), nunca como `float`.
 */
class StockReportController extends Controller
{
    /**
     * Cuantos productos trae cada pagina.
     */
    private const PER_PAGE = 50;

    public function __construct(
        private readonly Connection $connection,
        private readonly LowStock $stock,
    ) {}

    /**
     * El REPORTE de stock bajo.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/reports/stock.tsx`:
     *
     *  - `products`: lista de `{ id, code, name, sell_price, stock }`. El
     *    stock es el REAL (la suma de los lotes) y el precio es el de la
     *    TIENDA ACTIVA. Los importes son TEXTO decimal.
     *  - `pagination`: `{ page, per_page, total, last_page }`.
     *  - `threshold`: el umbral de la configuracion, en unidades.
     *  - `store`: `{ id, name, code_name }`, la tienda activa.
     *  - `currency`: `{ code, symbol, symbol_position, decimals,
     *    thousand_separator, decimal_separator }`.
     */
    public function index(Request $request): Response
    {
        $contexto = new PosContext($this->connection, $request->user()?->id);

        try {
            $store = $contexto->store();
            $moneda = $contexto->currency();
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        } catch (RuntimeException $fallo) {
            // Sin tienda activa o sin moneda la pagina NO abre: no se sirve
            // una pantalla de una tienda que no existe.
            abort(409, $fallo->getMessage());
        }

        $storeId = (int) $store->id;
        $umbral = max(0, (int) config('pos.low_stock_threshold', 5));
        $page = $this->pagina($request);

        $total = $this->stock->count($storeId, $umbral);

        $productos = $this->stock->rows($storeId, $umbral, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return Inertia::render('reports/stock', [
            'products' => $productos,
            'pagination' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / self::PER_PAGE)),
            ],
            'threshold' => $umbral,
            'store' => [
                'id' => $storeId,
                'name' => (string) $store->name,
                'code_name' => $store->code_name,
            ],
            'currency' => $moneda,
        ]);
    }

    /**
     * La PAGINA de la peticion.
     */
    private function pagina(Request $request): int
    {
        $page = $request->query('page');

        return is_numeric($page) ? max(1, (int) $page) : 1;
    }
}
