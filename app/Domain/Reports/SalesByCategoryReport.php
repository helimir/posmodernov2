<?php

namespace App\Domain\Reports;

use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * LAS VENTAS POR CATEGORIA: cuanto se vendio de cada cosa.
 *
 * REGLA que fija esta clase: *la categoria es la del PRODUCTO* ✗ (la ficha del
 * producto dice de que categoria es ✗) ✗, y el informe agrupa por esa categoria
 * y por tienda ✗ ✗.
 *
 * Y ES LA HERMANA del informe por PRODUCTO ✗ (`SalesReport::byProduct()` ✗):
 * la misma forma ✗, el mismo total ✗, y la misma pregunta con otra Unidad ✗
 * ("¿qué vendimos de esta marca?" ✗) ✗ ✗.
 *
 * Y UN PRODUCTO SIN CATEGORIA NO DESAPARECE ✗: la ficha del producto puede
 * tener la categoria vacia ✗, y una venta que desaparece del informe es una
 * venta que el dueño no puede defender ✗. Sale con su hueco a la vista ✗ ✗.
 *
 * Y LOS IMPORTES son CADENA DECIMAL ✗: las columnas son `numeric(25,4)` ✗ y un
 * `float` no es dinero ✗ ✗.
 */
final readonly class SalesByCategoryReport
{
    public function __construct(private Connection $connection) {}

    /**
     * LAS VENTAS POR CATEGORIA: una fila por categoria y tienda.
     *
     * @return array{
     *     rows: list<array{category_id: int, code: string, name: string, store_id: int, store_name: string, quantity: string, net_amount: string, tax_amount: string, total_amount: string}>,
     *     totals: array{quantity: string, net_amount: string, tax_amount: string, total_amount: string}
     * }
     */
    public function byCategory(ReportPeriod $period): array
    {
        $filas = $this->connection->table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->join('stores', 'stores.id', '=', 'sale_items.store_id')
            ->whereBetween('sales.sale_date', [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')])
            ->groupBy(
                'categories.id',
                'categories.code',
                'categories.name',
                'sale_items.store_id',
                'stores.name'
            )
            ->orderByDesc('total_amount')
            ->orderBy('categories.id')
            ->selectRaw(
                'categories.id as category_id, '
                .'categories.code as code, '
                .'categories.name as name, '
                .'sale_items.store_id as store_id, '
                .'stores.name as store_name, '
                .'COALESCE(SUM(sale_items.quantity), 0) as quantity, '
                .'COALESCE(SUM(sale_items.base_amount), 0) as net_amount, '
                .'COALESCE(SUM(sale_items.tax_amount), 0) as tax_amount, '
                .'COALESCE(SUM(sale_items.line_total), 0) as total_amount'
            )
            ->get();

        $rows = [];

        foreach ($filas as $fila) {
            $rows[] = [
                'category_id' => $fila->category_id === null ? null : (int) $fila->category_id,
                'code' => $fila->code === null ? null : (string) $fila->code,
                'name' => $fila->name === null ? null : (string) $fila->name,
                'store_id' => (int) $fila->store_id,
                'store_name' => (string) $fila->store_name,
                'quantity' => PosAmount::text($fila->quantity),
                'net_amount' => PosAmount::text($fila->net_amount),
                'tax_amount' => PosAmount::text($fila->tax_amount),
                'total_amount' => PosAmount::text($fila->total_amount),
            ];
        }

        $totales = [
            'quantity' => '0.0000',
            'net_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '0.0000',
        ];

        foreach ($filas as $fila) {
            $totales['quantity'] = $this->suma($totales['quantity'], PosAmount::text($fila->quantity));
            $totales['net_amount'] = $this->suma($totales['net_amount'], PosAmount::text($fila->net_amount));
            $totales['tax_amount'] = $this->suma($totales['tax_amount'], PosAmount::text($fila->tax_amount));
            $totales['total_amount'] = $this->suma($totales['total_amount'], PosAmount::text($fila->total_amount));
        }

        return ['rows' => $rows, 'totals' => $totales];
    }

    /**
     * La SUMA de dos importes, a la escala de la columna.
     */
    private function suma(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)
            ->plus(BigDecimal::of($b))
            ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
    }
}
