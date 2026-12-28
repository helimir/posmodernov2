<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-67-a — el PEDIDO tiene estructura PROPIA.
 *
 * REGLA que fija: *el pedido es una tabla propia, con su numero y con su
 * maquina de estados, y no una cotizacion con una bandera* (ADR-0007).
 *
 * Y POR QUE ESTE TEST EXISTE: el v2 ya tinha las tablas `orders`,
 * `order_items` y `order_totals` (las creo M17), pero NUNCA las uso NINGUN
 * codigo: eran el ESQUEMA sin la FUNCION, con la forma de la cotizacion
 * (`draft/confirmed/cancelled`, una columna `date`, ni serie ni numero ni
 * venta). Este test dice que la trada muerta se fue y que la que hay es la
 * del pedido de verdad.
 *
 * Y LO QUE AFIRMA, Y POR QUE CADA COSA:
 *
 *  - DOS TABLAS y ni una tercera: la cabecera y sus lineas. NO hay tabla de
 *    totales: el total con impuesto lo calcula el motor, y un total guardado
 *    aparte del motor es una segunda verdad (y las dos divergen).
 *  - LA MAQUINA DE ESTADOS ES SUYA, y el esquema la declara: `placed`
 *    (recibido), `confirmed` (confirmado), `converted` (convertido en venta) y
 *    `cancelled` (cancelado). NO esta `draft`: el estado de la cotizacion no
 *    es el estado del pedido.
 *  - CADA ESCRITURA QUEDA ANOTADA: quien lo pidio, quien lo confirmo, quien lo
 *    cancelo y quien lo facturo, con el motivo de la cancelacion y la venta
 *    que salio de el.
 *  - SU NUMERO ES SUYO: el papel `order` de `fiscal_series`, que NO es el
 *    papel del documento. Un pedido que nadie convierte no puede quemar un
 *    correlativo fiscal (ADR-0001).
 */
test('test_el_pedido_tiene_estructura_propia_y_no_una_cotizacion_con_una_bandera', function () {
    $escenario = PosFixture::escenario();

    // 1. DOS TABLAS, y ni una tercera: la cabecera y sus lineas. El total NO
    //    se guarda: lo calcula el motor de impuestos.
    expect(Schema::hasTable('orders'))->toBeTrue()
        ->and(Schema::hasTable('order_items'))->toBeTrue()
        ->and(Schema::hasTable('order_totals'))->toBeFalse('El pedido guarda un total aparte del motor: es una segunda verdad.');

    // 2. LA MAQUINA DE ESTADOS ES SUYA, y el ESQUEMA la declara. Los cuatro
    //    estados, y ninguno mas.
    $estados = DB::selectOne(
        "SELECT pg_get_constraintdef(oid) AS definicion
           FROM pg_constraint
          WHERE conrelid = 'orders'::regclass
            AND conname = 'orders_status_check'"
    );

    expect($estados)->not->toBeNull('El esquema no declara el conjunto cerrado de los estados del pedido.')
        ->and($estados->definicion)->toContain('placed')
        ->and($estados->definicion)->toContain('confirmed')
        ->and($estados->definicion)->toContain('converted')
        ->and($estados->definicion)->toContain('cancelled')
        ->and($estados->definicion)->not->toContain('draft', 'El estado del pedido no es el de la cotizacion.');

    // 3. Y LA CABECERA tiene lo que hace falta para ser un documento COMERCIAL:
    //    su numero, su cliente, su fecha de negocio y quien hizo cada cosa.
    $columnas = Schema::getColumnListing('orders');

    $faltantes = array_values(array_diff([
        'store_id',
        'customer_id',
        'series_id',
        'number',
        'reference_no',
        'status',
        'business_date',
        'placed_at',
        'confirmed_at',
        'confirmed_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'converted_at',
        'converted_by',
        'sale_id',
        'created_by',
    ], $columnas));

    expect($faltantes)->toBe([], 'Al pedido le faltan las columnas: '.implode(', ', $faltantes));

    // 4. Y NO TIENE el discriminador del legacy: la bandera `is_order` no
    //    existe, porque no hay una tabla que sea las dos cosas.
    expect($columnas)->not->toContain('is_order')
        ->and(Schema::getColumnListing('quotations'))->not->toContain('is_order');

    // 5. Y EL NUMERO DEL PEDIDO ES SUY PROPIO: el papel `order`, que no es el
    //    del documento. Un pedido no es un documento fiscal.
    $papel = DB::table('fiscal_series')
        ->where('id', $escenario['order_series_id'])
        ->value('series_role');

    expect($papel)->toBe('order')
        ->and($papel)->not->toBe('document');

    // 6. Y LA SERIE DE LOS PEDIDOS tiene su prefijo, que es el que ve el
    //    cliente.
    $prefijo = DB::table('fiscal_series')
        ->where('id', $escenario['order_series_id'])
        ->value('prefix');

    expect($prefijo)->toBe('PED-');
});

/**
 * Y EL PEDIDO EN ESPERA DEL MOSTRADOR SIGUE SIENDO OTRA COSA.
 *
 * REGLA que fija: *el pedido comercial y el carrito apartado no se confunden*.
 * Los dos se llaman "pedido", y son DOS MODULOS: el carrito del cajero vive en
 * `pos_holdings` (sin numero, con cliente opcional, con caducidad), y el
 * pedido comercial vive en `orders` (con numero, con cliente, con su maquina
 * de estados). Y esta es la prueba de que las DOS cosas existen y de que no se
 * tocan: la divergencia del v2 que el ADR-0007 corrige se apoyaba en que "el
 * pedido es el carrito del cajero".
 */
test('test_el_pedido_comercial_y_el_carrito_apartado_son_dos_cosas', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $comercial = DB::table('orders')->insertGetId([
        'store_id' => $escenario['store_id'],
        'customer_id' => $clienteId,
        'series_id' => $escenario['order_series_id'],
        'number' => 1,
        'reference_no' => 'PED-000001',
        'status' => 'placed',
        'business_date' => '2026-12-27',
        'placed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $apartado = DB::table('pos_holdings')->insertGetId([
        'store_id' => $escenario['store_id'],
        'customer_id' => null,
        'reference_no' => 'ESPERA-000001',
        'status' => 'held',
        'business_date' => '2026-12-27',
        'expires_on' => '2026-12-28',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El carrito apartado NO esta en los pedidos, y el pedido NO esta en los
    // apartados.
    expect(DB::table('orders')->where('reference_no', 'ESPERA-000001')->count())->toBe(0)
        ->and(DB::table('pos_holdings')->where('reference_no', 'PED-000001')->count())->toBe(0)
        // Y cada uno con su estado y su numero.
        ->and(DB::table('orders')->where('id', $comercial)->value('status'))->toBe('placed')
        ->and(DB::table('pos_holdings')->where('id', $apartado)->value('status'))->toBe('held');
});
