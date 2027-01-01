<?php

namespace App\Domain\Reports;

use Illuminate\Database\Connection;

/**
 * EL INFORME DE LOS PAGOS A PROVEEDOR: lo que se pago, por tienda y por medio.
 *
 * REGLA que fija esta clase: *el informe es una SUMA, no una lista*. La
 * bitacora (`/pagos-proveedor`) trae **cada** pago ✗; el informe trae **cuanto**
 * se pago ✗ ✗.
 *
 * Y ES LA HERMANA del informe de los pagos de VENTA ✗ (`SalePaymentsReport` ✗):
 * lo que entra y lo que sale se suman igual ✗ ✗.
 *
 * Y LOS IMPORTES son CADENA DECIMAL ✗: las columnas son `numeric(25,4)` ✗ y un
 * `float` no es dinero ✗ ✗.
 */
final readonly class SupplierPaymentsReport
{
    public function __construct(private Connection $connection) {}

    /**
     * LOS PAGOS A PROVEEDOR por periodo: una fila por tienda y medio de pago.
     *
     * @return array{
     *     rows: list<array{store_id: int, store_name: string, method_name: string, payments_count: int, total: string}>,
     *     totals: array{payments_count: int, total: string}
     * }
     */
    public function byPeriod(ReportPeriod $period): array
    {
        $base = $this->connection->table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->join('stores', 'stores.id', '=', 'purchases.store_id')
            ->whereBetween('purchases.purchase_date', [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')]);

        $filas = $base
            ->leftJoin('payment_methods', 'payment_methods.id', '=', 'purchase_payments.payment_method_id')
            ->groupBy('purchases.store_id', 'stores.name', 'payment_methods.name')
            ->orderBy('stores.name')
            ->orderBy('payment_methods.name')
            ->selectRaw(
                'purchases.store_id as store_id, '
                .'stores.name as store_name, '
                ."COALESCE(payment_methods.name, 'Sin medio') as method_name, "
                .'COUNT(purchase_payments.id) as payments_count, '
                .'COALESCE(SUM(purchase_payments.amount), 0) as total'
            )
            ->get()
            ->map(fn (object $fila): array => [
                'store_id' => (int) $fila->store_id,
                'store_name' => (string) $fila->store_name,
                'method_name' => (string) $fila->method_name,
                'payments_count' => (int) $fila->payments_count,
                'total' => (string) $fila->total,
            ])
            ->all();

        $totales = $this->connection->table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->whereBetween('purchases.purchase_date', [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')])
            ->selectRaw('COUNT(purchase_payments.id) as payments_count, COALESCE(SUM(purchase_payments.amount), 0) as total')
            ->first();

        return [
            'rows' => $filas,
            'totals' => [
                'payments_count' => (int) ($totales->payments_count ?? 0),
                'total' => (string) ($totales->total ?? '0'),
            ],
        ];
    }
}
