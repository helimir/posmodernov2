<?php

use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use Illuminate\Support\Facades\Artisan;
use Tests\Fixtures\PosFixture;

/**
 * F3-61-T — LA PUERTA DEL ARRANQUE TAMBIEN EXCLUYE LA TIENDA DE DEMOSTRACION.
 *
 * EL DEFECTO: la puerta del arranque (`ops:check-opening-balances`) tiene su
 * PROPIA iteracion de tiendas y no usa el checklist. Asi que, desde la F3-58,
 * el checklist dejo de contar la tienda de demostracion y la puerta se
 * quedo atras: en una base sembrada el ensayo del corte acaba en "esto es lo
 * que falta" POR UNA TIENDA DE MENTIRA, porque sus saldos no se certifican
 * nunca y su catalogo de ejemplo trae existencias.
 *
 * REGLAS que fija:
 *
 *  - LA PUERTA NO CUENTA LA TIENDA DE DEMOSTRACION: no es una tienda del
 *    negocio, y si bloquearara el arranque el mecanismo estaria mintiendo
 *    ("no se puede hacer" por una tienda de mentira).
 *  - Y NO SE ESCONDE: la puerta dice cuantas tiendas ha dejado fuera, y por
 *    que, igual que el checklist.
 *  - UNA TIENDA REAL SIN CERTIFICAR SIGUE BLOQUEANDO: el codigo de salida del
 *    comando no cambia por esto.
 *
 * LA SALIDA SE LEE CON `Artisan::call` Y `Artisan::output`: la puerta nombra
 * lo que falta, y el nombre de la tienda de mentira NO tiene que aparecer.
 */
test('test_la_puerta_del_arranque_no_cuenta_la_tienda_de_demostracion', function () {
    // La tienda de DEMOSTRACION, la de verdad: la que siembran los
    // sembradores, con su producto y sus existencias SIN certificar.
    PosFixture::escenario();

    $codigo = Artisan::call('ops:check-opening-balances');
    $salida = Artisan::output();

    // La puerta NO la cuenta: sus saldos no se certifican nunca, asi que no
    // hay nada que bloquear por su causa.
    expect($codigo)->toBe(0)
        ->and($salida)->not->toContain('Producto de la caja');
});

/**
 * Y NO SE ESCONDE: la puerta dice cuantas tiendas ha dejado fuera, y por que.
 */
test('test_la_puerta_del_arranque_dice_cuantas_tiendas_de_demostracion_ha_dejado_fuera', function () {
    PosFixture::escenario();

    Artisan::call('ops:check-opening-balances');
    $salida = Artisan::output();

    // El NUMERO de las tiendas dejadas fuera, y el MOTIVO.
    expect($salida)->toContain('Tiendas de demostracion excluidas: 1')
        ->and($salida)->toContain('no es una tienda del negocio');
});

/**
 * UNA TIENDA REAL SIN CERTIFICAR SIGUE BLOQUEANDO: el codigo de salida del
 * comando no cambia por esto.
 */
test('test_una_tienda_real_sin_certificar_sigue_bloqueando_el_arranque', function () {
    PosFixture::escenario();

    // Una tienda REAL, con stock y SIN certificar.
    $tienda = Store::create(['name' => 'Sucursal Norte']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $codigo = Artisan::call('ops:check-opening-balances');
    $salida = Artisan::output();

    // La puerta BLOQUEA, y nombra a la tienda REAL que le falta el saldo.
    expect($codigo)->toBe(1)
        ->and($salida)->toContain('[saldo de stock] Tienda: Sucursal Norte | Producto: Café molido')
        // Y la de mentira NO sale: la puerta no la cuenta.
        ->and($salida)->not->toContain('Producto de la caja');
});
