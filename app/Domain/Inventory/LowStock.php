<?php

namespace App\Domain\Inventory;

use App\Support\Pos\PosAmount;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\JoinClause;

/**
 * El STOCK BAJO: los productos de la tienda que se estan acabando.
 *
 * REGLA que fija esta clase: *el stock que se mira es el REAL (los LOTES)*,
 * no el cache `product_stores.quantity_in_stock`. El cache es una COPIA, y una
 * copia puede estar desfasada: un aviso que dice "se esta acabando" con la
 * copia avisa de lo que se acabo ayer.
 *
 * Y LAS REGLAS DE QUE CUENTA: solo productos ACTIVOS y con FICHA en la
 * tienda; un producto SIN LOTES tiene stock CERO y APARECE (lo que no tiene
 * stock no se puede vender); un SERVICIO no tiene almacen y no entra; y el
 * ORDEN es por stock ASCENDENTE (lo mas urgente primero).
 *
 * Y ESTA CLASE ES EL UNICO SITIO DE LA REGLA: el REPORTE de stock bajo
 * (`StockReportController`) y el PANEL la leen, y dos reglas de "que es stock
 * bajo" son dos verdades que divergen. Por eso vive en el DOMINIO y no en un
 * controlador.
 *
 * Los importes viajan como TEXTO decimal: las columnas son `numeric(25,4)`.
 */
final readonly class LowStock
{
    public function __construct(private Connection $connection) {}

    /**
     * CUANTOS productos de la tienda estan por debajo del umbral.
     *
     * @param  int  $storeId  La tienda.
     * @param  int  $threshold  El umbral, en unidades.
     */
    public function count(int $storeId, int $threshold): int
    {
        return $this->consulta($storeId, $threshold)->count('product_stores.product_id');
    }

    /**
     * Los PRODUCTOS por debajo del umbral, los mas urgentes primero.
     *
     * Y EL RECORTE va en la CONSULTA (`limit` y `offset`), no despues: la
     * pagina del panel pide cinco y la base le da cinco, no la tabla entera.
     *
     * @param  int  $storeId  La tienda.
     * @param  int  $threshold  El umbral, en unidades.
     * @param  int  $limit  Cuantos productos.
     * @param  int  $offset  Desde cual.
     * @return list<array{id: int, code: string, name: string, sell_price: string, stock: string}>
     */
    public function rows(int $storeId, int $threshold, int $limit, int $offset = 0): array
    {
        $filas = $this->consulta($storeId, $threshold)
            ->orderByRaw('COALESCE(lots.stock, 0) ASC')
            ->orderBy('products.name')
            ->orderBy('products.id')
            ->offset(max(0, $offset))
            ->limit(max(1, $limit))
            ->selectRaw(
                'products.id as id, '
                .'products.code as code, '
                .'products.name as name, '
                .'product_stores.sell_price as sell_price, '
                .'COALESCE(lots.stock, 0) as stock'
            )
            ->get();

        $productos = [];

        foreach ($filas as $fila) {
            $productos[] = [
                'id' => (int) $fila->id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'sell_price' => PosAmount::text($fila->sell_price),
                'stock' => PosAmount::text($fila->stock),
            ];
        }

        return $productos;
    }

    /**
     * La CONSULTA del stock bajo: los productos de la tienda con stock por
     * debajo del umbral.
     *
     * Y EL STOCK REAL es una subconsulta agrupada, no una por producto: el
     * aviso se lee de un vistazo y no puede pagar N+1 consultas.
     */
    private function consulta(int $storeId, int $threshold)
    {
        $lotes = $this->connection->table('inventory_lots')
            ->selectRaw('product_id, store_id, SUM(available) AS stock')
            ->where('store_id', $storeId)
            ->groupBy('product_id', 'store_id');

        return $this->connection->table('product_stores')
            ->join('products', 'products.id', '=', 'product_stores.product_id')
            ->leftJoinSub($lotes, 'lots', function (JoinClause $join): void {
                $join->on('lots.product_id', '=', 'product_stores.product_id')
                    ->on('lots.store_id', '=', 'product_stores.store_id');
            })
            ->where('product_stores.store_id', $storeId)
            // La ficha de la tienda esta activa.
            ->where('product_stores.status', 'active')
            // Y el producto del catalogo maestro tambien.
            ->where('products.is_active', true)
            // Un SERVICIO no tiene almacen: no hay nada que reponer.
            ->where('products.type', 'product')
            // Y el stock REAL por debajo del umbral. Un producto sin lotes
            // tiene stock CERO, y entra: lo que no tiene stock no se puede
            // vender.
            ->whereRaw('COALESCE(lots.stock, 0) < ?', [max(0, $threshold)]);
    }
}
