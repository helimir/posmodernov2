<?php

namespace App\Domain\Reports;

use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * LAS COMPRAS POR PRODUCTO: cuanto se compro de cada cosa.
 *
 * REGLA que fija esta clase: *una compra es una compra RECIBIDA* ✗. Una
 * compra en borrador no ha entrado ✗, y una compra anulada no cuenta ✗ ✗.
 *
 * Y EL NETO DE LA LINEA es el precio por la cantidad, menos el descuento ✗
 * (`PurchaseService` ✗): el v2 guarda el precio y el descuento en la linea ✗,
 * y no un importe ya calculado ✗ ✗.
 *
 * Y EL IMPUESTO DE LA COMPRA TODAVIA NO SE CALCULA ✗: el motor es el de los
 * documentos ✗ y las compras todavia no tienen documento fiscal ✗. Aqui sale
 * en cero ✗, y el hueco esta declarado ✗ ✗.
 *
 * Y LOS IMPORTES son CADENA DECIMAL ✗: las columnas son `numeric(25,4)` ✗ y un
 * `float` no es dinero ✗ ✗.
 */
final readonly class PurchasesByProductReport
{
    public function __construct(private Connection $connection) {}

    /**
     * LAS COMPRAS POR PRODUCTO: una fila por producto y tienda.
     *
     * @return array{
     *     rows: list<array{product_id: int, code: string, name: string, store_id: int, store_name: string, quantity: string, net_amount: string, tax_amount: string, total_amount: string}>,
     *     totals: array{quantity: string, net_amount: string, tax_amount: string, total_amount: string}
     * }
     */
    public function byProduct(ReportScope $scope, ReportPeriod $period): array
    {
        $consulta = $this->connection->table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('products', 'products.id', '=', 'purchase_items.product_id')
            ->join('stores', 'stores.id', '=', 'purchase_items.store_id')
            ->whereBetween('purchases.purchase_date', [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')])
            ->whereNotIn('purchases.status', ['draft', 'cancelled'])
            ->groupBy(
                'purchase_items.product_id',
                'products.code',
                'products.name',
                'purchase_items.store_id',
                'stores.name'
            )
            ->orderByDesc('total_amount')
            ->orderBy('purchase_items.product_id')
            ->selectRaw(
                'purchase_items.product_id as product_id, '
                .'products.code as code, '
                .'products.name as name, '
                .'purchase_items.store_id as store_id, '
                .'stores.name as store_name, '
                .'COALESCE(SUM(purchase_items.quantity), 0) as quantity, '
                .'COALESCE(SUM(purchase_items.quantity * purchase_items.unit_price - purchase_items.discount), 0) as net_amount, '
                .'COALESCE(SUM(purchase_items.tax_amount), 0) as tax_amount, '
                .'COALESCE(SUM(purchase_items.quantity * purchase_items.unit_price - purchase_items.discount + purchase_items.tax_amount), 0) as total_amount'
            );

        $scope->restrict($consulta, 'purchases.store_id');

        $filas = $consulta->get();

        $rows = [];

        foreach ($filas as $fila) {
            $rows[] = [
                'product_id' => (int) $fila->product_id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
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

        foreach ($rows as $row) {
            $totales['quantity'] = $this->suma($totales['quantity'], $row['quantity']);
            $totales['net_amount'] = $this->suma($totales['net_amount'], $row['net_amount']);
            $totales['tax_amount'] = $this->suma($totales['tax_amount'], $row['tax_amount']);
            $totales['total_amount'] = $this->suma($totales['total_amount'], $row['total_amount']);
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
