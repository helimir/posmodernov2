<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LA BITACORA DE LOS PAGOS: lo que la tienda cobro y lo que pago.
 *
 * Y POR QUE EXISTE: el contador tiene que poder responder *"¿qué se cobró el
 * martes, a quién y con qué medio?"* ✗, y esa pregunta **no tiene respuesta**
 * sin una lista ✗: los pagos se ven **dentro** de cada venta ✗, y un pago sin
 * la venta que lo trae no es una respuesta ✗ ✗.
 *
 * Y ES UNA CONSULTA: la bitacora es un HECHO ✗ (lo que se cobro esta cobrado
 * ✗) y nadie la edita ✗ ✗.
 *
 * Y LOS IMPORTES son CADENA DECIMAL ✗: las columnas son `numeric(25,4)` ✗ y un
 * `float` no es dinero ✗ ✗.
 */
class PaymentController extends StoreContextController
{
    /**
     * LA BITACORA DE LOS COBROS: los pagos de las ventas.
     *
     * Y LO QUE FILTRA es el MEDIO DE PAGO ✗ (el efectivo ✗, la tarjeta ✗, el
     * credito ✗) ✗, que es la pregunta que se le hace a una bitacora ✗ ✗.
     */
    public function cobros(Request $request): Response
    {
        $contexto = $this->contexto($request);
        $tienda = $contexto->store();

        $medio = (string) $request->query('method', '');

        return Inertia::render('payments/collections', [
            'collections' => $this->filasDeCobros((int) $tienda->id, $medio),
            'methods' => $this->mediosDePago(),
            'filter' => $medio,
            'currency' => $contexto->currency(),
        ]);
    }

    /**
     * LA BITACORA DE LOS PAGOS A PROVEEDOR: lo que la tienda pago.
     *
     * Y ES LA HERMAN DE LA DE COBROS ✗ (✗ `payments.read` ✗) ✗: lo que entra
     * y lo que sale son la misma pregunta ✗ ✗.
     */
    public function pagosProveedor(Request $request): Response
    {
        $contexto = $this->contexto($request);
        $tienda = $contexto->store();

        $medio = (string) $request->query('method', '');

        return Inertia::render('payments/suppliers', [
            'payments' => $this->filasDePagos((int) $tienda->id, $medio),
            'methods' => $this->mediosDePago(),
            'filter' => $medio,
            'currency' => $contexto->currency(),
        ]);
    }

    /**
     * LAS FILAS de la bitacora de pagos: cada pago, con su compra y su
     * proveedor.
     *
     * @return list<array<string, mixed>>
     */
    private function filasDePagos(int $tiendaId, string $medio): array
    {
        $consulta = DB::table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->leftJoin('payment_methods', 'payment_methods.id', '=', 'purchase_payments.payment_method_id')
            ->where('purchases.store_id', $tiendaId)
            ->orderByDesc('purchase_payments.id');

        if ($medio !== '') {
            $consulta->where('purchase_payments.payment_method_id', (int) $medio);
        }

        return $consulta->limit(200)->get([
            'purchase_payments.id',
            'purchase_payments.amount',
            'purchase_payments.details',
            'purchase_payments.created_at',
            'purchases.invoice_no',
            'purchases.reference_no',
            'purchases.purchase_date',
            'suppliers.name as supplier_name',
            'payment_methods.name as method_name',
        ])->map(fn (object $fila): array => [
            'id' => (int) $fila->id,
            'amount' => (string) $fila->amount,
            'date' => (string) $fila->purchase_date,
            'created_at' => (string) $fila->created_at,
            'invoice_no' => $fila->invoice_no === null ? null : (string) $fila->invoice_no,
            'reference_no' => $fila->reference_no === null ? null : (string) $fila->reference_no,
            'supplier_name' => $fila->supplier_name === null ? null : (string) $fila->supplier_name,
            'method_name' => $fila->method_name === null ? null : (string) $fila->method_name,
            'details' => $fila->details === null ? null : (string) $fila->details,
        ])->all();
    }

    /**
     * LAS FILAS de la bitacora: cada pago, con su venta y su cliente.
     *
     * @return list<array<string, mixed>>
     */
    private function filasDeCobros(int $tiendaId, string $medio): array
    {
        $consulta = DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->leftJoin('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->where('sales.store_id', $tiendaId)
            ->orderByDesc('sale_payments.id');

        if ($medio !== '') {
            $consulta->where('sale_payments.payment_method_id', (int) $medio);
        }

        return $consulta->limit(200)->get([
            'sale_payments.id',
            'sale_payments.amount',
            'sale_payments.details',
            'sale_payments.created_at',
            'sales.invoice_no',
            'sales.reference_no',
            'sales.sale_date',
            'customers.name as customer_name',
            'payment_methods.name as method_name',
        ])->map(fn (object $fila): array => [
            'id' => (int) $fila->id,
            'amount' => (string) $fila->amount,
            'date' => (string) $fila->sale_date,
            'created_at' => (string) $fila->created_at,
            'invoice_no' => $fila->invoice_no === null ? null : (string) $fila->invoice_no,
            'reference_no' => $fila->reference_no === null ? null : (string) $fila->reference_no,
            'customer_name' => $fila->customer_name === null ? null : (string) $fila->customer_name,
            'method_name' => $fila->method_name === null ? null : (string) $fila->method_name,
            'details' => $fila->details === null ? null : (string) $fila->details,
        ])->all();
    }

    /**
     * LOS MEDIOS DE PAGO: los que hay, para filtrar ✗.
     *
     * @return list<array{id: int, name: string}>
     */
    private function mediosDePago(): array
    {
        return DB::table('payment_methods')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
            ])
            ->all();
    }
}
