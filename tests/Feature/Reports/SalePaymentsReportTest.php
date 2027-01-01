<?php

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\SalePaymentsReport;
use Database\Seeders\DemoPaymentMethodSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-80-c — EL INFORME DE LOS PAGOS DE VENTA.
 *
 * REGLA que fija este fichero: *el informe es una SUMA, no una lista*. La
 * bitacora trae **cada** pago ✗; el informe trae **cuanto** se cobro ✗, por
 * tienda ✗ y por medio de pago ✗ ✗.
 *
 * Y POR QUE NO ES LO MISMO QUE LA LISTA: una responde *"¿qué se cobró el
 * martes, a quién?"* ✗ (una pregunta de una persona ✗) ✗, y el informe
 * responde *"¿cuánto entró este mes en cada tienda y con cada medio?"* ✗ (una
 * pregunta de un número ✗) ✗ ✗.
 */
beforeEach(function () {
    $this->tiendaId = (int) PosFixture::escenario()['store_id'];
});

/**
 * Un pago de una venta, con su medio.
 */
function pago_del_informe(int $tiendaId, string $importe, string $medio = 'Efectivo'): int
{
    $cliente = DB::table('customers')
        ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
        ->where('customer_stores.store_id', $tiendaId)
        ->first();

    $venta = (int) DB::table('sales')->insertGetId([
        'store_id' => $tiendaId,
        'customer_id' => $cliente?->id,
        'invoice_no' => 'FAC-0001',
        'sale_date' => now()->toDateString(),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $metodo = DB::table('payment_methods')->where('name', $medio)->first();

    return (int) DB::table('sale_payments')->insertGetId([
        'sale_id' => $venta,
        'payment_method_id' => $metodo?->id,
        'amount' => $importe,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * EL INFORME SUMA LOS COBROS POR TIENDA Y POR MEDIO.
 */
test('test_el_informe_suma_los_cobros_por_tienda_y_por_medio', function () {
    $this->seed(PaymentMethodSeeder::class);
    $this->seed(DemoPaymentMethodSeeder::class);

    pago_del_informe($this->tiendaId, '25.0000');
    pago_del_informe($this->tiendaId, '15.0000');

    $reporte = (new SalePaymentsReport(DB::connection()))->byPeriod(
        new ReportPeriod(new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['store_id'])->toBe($this->tiendaId)
        ->and($reporte['rows'][0]['payments_count'])->toBe(2)
        ->and($reporte['rows'][0]['total'])->toBe('40.0000')
        ->and($reporte['totals']['payments_count'])->toBe(2)
        ->and($reporte['totals']['total'])->toBe('40.0000');
});

/**
 * Y UN PAGO DE FUERA DEL PERIODO NO CUENTA: el informe es del periodo.
 */
test('test_un_pago_de_fuera_del_periodo_no_cuenta', function () {
    $this->seed(PaymentMethodSeeder::class);
    $this->seed(DemoPaymentMethodSeeder::class);

    $cliente = DB::table('customers')
        ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
        ->where('customer_stores.store_id', $this->tiendaId)
        ->first();

    $venta = (int) DB::table('sales')->insertGetId([
        'store_id' => $this->tiendaId,
        'customer_id' => $cliente?->id,
        'sale_date' => now()->subMonth()->toDateString(),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('sale_payments')->insert([
        'sale_id' => $venta,
        'amount' => '99.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $reporte = (new SalePaymentsReport(DB::connection()))->byPeriod(
        new ReportPeriod(new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toBe([])
        ->and($reporte['totals']['payments_count'])->toBe(0);
});
