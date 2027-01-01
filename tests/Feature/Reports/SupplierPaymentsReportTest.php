<?php

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\SupplierPaymentsReport;
use Database\Seeders\DemoPaymentMethodSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-80-d — EL INFORME DE LOS PAGOS A PROVEEDOR.
 *
 * REGLA que fija este fichero: *el informe es una SUMA, no una lista* ✗, y es
 * la HERMANA del de los pagos de venta ✗: lo que entra y lo que sale se suman
 * igual ✗ ✗.
 */
beforeEach(function () {
    $this->tiendaId = (int) PosFixture::escenario()['store_id'];

    $this->seed(PaymentMethodSeeder::class);
    $this->seed(DemoPaymentMethodSeeder::class);
});

/**
 * Un pago a un proveedor, con su medio.
 */
function pago_a_proveedor_del_informe(int $tiendaId, string $importe, string $medio = 'Efectivo'): int
{
    $proveedor = DB::table('suppliers')
        ->join('supplier_stores', 'supplier_stores.supplier_id', '=', 'suppliers.id')
        ->where('supplier_stores.store_id', $tiendaId)
        ->first();

    $compra = (int) DB::table('purchases')->insertGetId([
        'store_id' => $tiendaId,
        'supplier_id' => $proveedor?->id,
        'invoice_no' => 'PROV-0001',
        'purchase_date' => now()->toDateString(),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $metodo = DB::table('payment_methods')->where('name', $medio)->first();

    return (int) DB::table('purchase_payments')->insertGetId([
        'purchase_id' => $compra,
        'payment_method_id' => $metodo?->id,
        'amount' => $importe,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * EL INFORME SUMA LOS PAGOS A PROVEEDOR POR TIENDA Y POR MEDIO.
 */
test('test_el_informe_suma_los_pagos_a_proveedor_por_tienda_y_por_medio', function () {
    pago_a_proveedor_del_informe($this->tiendaId, '30.0000');
    pago_a_proveedor_del_informe($this->tiendaId, '12.0000');

    $reporte = (new SupplierPaymentsReport(DB::connection()))->byPeriod(
        new ReportPeriod(new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['store_id'])->toBe($this->tiendaId)
        ->and($reporte['rows'][0]['payments_count'])->toBe(2)
        ->and($reporte['rows'][0]['total'])->toBe('42.0000')
        ->and($reporte['totals']['payments_count'])->toBe(2)
        ->and($reporte['totals']['total'])->toBe('42.0000');
});

/**
 * Y UN PAGO DE FUERA DEL PERIODO NO CUENTA: el informe es del periodo.
 */
test('test_un_pago_a_proveedor_de_fuera_del_periodo_no_cuenta', function () {
    $proveedor = DB::table('suppliers')
        ->join('supplier_stores', 'supplier_stores.supplier_id', '=', 'suppliers.id')
        ->where('supplier_stores.store_id', $this->tiendaId)
        ->first();

    $compra = (int) DB::table('purchases')->insertGetId([
        'store_id' => $this->tiendaId,
        'supplier_id' => $proveedor?->id,
        'purchase_date' => now()->subMonth()->toDateString(),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('purchase_payments')->insert([
        'purchase_id' => $compra,
        'amount' => '99.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $reporte = (new SupplierPaymentsReport(DB::connection()))->byPeriod(
        new ReportPeriod(new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toBe([])
        ->and($reporte['totals']['payments_count'])->toBe(0);
});
