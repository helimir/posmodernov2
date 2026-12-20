<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-55 — LA FICHA DE LA VENTA DICE SI SU DIA ESTA CERRADO, y ofrece el
 * camino para reabrirlo.
 *
 * Reglas que fija:
 *
 *  - UNA VENTA DE UN DIA CERRADO NO SE ANULA SIN REABRIR ESE DIA: el Z
 *    sellado es el cierre HECHO, y corregir la venta sin reabrirlo dejaria un
 *    Z que ya no describe el dia. El servidor ya lo dice con un 422.
 *  - Y LA PANTALLA NO PUEDE DEJARLO AHI: un error que no dice por donde seguir
 *    es un callejon sin salida. La ficha dice que el dia esta cerrado, y
 *    ofrece el camino (el dia de la caja) a quien puede reabrirlo.
 *  - Y EL ESTADO LO LEE EL DOMINIO (`CashRegisterService::statusFor()`), no la
 *    pantalla: el mostrador y la ficha tienen que decir lo MISMO.
 */

/**
 * Una VENTA cobrada, con su fecha de negocio.
 *
 * @return array{0: array<string, mixed>, 1: User, 2: int, 3: string}
 */
function dia_cerrado_venta(mixed $test): array
{
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('vendedor-'.uniqid(), ['sales.create', 'sales.read']);

    $usuario = PermissionFixture::usuarioConCaja($rol, $escenario['store_id']);

    $cobro = $test->actingAs($usuario)->postJson('/caja/cobrar', [
        'lines' => [
            ['product_id' => $escenario['product_id'], 'quantity' => '2', 'unit_price' => '25.0000'],
        ],
        'payments' => [
            ['payment_method_id' => $escenario['payment_method_id'], 'amount' => '58.0000'],
        ],
    ]);

    $cobro->assertCreated();

    $saleId = (int) $cobro->json('sale_id');

    $fecha = substr((string) DB::table('sales')->where('id', $saleId)->value('sale_date'), 0, 10);

    return [$escenario, $usuario, $saleId, $fecha];
}

/**
 * CON EL DIA CERRADO: la ficha lo dice.
 */
test('test_la_ficha_de_la_venta_dice_que_su_dia_esta_cerrado', function () {
    [$escenario, $usuario, $saleId, $fecha] = dia_cerrado_venta($this);

    // EL DIA SE CIERRA: el Z sellado es el cierre HECHO.
    DB::table('cash_registers')
        ->where('store_id', $escenario['store_id'])
        ->where('business_date', $fecha)
        ->update(['status' => 'closed']);

    $this->actingAs($usuario)
        ->get('/ventas/'.$saleId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('sales/show')
            ->where('sale.day_closed', true)
            ->etc());
});

/**
 * CON EL DIA ABIERTO: no hay nada que avisar. Un aviso que aparece cuando no
 * hay nada que avisar es un aviso que nadie lee.
 */
test('test_la_ficha_de_la_venta_no_avisa_cuando_su_dia_esta_abierto', function () {
    [, $usuario, $saleId] = dia_cerrado_venta($this);

    $this->actingAs($usuario)
        ->get('/ventas/'.$saleId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('sales/show')
            ->where('sale.day_closed', false)
            ->etc());
});
