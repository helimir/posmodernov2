<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\ReportFixture;
use Tests\Fixtures\VoidRequestFixture;

/**
 * LA PUERTA del panel: lo que la pantalla recibe.
 *
 * Reglas que fija:
 *
 *  - sin sesion, la pagina REDIRIGE (no responde 200 con una pantalla
 *    vacia);
 *  - el panel es de UNA tienda, la ACTIVA, la donde se opera (F3-11), y lo
 *    dice con su nombre, su codigo y su MONEDA;
 *  - el "HOY" del panel es la FECHA DE NEGOCIO de la tienda, no la del
 *    servidor: un panel que cambia de cifra a medianoche no sirve para cerrar
 *    el dia;
 *  - las peticiones de anulacion pendientes SOLO las ve quien puede
 *    ejecutarlas (`sales.void`): esa cola es la mesa de trabajo de quien
 *    anula, no un parte del dia.
 */

/**
 * Una TIENDA del panel: con su RELOJ (su zona horaria) y su MONEDA.
 */
function tienda_de_la_puerta(string $nombre = 'Tienda del panel', string $zona = 'America/Caracas'): int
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
 * La PERSONA que opera en la tienda.
 */
function persona_de_la_puerta(int $storeId): User
{
    $usuario = User::factory()->create();

    DB::table('user_stores')->insert([
        'user_id' => $usuario->id,
        'store_id' => $storeId,
        'status' => 'active',
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $usuario;
}

/**
 * Las PUERTAS de la pagina: quien entra y cuando no entra.
 */
test('test_las_puertas_del_panel_redirigen_sin_sesion_y_no_abren_sin_tienda', function () {
    // SIN SESION: redirige, no sirve una pantalla vacia.
    $this->get('/dashboard')->assertRedirect('/login');

    // CON SESION Y SIN TIENDA ACTIVA: no hay panel, y la respuesta lo dice.
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertStatus(409);
});

/**
 * El panel dice DE QUE TIENDA habla, y con que MONEDA.
 *
 * REGLA: *el panel es de UNA tienda, la activa, la donde se opera*. Y lo dice
 * con su nombre, su codigo natural y la moneda de la tienda: un panel con la
 * moneda de otro pais es un panel que nadie puede leer.
 */
test('test_el_panel_dice_de_que_tienda_habla_y_con_que_moneda', function () {
    $storeId = tienda_de_la_puerta('Sucursal del Norte');
    $usuario = persona_de_la_puerta($storeId);

    $this->actingAs($usuario)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('dashboard')
            ->where('store.id', $storeId)
            ->where('store.name', 'Sucursal del Norte')
            ->where('currency.code', 'VES')
            ->where('currency.decimals', 2)
            ->etc());
});

/**
 * El "HOY" del panel es el dia de la TIENDA, no el del SERVIDOR.
 *
 * REGLA: *los datos de hoy son los de la FECHA DE NEGOCIO de la tienda*. El
 * reloj se congela a las tres de la mañana (hora del servidor): en Caracas
 * todavia es el dia ANTERIOR, y el panel tiene que contar ESE dia.
 */
test('test_el_panel_dice_el_dia_de_la_tienda_y_no_el_del_servidor', function () {
    $this->travelTo(now()->parse('2026-01-15 03:00:00'));

    $storeId = tienda_de_la_puerta();
    $usuario = persona_de_la_puerta($storeId);

    // La venta es del dia de la TIENDA: en Caracas, todavia el 14.
    ReportFixture::sale([
        'store_id' => $storeId,
        'date' => '2026-01-14',
        'grand_total' => '58.0000',
    ]);

    // Y la del dia del SERVIDOR, que NO es el dia del panel.
    ReportFixture::sale([
        'store_id' => $storeId,
        'date' => '2026-01-15',
        'grand_total' => '999.0000',
    ]);

    $this->actingAs($usuario)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('business_date', '2026-01-14')
            ->where('sales.count', 1)
            ->where('sales.grand_total', '58.0000')
            ->etc());
});

/**
 * Las peticiones de anulacion pendientes SOLO las ve quien puede ANULAR.
 *
 * REGLA: *la cola de las anulaciones es la mesa de trabajo de quien las
 * ejecuta*. El cajero pide (`sales.void_request`); el contador las ejecuta
 * (`sales.void`). El panel no le enseña la mesa de trabajo ajena al que la
 * tiene.
 */
test('test_las_peticiones_de_anulacion_solo_las_ve_quien_puede_anular', function () {
    PermissionFixture::catalogo();

    $storeId = tienda_de_la_puerta();
    $fecha = now()->format('Y-m-d');

    $saleId = ReportFixture::sale([
        'store_id' => $storeId,
        'date' => $fecha,
        'grand_total' => '58.0000',
    ]);

    VoidRequestFixture::solicitud($saleId, $storeId, 'Se vendio el producto equivocado');

    // EL QUE PUEDE ANULAR: el contador.
    $contador = PermissionFixture::usuario(
        PermissionFixture::rol('contador-panel-'.uniqid(), [
            Permission::DashboardRead->value,
            Permission::SalesVoid->value,
        ]),
        $storeId
    );

    $this->actingAs($contador)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('void_requests.total', 1)
            ->has('void_requests.items', 1)
            ->where('void_requests.items.0.sale_id', $saleId)
            ->etc());

    // Y EL QUE NO PUEDE: el cajero, que solo PIDE la anulacion.
    $cajero = PermissionFixture::usuario(
        PermissionFixture::rol('cajero-panel-'.uniqid(), [
            Permission::DashboardRead->value,
            Permission::SalesVoidRequest->value,
        ]),
        $storeId
    );

    $this->actingAs($cajero)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('void_requests', null)
            ->etc());
});
