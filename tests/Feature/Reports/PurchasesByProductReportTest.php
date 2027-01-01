<?php

use App\Domain\Reports\PurchasesByProductReport;
use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\ReportScope;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ReportFixture;

/**
 * El INFORME DE LAS COMPRAS POR PRODUCTO.
 *
 * Reglas que fija:
 *
 *  - las compras se agrupan por PRODUCTO y por tienda, y el total del informe
 *    es la SUMA de las filas que enseña;
 *  - el NETO de la linea es el precio por la cantidad, menos el descuento (es
 *    lo que compra el `PurchaseService`, no un importe ya guardado);
 *  - una compra ANULADA no cuenta: una compra anulada no es una compra;
 *  - una compra EN BORRADOR no cuenta: todavia no ha entrado nada;
 *  - el ALCANCE es el del ROL: una compra de una tienda fuera del ambito no
 *    existe para quien pregunta.
 */

/**
 * Una COMPRA, con su linea y sus totales.
 *
 * @param  array<string, mixed>  $linea
 */
function compras_compra(int $storeId, array $linea, string $fecha = '2026-04-10', string $estado = 'received'): int
{
    $anulada = $estado === 'cancelled';

    $purchaseId = (int) DB::table('purchases')->insertGetId([
        'store_id' => $storeId,
        'supplier_id' => null,
        'purchase_date' => $fecha,
        'status' => $estado,
        // Una compra anulada tiene MOTIVO y tiene CUANDO: lo exige el CHECK
        // del esquema, que es el dominio dicho en la base de datos.
        'cancellation_reason' => $anulada ? 'Se devuelve la mercadería' : null,
        'cancelled_at' => $anulada ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cantidad = (string) $linea['quantity'];
    $precio = (string) $linea['unit_price'];
    $descuento = (string) ($linea['discount'] ?? '0.0000');

    // El NETO de la linea, como lo calcula el `PurchaseService`: el precio por
    // la cantidad, menos el descuento. Con DECIMAL, nunca con `float`.
    $neto = (string) BigDecimal::of($cantidad)
        ->multipliedBy(BigDecimal::of($precio))
        ->minus(BigDecimal::of($descuento))
        ->toScale(4, RoundingMode::HALF_UP);

    DB::table('purchase_items')->insert([
        'purchase_id' => $purchaseId,
        'product_id' => (int) $linea['product_id'],
        'store_id' => $storeId,
        'quantity' => $cantidad,
        'unit_price' => $precio,
        'discount' => $descuento,
        'tax_rate_snapshot' => null,
        'tax_amount' => '0.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('purchase_totals')->insert([
        'purchase_id' => $purchaseId,
        'sub_total' => $neto,
        'discount' => $descuento,
        'tax_total' => '0.0000',
        'rounding_adjustment' => '0.0000',
        'grand_total' => $neto,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $purchaseId;
}

test('test_las_compras_se_agrupan_por_producto_y_el_total_es_la_suma_de_las_filas', function () {
    $storeId = ReportFixture::store();
    $productoId = ReportFixture::producto('REP-COMP-001', 'Producto comprado');

    compras_compra($storeId, [
        'product_id' => $productoId,
        'quantity' => '10.0000',
        'unit_price' => '5.0000',
        'discount' => '2.0000',
    ]);

    $reporte = (new PurchasesByProductReport(DB::connection()))->byProduct(
        ReportScope::of([$storeId]),
        ReportPeriod::between('2026-04-01', '2026-04-30')
    );

    $filas = $reporte['rows'];

    expect($filas)->toHaveCount(1);
    expect($filas[0]['product_id'])->toBe($productoId);
    expect($filas[0]['quantity'])->toBe('10.0000');
    // 10 x 5 = 50, menos 2 de descuento: 48.
    expect($filas[0]['net_amount'])->toBe('48.0000');
    expect($filas[0]['tax_amount'])->toBe('0.0000');
    expect($filas[0]['total_amount'])->toBe('48.0000');
    expect($reporte['totals']['total_amount'])->toBe('48.0000');
});

test('test_una_compra_anulada_o_en_borrador_no_cuenta', function () {
    $storeId = ReportFixture::store();
    $productoId = ReportFixture::producto('REP-COMP-002', 'Producto anulado');

    compras_compra($storeId, [
        'product_id' => $productoId,
        'quantity' => '4.0000',
        'unit_price' => '10.0000',
    ], '2026-04-11', 'cancelled');

    compras_compra($storeId, [
        'product_id' => $productoId,
        'quantity' => '6.0000',
        'unit_price' => '10.0000',
    ], '2026-04-12', 'draft');

    $reporte = (new PurchasesByProductReport(DB::connection()))->byProduct(
        ReportScope::of([$storeId]),
        ReportPeriod::between('2026-04-01', '2026-04-30')
    );

    expect($reporte['rows'])->toHaveCount(0);
    expect($reporte['totals']['total_amount'])->toBe('0.0000');
});

test('test_una_compra_de_otra_tienda_no_existe_para_quien_pregunta', function () {
    $storeId = ReportFixture::store();
    $otraTienda = ReportFixture::store('Tienda ajena');
    $productoId = ReportFixture::producto('REP-COMP-003', 'Producto de otra tienda');

    compras_compra($otraTienda, [
        'product_id' => $productoId,
        'quantity' => '3.0000',
        'unit_price' => '20.0000',
    ]);

    $reporte = (new PurchasesByProductReport(DB::connection()))->byProduct(
        ReportScope::of([$storeId]),
        ReportPeriod::between('2026-04-01', '2026-04-30')
    );

    expect($reporte['rows'])->toHaveCount(0);
    expect($reporte['totals']['total_amount'])->toBe('0.0000');
});
