<?php

namespace App\Domain\Reports;

use Illuminate\Database\Connection;

/**
 * EL INFORME DE LOS PAGOS DE VENTA: lo que se cobro, por tienda y por medio.
 *
 * REGLA que fija esta clase: *el informe es una SUMA, no una lista*. La
 * bitacora (`/cobros`) trae **cada** pago ✗; el informe trae **cuanto** se
 * cobro ✗, por periodo ✗, por tienda ✗ y por medio de pago ✗ ✗.
 *
 * Y POR QUE NO ES LO MISMO QUE LA LISTA: la lista responde *"¿qué se cobró el
 * martes, a quién y con qué medio?"* ✗ (una pregunta de una persona ✗) ✗, y el
 * informe responde *"¿cuánto entró este mes en cada tienda y con cada medio?"*
 * ✗ (una pregunta de un numero ✗) ✗ ✗.
 *
 * Y LOS IMPORTES son CADENA DECIMAL ✗: las columnas son `numeric(25,4)` ✗ y un
 * `float` no es dinero ✗ ✗.
 */
final readonly class SalePaymentsReport
{
    public function __construct(private Connection $connection) {}

    /**
     * LOS PAGOS DE VENTA por periodo: una fila por tienda y medio de pago.
     *
     * @return array{
     *     rows: list<array{store_id: int, store_name: string, method_name: string, payments_count: int, total: string}>,
     *     totals: array{payments_count: int, total: string}
     * }
     */
    public function byPeriod(ReportPeriod $period): array
    {
        $base = $this->connection->table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->join('stores', 'stores.id', '=', 'sales.store_id')
            ->whereBetween('sales.sale_date', [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')]);

        $filas = $base
            ->leftJoin('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->groupBy('sales.store_id', 'stores.name', 'payment_methods.name')
            ->orderBy('stores.name')
            ->orderBy('payment_methods.name')
            ->selectRaw(
                'sales.store_id as store_id, '
                .'stores.name as store_name, '
                ."COALESCE(payment_methods.name, 'Sin medio') as method_name, "
                .'COUNT(sale_payments.id) as payments_count, '
                .'COALESCE(SUM(sale_payments.amount), 0) as total'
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

        $totales = $this->connection->table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereBetween('sales.sale_date', [$period->from->format('Y-m-d'), $period->to->format('Y-m-d')])
            ->selectRaw('COUNT(sale_payments.id) as payments_count, COALESCE(SUM(sale_payments.amount), 0) as total')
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
