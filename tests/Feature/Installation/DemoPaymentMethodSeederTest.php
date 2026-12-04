<?php

use Database\Seeders\DemoPaymentMethodSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;
use Tests\Support\SuiteCatalog;

/**
 * F3-18 — la tienda de demostracion DECLARA sus medios de pago.
 *
 * EL PROBLEMA que esta unidad arregla: *la caja de demostracion NO PODIA
 * COBRAR EN EFECTIVO*. El maestro de medios de pago siembra el de CREDITO (que
 * es parte del modelo) y nada mas, y los demas medios los declara cada
 * negocio: la tienda de demostracion, que es un negocio, no declaraba ninguno.
 *
 * Y ESO IMPOSIBILITA EL E2E DEL CAJERO: el mostrador cobra en efectivo, y sin
 * un medio de pago de tipo `cash` no hay contra que cobrar. El comando de humo
 * se lo inventaba en cada ejecucion, y un dato del NEGOCIO que se escribe en
 * caliente es un dato que nadie ha declarado.
 *
 * REGLAS que fija esta suite:
 *
 *  - la instalacion sembrada deja el efectivo ACTIVO en la tienda de
 *    demostracion, con su tipo `cash` (el tipo es lo que decide si un pago es
 *    un cobro o es deuda);
 *  - el maestro de medios de pago es de TODAS las tiendas, pero el estado es
 *    POR TIENDA: el vinculo se mira en `payment_method_stores`;
 *  - y sembrar DOS VECES no duplica ni el medio de pago ni su vinculo.
 *
 * POR QUE ESTOS TESTS VAN SIN TRANSACCION ENVOLVENTE
 * (`WithoutWrappingTransaction`): la siembra del `DatabaseSeeder` entero
 * escribe con DDL y con `upsert`, y una transaccion que se revierte al
 * terminar dejaria la base de pruebas a medias. El aislamiento lo da el
 * `TRUNCATE` del `afterEach`.
 */
uses(WithoutWrappingTransaction::class);

afterEach(function () {
    // El DATO de la prueba se va: la base de pruebas no puede quedarse con una
    // semilla de demostracion entera. `CASCADE` se lleva las tablas que
    // dependen de estas (los vinculos por tienda, las fichas y los lotes), y
    // `RESTART IDENTITY` deja los contadores como estaban.
    //
    // Y EL MAPA DE TRADUCCION SE VA TAMBIEN: la siembra escribe sus filas (con
    // su `legacy_column = '*'`), y el test del mapa mira TODAS las filas de la
    // tabla: una fila sembrada que se queda rompe el test que viene despues.
    //
    // LO QUE NO SE TRUNCA: `ledger_entry_types`. Ese catalogo lo siembra la
    // MIGRACION (M18), no el sembrador: es parte del estado migrado, y
    // vaciarlo deja la base sin el catalogo de tipos de asiento.
    DB::statement(
        'TRUNCATE users, stores, countries, currencies, fiscal_profiles, tax_categories,'
        .' fiscal_providers, categories, brands, units, boxes, products, customers,'
        .' payment_methods, payment_method_stores, legacy_translation_map RESTART IDENTITY CASCADE'
    );

    // Y EL CATALOGO DE LA SUITE VUELVE: el `TRUNCATE` se ha llevado el mapa de
    // traduccion del sync, y ese mapa es de la suite, no de la prueba. Sin esta
    // vuelta, la suite se queda sin el mapa y el test del esquema del sync ve
    // una tabla vacia.
    SuiteCatalog::asegurar();
});

/**
 * La instalacion COMPLETA: el `DatabaseSeeder` entero.
 *
 * REGLA que fija este helper: *la prueba siembra lo que siembra la
 * instalacion*. Un sembrador a medias no es la instalacion.
 */
function demo_pago_sembla(): void
{
    Artisan::call('db:seed', ['--force' => true]);
}

/**
 * F3-18 — la instalacion deja el efectivo en la caja de demostracion.
 *
 * REGLA que fija: *una instalacion sembrada puede cobrar en efectivo*. El
 * medio de pago existe con su tipo `cash` y esta ACTIVO en la tienda de
 * demostracion, que es la unica que lo declara.
 */
test('test_la_instalacion_deja_la_caja_de_demonstracion_con_un_medio_de_pago_de_efectivo', function () {
    demo_pago_sembla();

    $tienda = (int) DB::table('stores')->where('code_name', 'DEMO')->value('id');

    expect($tienda)->toBeGreaterThan(0);

    $efectivo = DB::table('payment_methods')
        ->where('code', DemoPaymentMethodSeeder::CODIGO_EFECTIVO)
        ->first();

    expect($efectivo)->not->toBeNull('La semilla no siembra el medio de pago de efectivo.')
        ->and((string) $efectivo->type)->toBe(DemoPaymentMethodSeeder::TIPO_EFECTIVO);

    // El VINCULO por tienda: el medio de pago es del catalogo, pero su estado
    // es de cada tienda.
    $vinculo = DB::table('payment_method_stores')
        ->where('payment_method_id', $efectivo->id)
        ->where('store_id', $tienda)
        ->first();

    expect($vinculo)->not->toBeNull('El efectivo no esta vinculado a la tienda de demostracion.')
        ->and((string) $vinculo->status)->toBe('active');
});

/**
 * F3-18 — sembrar DOS VECES no duplica el efectivo ni su vinculo.
 *
 * REGLA que fija: *sembrar dos veces no duplica nada*. El maestro se apoya en
 * la restriccion unica del `code`, y el vinculo por tienda se busca por su
 * clave natural antes de escribirse.
 */
test('test_sembrar_dos_veces_no_duplica_el_medio_de_pago_de_efectivo_de_la_tienda_de_demonstracion', function () {
    demo_pago_sembla();

    $medios = DB::table('payment_methods')->count();
    $vinculos = DB::table('payment_method_stores')->count();

    demo_pago_sembla();

    expect(DB::table('payment_methods')->count())->toBe(
        $medios,
        'La tabla payment_methods duplico filas al sembrar dos veces.'
    )->and(DB::table('payment_method_stores')->count())->toBe(
        $vinculos,
        'La tabla payment_method_stores duplico filas al sembrar dos veces.'
    );
});
