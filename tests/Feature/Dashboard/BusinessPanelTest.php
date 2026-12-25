<?php

use App\Domain\Dashboard\BusinessPanel;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ReportFixture;
use Tests\Fixtures\VoidRequestFixture;

/**
 * EL DOMINIO DEL PANEL: las cifras de la tienda, tal y como las ve la
 * pantalla.
 *
 * Reglas que fija:
 *
 *  - el panel es de UNA tienda y de UN dia: las ventas que cuenta son las de
 *    ESA tienda en ESE dia, y las de otra tienda (o de otro dia) no cuentan;
 *  - un dia SIN VENTAS es un dia en cero, no un dia sin datos;
 *  - un dia SIN CAJA no inventa cifras: el estado lo dice el DOMINIO
 *    (`CashDayState`) y sin caja no hay partida, ni saldo, ni conteo;
 *  - el dinero es TEXTO decimal (`numeric(25,4)`), nunca `float`;
 *  - el efectivo que se enseña es el que APLICO a las ventas, y no es de
 *    credito ni de tarjeta de regalo (eso no esta en la gaveta);
 *  - el stock que se mira es el REAL (los lotes), y lo que no tiene stock
 *    aparece;
 *  - las peticiones de anulacion que esperan se CUENTAN aparte de la cola
 *    (la cola esta topada, y el numero de filas de una cola topada no es el
 *    numero de peticiones que esperan);
 *  - el panel NO ESCRIBE: informa, y no cambia el negocio.
 */

/**
 * Una TIENDA del panel: con su RELOJ (su zona horaria), su MONEDA y su plan
 * de cuentas.
 *
 * Y EL RELOJ es lo que hace que esta tienda sea distinta: el panel cuenta el
 * dia de la tienda, y para probarlo la tienda tiene que tener una zona que no
 * sea la del servidor.
 */
