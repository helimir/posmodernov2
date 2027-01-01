<?php

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\ReportScope;
use App\Domain\Reports\SupplierAgingReport;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-80-e — EL AGING DE PROVEEDORES: LA DEUDA Y SU ANTIGUEDAD.
 *
 * REGLA que fija este fichero: *el aging se arma con los MISMOS movimientos
 * que arman el saldo* ✗ (las compras ✗, las devoluciones ✗, los pagos ✗ y el
 * libro de apertura ✗) ✗: el informe y el saldo no pueden discrepar ✗ ✗.
 *
 * Y EL SALDO NEGATIVO es un ANTICIPO ✗: no se debe nada ✗, y la deuda es
 * cero ✗, no un numero negativo ✗ ✗.
 */
beforeEach(function () {
    $this->tiendaId = (int) PosFixture::escenario()['store_id'];

    // Y EL PROVEEDOR: la tienda de demostracion no trae proveedores ✗, y sin
    // el (y su ficha en la tienda ✗) no hay contra quien mirar ✗ ✗.
    $this->proveedorId = (int) DB::table('suppliers')->insertGetId([
        'name' => 'Proveedor del informe',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('supplier_stores')->insert([
        'supplier_id' => $this->proveedorId,
        'store_id' => $this->tiendaId,
        'status' => 'active',
    ]);
});

/**
 * Una COMPRA al proveedor: una carga (lo que la tienda pasa a deber).
 */
function compra_al_proveedor(int $tiendaId, int $proveedorId, string $importe, string $fecha): int
{
    $compra = (int) DB::table('purchases')->insertGetId([
        'store_id' => $tiendaId,
        'supplier_id' => $proveedorId,
        'invoice_no' => 'PROV-0001',
        'purchase_date' => $fecha,
        'status' => 'received',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('purchase_totals')->insert([
        'purchase_id' => $compra,
        'sub_total' => $importe,
        'grand_total' => $importe,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $compra;
}

/**
 * Un PAGO al proveedor: cubre deuda.
 */
function pago_al_proveedor(int $compra, string $importe): void
{
    DB::table('purchase_payments')->insert([
        'purchase_id' => $compra,
        'amount' => $importe,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * EL AGING DICE QUE SE DEBE Y DESDE CUANDO.
 *
 * REGLA que fija: *la antiguedad son los DIAS de la carga abierta mas
 * antigua* ✗, y no hay tramos inventados ✗ ✗.
 */
test('test_el_aging_dice_que_se_debe_y_desde_cuando', function () {
    compra_al_proveedor($this->tiendaId, $this->proveedorId, '100.0000', now()->subDays(10)->toDateString());

    $reporte = (new SupplierAgingReport(DB::connection()))->build(
        ReportScope::of([$this->tiendaId]),
        new ReportPeriod(new DateTimeImmutable('-1 month'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['supplier_id'])->toBe($this->proveedorId)
        ->and($reporte['rows'][0]['due'])->toBe('100.0000')
        ->and($reporte['rows'][0]['credit'])->toBe('0.0000')
        ->and($reporte['rows'][0]['age_days'])->toBe(11)
        ->and($reporte['rows'][0]['items'])->toHaveCount(1)
        ->and($reporte['totals']['due'])->toBe('100.0000');
});

/**
 * Y UN PAGO CUBRE LA CARGA MAS ANTIGUA PRIMERO (el FIFO).
 *
 * REGLA que fija: *un pago cubre la deuda MAS ANTIGUA primero*. Es lo que
 * explica que una deuda reciente este pagada mientras una vieja sigue abierta.
 */
test('test_un_pago_cubre_la_carga_mas_antigua_primero', function () {
    $vieja = compra_al_proveedor($this->tiendaId, $this->proveedorId, '60.0000', now()->subDays(20)->toDateString());
    compra_al_proveedor($this->tiendaId, $this->proveedorId, '40.0000', now()->subDays(5)->toDateString());

    pago_al_proveedor($vieja, '60.0000');

    $reporte = (new SupplierAgingReport(DB::connection()))->build(
        ReportScope::of([$this->tiendaId]),
        new ReportPeriod(new DateTimeImmutable('-1 month'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['due'])->toBe('40.0000')
        ->and($reporte['rows'][0]['items'])->toHaveCount(1)
        ->and($reporte['rows'][0]['items'][0]['amount'])->toBe('40.0000')
        ->and($reporte['rows'][0]['items'][0]['age_days'])->toBe(6);
});

/**
 * Y LO QUE SE LE PAGO DE MAS ES UN ANTICIPO, NO UNA DEUDA NEGATIVA.
 *
 * REGLA que fija: *un saldo NEGATIVO es un anticipo* ✗: no se debe nada ✗, y
 * la deuda es CERO ✗, no un numero negativo ✗ ✗.
 */
test('test_lo_que_se_le_pago_de_mas_es_un_anticipo_y_no_una_deuda_negativa', function () {
    $compra = compra_al_proveedor($this->tiendaId, $this->proveedorId, '30.0000', now()->subDays(8)->toDateString());

    pago_al_proveedor($compra, '50.0000');

    $reporte = (new SupplierAgingReport(DB::connection()))->build(
        ReportScope::of([$this->tiendaId]),
        new ReportPeriod(new DateTimeImmutable('-1 month'), new DateTimeImmutable('+1 day'))
    );

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['balance'])->toBe('-20.0000')
        ->and($reporte['rows'][0]['due'])->toBe('0.0000')
        ->and($reporte['rows'][0]['credit'])->toBe('20.0000')
        ->and($reporte['totals']['due'])->toBe('0.0000')
        ->and($reporte['totals']['credit'])->toBe('20.0000');
});
