<?php

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\SalesByCategoryReport;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ReportFixture;

/**
 * El INFORME DE LAS VENTAS POR CATEGORIA.
 *
 * Reglas que fija:
 *
 *  - las ventas se agrupan por la CATEGORIA DEL PRODUCTO y por tienda: es la
 *    misma pregunta del informe por producto, con otra unidad ("¿qué
 *    vendimos de esta categoría?");
 *  - el total del informe es la SUMA de las filas que enseña;
 *  - un producto SIN CATEGORIA NO DESAPARECE: sale con su hueco a la vista,
 *    porque una venta que se pierde del informe es una venta que el dueño no
 *    puede defender despues;
 *  - una venta de una fecha FUERA del periodo no cuenta.
 */
test('test_las_ventas_se_agrupan_por_categoria_y_el_total_es_la_suma_de_las_filas', function () {
    $storeId = ReportFixture::store();

    $categoriaId = (int) DB::table('categories')->insertGetId([
        'code' => 'CAT-REP-001',
        'name' => 'Categoria del reporte',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $productoId = ReportFixture::producto('REP-CAT-001', 'Producto con categoria');
    DB::table('products')->where('id', $productoId)->update(['category_id' => $categoriaId]);

    ReportFixture::sale([
        'store_id' => $storeId,
        'product_id' => $productoId,
        'date' => '2026-03-05',
        'quantity' => '2.0000',
        'net_amount' => '50.0000',
        'line_tax' => '8.0000',
        'line_total' => '58.0000',
    ]);

    $reporte = (new SalesByCategoryReport(DB::connection()))->byCategory(
        ReportPeriod::between('2026-03-01', '2026-03-31')
    );

    $filas = $reporte['rows'];

    expect($filas)->toHaveCount(1);
    expect($filas[0]['category_id'])->toBe($categoriaId);
    expect($filas[0]['code'])->toBe('CAT-REP-001');
    expect($filas[0]['name'])->toBe('Categoria del reporte');
    expect($filas[0]['quantity'])->toBe('2.0000');
    expect($filas[0]['total_amount'])->toBe('58.0000');
    expect($reporte['totals']['quantity'])->toBe('2.0000');
    expect($reporte['totals']['total_amount'])->toBe('58.0000');
});

test('test_un_producto_sin_categoria_no_desaparece_del_informe', function () {
    $storeId = ReportFixture::store();

    $productoId = ReportFixture::producto('REP-SIN-CAT', 'Producto sin categoria');

    ReportFixture::sale([
        'store_id' => $storeId,
        'product_id' => $productoId,
        'date' => '2026-03-06',
        'quantity' => '2.0000',
        'net_amount' => '50.0000',
        'line_tax' => '8.0000',
        'line_total' => '58.0000',
    ]);

    $reporte = (new SalesByCategoryReport(DB::connection()))->byCategory(
        ReportPeriod::between('2026-03-01', '2026-03-31')
    );

    $filas = $reporte['rows'];

    expect($filas)->toHaveCount(1);
    expect($filas[0]['category_id'])->toBeNull();
    expect($filas[0]['name'])->toBeNull();
    expect($filas[0]['total_amount'])->toBe('58.0000');
    expect($reporte['totals']['total_amount'])->toBe('58.0000');
});

test('test_una_venta_fuera_del_periodo_no_cuenta', function () {
    $storeId = ReportFixture::store();

    $categoriaId = (int) DB::table('categories')->insertGetId([
        'code' => 'CAT-REP-002',
        'name' => 'Categoria del periodo',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $productoId = ReportFixture::producto('REP-CAT-002', 'Producto del periodo');
    DB::table('products')->where('id', $productoId)->update(['category_id' => $categoriaId]);

    ReportFixture::sale([
        'store_id' => $storeId,
        'product_id' => $productoId,
        'date' => '2026-05-20',
        'quantity' => '2.0000',
        'net_amount' => '50.0000',
        'line_tax' => '8.0000',
        'line_total' => '58.0000',
    ]);

    $reporte = (new SalesByCategoryReport(DB::connection()))->byCategory(
        ReportPeriod::between('2026-03-01', '2026-03-31')
    );

    expect($reporte['rows'])->toHaveCount(0);
    expect($reporte['totals']['total_amount'])->toBe('0.0000');
});
