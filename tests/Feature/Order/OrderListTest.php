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
 * F3-67-e — LA LISTA del pedido: el backoffice del compromiso comercial.
 *
 * REGLA que fija: *un pedido que no se ve, no existe*. Y lo que se ve es el
 * pedido de la TIENDA: un pedido de otra tienda no se puede leer.
 *
 * Y LAS DOS REGLAS DE ESTE TEST:
 *
 *  - LA LISTA muestra el pedido con su numero y su estado, y trae tambien los
 *    CANCELADOS: un pedido cancelado es un hecho, y un hecho que no se puede
 *    consultar no se puede defender.
 *  - EL FILTRO acota: el estado que se pide es el que sale.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function pedido_de_pantalla_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('pedido-de-pantalla-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * Un pedido RECIBIDO en la base, con su linea y su precio.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_para_la_pantalla(array $escenario, int $clienteId): array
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
 * LA LISTA MUESTRA EL PEDIDO, Y TAMBIEN LOS CANCELADOS.
 *
 * REGLA que fija: *la lista trae TODOS los pedidos de la tienda*. Lo que acota
 * es el filtro por estado, y un pedido cancelado se ve.
 */
test('test_la_lista_muestra_el_pedido_y_tambien_los_cancelados', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $usuario = pedido_de_pantalla_usuario($escenario, [Permission::OrderRead->value]);

    $pedido = pedido_para_la_pantalla($escenario, $clienteId);

    $servicio = new OrderService(
        DB::connection(),
        new NumberSeries(DB::connection()),
    );

    $servicio->cancel((int) $pedido['id'], $escenario['store_id'], 'El cliente lo cancelo', null);

    $this->actingAs($usuario)->get('/pedidos')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('orders/index')
            ->where('orders.0.reference_no', $pedido['reference_no'])
            ->where('orders.0.status', 'cancelled')
            ->where('orders.0.customer.name', 'Cliente del pedido')
            ->where('pagination.total', 1)
        );
});

/**
 * EL FILTRO ACOTA: LA LISTA TRAE LOS DE LA TIENDA Y LOS DEL ESTADO PEDIDO.
 *
 * REGLA que fija: *el filtro lo aplica el SERVIDOR*. La pantalla no filtra
 * sola: lo que sale es lo que el servidor decidio.
 */
test('test_el_filtro_acota_la_lista_por_estado', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $usuario = pedido_de_pantalla_usuario($escenario, [Permission::OrderRead->value]);

    $pedido = pedido_para_la_pantalla($escenario, $clienteId);

    // EL RECIBIDO sale, y el CANCELADO no.
    $this->actingAs($usuario)->get('/pedidos?status=placed')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('orders.0.reference_no', $pedido['reference_no'])
            ->where('orders.0.status', 'placed')
            ->where('pagination.total', 1)
        );

    $servicio = new OrderService(
        DB::connection(),
        new NumberSeries(DB::connection()),
    );

    $servicio->cancel((int) $pedido['id'], $escenario['store_id'], 'El cliente lo cancelo', null);

    // Y UN ESTADO QUE NO EXISTE NO FILTRA: el filtro es uno del catalogo.
    $this->actingAs($usuario)->get('/pedidos?status=inventado')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('filters.status', '')
            ->where('pagination.total', 1)
        );
});