function tienda_del_panel(string $nombre = 'Tienda del panel', string $zona = 'America/Caracas'): int
{
    $storeId = ReportFixture::store($nombre);

    DB::table('store_settings')->insert([
        'store_id' => $storeId,
        'timezone' => $zona,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ReportFixture::plan($storeId);

    return $storeId;
}

/**
 * El DIA DE NEGOCIO de una tienda: el dia de SU reloj, no el del servidor.
 */
function dia_del_panel(int $storeId): DateTimeImmutable
{
    return (new PosContext(DB::connection()))->businessDateOf($storeId);
}

/**
 * Un PRODUCTO con su ficha en la tienda y su stock REAL (sus lotes).
 */
function producto_del_panel(int $storeId, string $codigo, string $stock): int
{
    $productId = ReportFixture::producto($codigo, 'Producto del panel');

    DB::table('product_stores')->insert([
        'product_id' => $productId,
        'store_id' => $storeId,
        'tax_category_id' => null,
        'purchase_price' => '10.0000',
        'sell_price' => '25.0000',
        'quantity_in_stock' => $stock,
        'status' => 'active',
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ReportFixture::lote($productId, $storeId, $stock, '10.0000');

    return $productId;
}

/**
 * El MEDIO DE PAGO en efectivo de la tienda.
 */
function efectivo_del_panel(int $storeId): int
{
    $id = DB::table('payment_methods')->where('code', 'PANEL-EFECTIVO')->value('id');

    if ($id !== null) {
        return (int) $id;
    }

    $id = (int) DB::table('payment_methods')->insertGetId([
        'code' => 'PANEL-EFECTIVO',
        'name' => 'Efectivo del panel',
        'type' => 'cash',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('payment_method_stores')->insert([
        'payment_method_id' => $id,
        'store_id' => $storeId,
        'status' => 'active',
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

/**
 * El panel cuenta las ventas de SU tienda y de SU dia.
 *
 * REGLA: *el panel es de UNA tienda y de UN dia*. Las ventas de otra tienda
 * (que el ambito del rol si deja leer) no son de este panel, y las ventas de
 * otro dia tampoco.
 */
test('test_el_panel_cuenta_las_ventas_de_su_tienda_y_de_su_dia', function () {
    $storeId = tienda_del_panel('Tienda del panel');
    $otraId = tienda_del_panel('Tienda de al lado');
    $dia = dia_del_panel($storeId);

    ReportFixture::sale([
        'store_id' => $storeId,
        'date' => $dia->format('Y-m-d'),
        'subtotal' => '100.0000',
        'tax_total' => '16.0000',
        'grand_total' => '116.0000',
    ]);

    // La venta de OTRA TIENDA: el ambito del rol la deja leer, y el panel no
    // la cuenta.
    ReportFixture::sale([
        'store_id' => $otraId,
        'date' => $dia->format('Y-m-d'),
        'grand_total' => '580.0000',
    ]);

    // Y la venta de OTRO DIA: el panel cuenta el dia que se le pide.
    ReportFixture::sale([
        'store_id' => $storeId,
        'date' => $dia->modify('-1 day')->format('Y-m-d'),
        'grand_total' => '999.0000',
    ]);

    $panel = app(BusinessPanel::class)->for($storeId, $dia);

    expect($panel['sales']['count'])->toBe(1)
        ->and($panel['sales']['subtotal'])->toBe('100.0000')
        ->and($panel['sales']['tax_total'])->toBe('16.0000')
        ->and($panel['sales']['grand_total'])->toBe('116.0000');
});

/**
 * Un dia SIN VENTAS es un dia en cero, no un dia sin datos.
 */
test('test_un_dia_sin_ventas_es_un_dia_en_ceros', function () {
    $storeId = tienda_del_panel();
    $dia = dia_del_panel($storeId);

    $panel = app(BusinessPanel::class)->for($storeId, $dia);

    expect($panel['sales']['count'])->toBe(0)
        ->and($panel['sales']['grand_total'])->toBe('0.0000')
        ->and($panel['sales']['tax_total'])->toBe('0.0000');
});

/**
 * Un dia SIN CAJA no inventa cifras: dice que no hay caja.
 *
 * REGLA: *un dia que nunca se abrio NO es un dia de cero*. El estado del dia
 * lo dice el DOMINIO (`CashDayState`), y sin caja no hay partida, ni saldo en
 * curso, ni conteo: hay un hueco, y el hueco se ve.
 */
test('test_un_dia_sin_caja_no_inventa_cifras', function () {
    $storeId = tienda_del_panel();
    $dia = dia_del_panel($storeId);

    $panel = app(BusinessPanel::class)->for($storeId, $dia);

    expect($panel['day']['state'])->toBe('not_opened')
        ->and($panel['cash'])->not->toBeNull()
        ->and($panel['cash']['opening_balance'])->toBeNull()
        // Y el saldo en curso es el DERIVADO del libro: cero, porque no hay
        // asientos. No es un saldo inventado.
        ->and($panel['cash']['running_balance'])->toBe('0.0000')
        ->and($panel['cash']['counted_balance'])->toBeNull()
        ->and($panel['cash']['difference'])->toBeNull();
});

/**
 * El panel dice el EFECTIVO que entro en la caja.
 *
 * REGLA: *el dinero es TEXTO decimal y es el de la caja*. El efectivo que
 * entro se deriva de los pagos APLICADOS (no de los brutos), y lo que no es
 * efectivo (el credito, la tarjeta de regalo) no suma al cajon.
 */
test('test_el_panel_dice_el_efectivo_que_entro_en_la_caja', function () {
    $storeId = tienda_del_panel();
    $dia = dia_del_panel($storeId);
    $medio = efectivo_del_panel($storeId);

    ReportFixture::cajaAbierta($storeId, $dia->format('Y-m-d'));

    $saleId = ReportFixture::sale([
        'store_id' => $storeId,
        'date' => $dia->format('Y-m-d'),
        'grand_total' => '58.0000',
    ]);

    DB::table('sale_payments')->insert([
        'sale_id' => $saleId,
        'payment_method_id' => $medio,
        'amount' => '58.0000',
        'applied' => '58.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $panel = app(BusinessPanel::class)->for($storeId, $dia);

    expect($panel['day']['state'])->toBe('open')
        ->and($panel['cash']['total'])->toBe('58.0000')
        ->and($panel['cash']['payments'])->toHaveCount(1)
        ->and($panel['cash']['payments'][0]['amount'])->toBe('58.0000')
        ->and($panel['cash']['payments'][0]['is_cash'])->toBeTrue();
});

/**
 * El panel dice lo que se esta ACABANDO.
 *
 * REGLA: *el stock que mira el panel es el REAL (los lotes), no el cache*.
 * Y lo que no tiene stock no se puede vender, asi que aparece.
 */
test('test_el_panel_dice_lo_que_se_esta_acabando', function () {
    $storeId = tienda_del_panel();
    $dia = dia_del_panel($storeId);

    producto_del_panel($storeId, 'PANEL-1', '1.0000');
    producto_del_panel($storeId, 'PANEL-2', '100.0000');

    $panel = app(BusinessPanel::class)->for($storeId, $dia);

    expect($panel['low_stock']['total'])->toBe(1)
        ->and($panel['low_stock']['products'])->toHaveCount(1)
        ->and($panel['low_stock']['products'][0]['code'])->toBe('PANEL-1')
        ->and($panel['low_stock']['products'][0]['stock'])->toBe('1.0000');
});

/**
 * El panel dice CUANTAS anulaciones esperan, y cuales.
 *
 * REGLA: *el numero se CUENTA aparte, y no se deduce de la cola*. La cola
 * esta TOPADA (el servidor decide cuanto da), asi que el numero de filas de
 * la cola no es el numero de peticiones que esperan.
 */
test('test_el_panel_dice_las_anulaciones_que_esperan', function () {
    $storeId = tienda_del_panel();
    $dia = dia_del_panel($storeId);

    $saleId = ReportFixture::sale([
        'store_id' => $storeId,
        'date' => $dia->format('Y-m-d'),
        'grand_total' => '58.0000',
    ]);

    VoidRequestFixture::solicitud($saleId, $storeId, 'Se vendio el producto equivocado');

    $panel = app(BusinessPanel::class)->voidRequests($storeId);

    expect($panel['total'])->toBe(1)
        ->and($panel['items'])->toHaveCount(1)
        ->and($panel['items'][0]['sale_id'])->toBe($saleId)
        ->and($panel['items'][0]['reason'])->toBe('Se vendio el producto equivocado');
});

/**
 * El panel NO ESCRIBE NADA.
 *
 * REGLA: *el panel es de SOLO LECTURA*. Informa, no escribe: mirar el
 * negocio no puede cambiar el negocio. Ni una venta, ni un asiento, ni una
 * auditoria.
 */
test('test_el_panel_no_escribe_nada', function () {
    $storeId = tienda_del_panel();
    $dia = dia_del_panel($storeId);

    ReportFixture::cajaAbierta($storeId, $dia->format('Y-m-d'));

    $saleId = ReportFixture::sale([
        'store_id' => $storeId,
        'date' => $dia->format('Y-m-d'),
        'grand_total' => '58.0000',
    ]);

    VoidRequestFixture::solicitud($saleId, $storeId, 'Se vendio el producto equivocado');

    $tablas = ['sales', 'sale_totals', 'sale_items', 'sale_payments', 'cash_registers', 'ledger_entries', 'ledger_lines', 'audit_logs', 'sale_void_requests'];

    $antes = [];

    foreach ($tablas as $tabla) {
        $antes[$tabla] = DB::table($tabla)->count();
    }

    $panel = app(BusinessPanel::class);

    $panel->for($storeId, $dia);
    $panel->voidRequests($storeId);

    foreach ($tablas as $tabla) {
        expect(DB::table($tabla)->count())->toBe($antes[$tabla], 'El panel escribio en '.$tabla.'.');
    }
});
