<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Fiscal\NumberSeries;
use App\Domain\Order\OrderInput;
use App\Domain\Order\OrderLineInput;
use App\Domain\Order\OrderService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-67-f — LA FICHA del pedido: sus lineas, su total y lo que se le puede
 * hacer.
 *
 * REGLA que fija: *la ficha del pedido es la del COMPROMISO*: lo que pidio el
 * cliente, a que precio, y en que estado esta.
 *
 * Y LAS TRES REGLAS DE ESTE TEST:
 *
 *  - EL TOTAL ES EL DEL MOTOR, con las lineas PEDIDAS: la ficha no guarda
 *    totales, y un total guardado aparte del motor es una segunda verdad.
 *  - LOS BOTONES SON UNA CORTESIA: el permiso es la ley, y el boton sale solo
 *    donde el permiso lo permite (y el servidor lo vuelve a comprobar).
 *  - UN PEDIDO DE OTRA TIENDA NO EXISTE: el alcance lo pone el modelo
 *    (`StoreScope`), y es un 404, no se le dice que existe.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function pedido_de_ficha_usuario(int $storeId, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('pedido-de-ficha-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $storeId);
}

/**
 * Un pedido RECIBIDO en la base, con su linea y su precio.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_para_la_ficha(array $escenario, int $clienteId): array
{
    $servicio = new OrderService(
        DB::connection(),
        new NumberSeries(DB::connection()),
    );

    return $servicio->place(new OrderInput(
        storeId: $escenario['store_id'],
        customerId: $clienteId,
        seriesId: $escenario['order_series_id'],
        lines: [
            new OrderLineInput(
                productId: $escenario['product_id'],
                quantity: '2',
                unitPrice: '25.0000',
                discount: '0.0000',
            ),
        ],
        businessDate: '2026-12-27',
        placedAt: new DateTimeImmutable('2026-12-27 10:00:00'),
    ));
}

/**
 * LA FICHA MUESTRA LAS LINEAS Y EL TOTAL, Y SOLO LOS BOTONES QUE PUEDE.
 *
 * REGLA que fija: *el total de la ficha es el del MOTOR*, con las lineas
 * PEDIDAS. Y los botones son una cortesia: el permiso es la ley.
 */
test('test_la_ficha_muestra_las_lineas_y_solo_los_botones_que_puede', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $pedido = pedido_para_la_ficha($escenario, $clienteId);

    // 1. QUIEN SOLO PUEDE VER: ve la ficha, pero no los botones de escribir.
    $lector = pedido_de_ficha_usuario($escenario['store_id'], [Permission::OrderRead->value]);

    $this->actingAs($lector)->get('/pedidos/'.$pedido['id'])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('orders/show')
            ->where('order.reference_no', $pedido['reference_no'])
            ->where('order.status', 'placed')
            ->where('order.lines.0.unit_price', '25.0000')
            ->where('order.totals.grand_total', '58.0000')
            ->where('order.can_confirm', false)
            ->where('order.can_cancel', false)
        );

    // 2. QUIEN PUEDE CONFIRMAR: el boton sale, y el permiso lo pone el
    //    SERVIDOR.
    $supervisor = pedido_de_ficha_usuario($escenario['store_id'], [
        Permission::OrderRead->value,
        Permission::OrderConfirm->value,
    ]);

    $this->actingAs($supervisor)->get('/pedidos/'.$pedido['id'])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('order.can_confirm', true)
            ->where('order.can_cancel', false)
        );
});

/**
 * UN PEDIDO DE OTRA TIENDA NO EXISTE.
 *
 * REGLA que fija: *el alcance lo pone el modelo* (`StoreScope`): un pedido de
 * otra tienda es un 404, no se le dice a quien pregunta que existe.
 */
test('test_un_pedido_de_otra_tienda_no_existe', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $pedido = pedido_para_la_ficha($escenario, $clienteId);

    // La TIENDA DE AL LADO, con el pais y el perfil de la primera (para que
    // su moneda sea la misma).
    $paisId = DB::table('stores')
        ->where('id', $escenario['store_id'])
        ->value('country_id');

    $otraTienda = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de al lado',
        'code_name' => 'AL-LADO-PEDIDO',
        'country_id' => $paisId === null ? null : (int) $paisId,
        'fiscal_profile_id' => $escenario['profile_id'],
        'sort_order' => 8,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    PermissionFixture::catalogo();

    // El ROL con AMBITO en la tienda de al lado: sin ambito, un rol alcanza
    // todas las tiendas, y el pedido se veria.
    $rol = PermissionFixture::rol('pedido-de-otra-tienda-'.uniqid(), [
        Permission::OrderRead->value,
    ]);

    PermissionFixture::ambito($rol, [$otraTienda]);

    $deLaOtra = PermissionFixture::usuario($rol, $otraTienda);

    $this->actingAs($deLaOtra)->get('/pedidos/'.$pedido['id'])->assertNotFound();
});
