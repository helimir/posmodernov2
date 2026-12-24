<?php

use App\Domain\Accounting\CashRegisterService;
use App\Domain\Auth\Enums\Permission;
use App\Domain\Stores\BusinessStores;
use App\Models\User;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-62-T — EL POS NO OFRECE LA TIENDA DE DEMOSTRACION.
 *
 * EL DEFECTO: la lista de tiendas del selector de la caja era SUYA. No era la
 * de `BusinessStores`, que es donde vive la regla de QUE TIENDA CUENTA (la
 * F3-61 la dejo ahi, y la consumen la puerta del arranque y el checklist del
 * corte). Y el POS ofrecia todas las tiendas activas, INCLUIDA la de
 * demostracion: en una instalacion real, el cajero podia OPERAR y VENDER en la
 * tienda de demostracion, que no tiene cuentas, ni perfil fiscal de
 * produccion, ni nada del negocio.
 *
 * REGLAS que fija este fichero:
 *
 *  - EL POS OFRECE SOLO LAS TIENDAS DEL NEGOCIO: la lista del selector sale de
 *    la MISMA regla que la puerta y el checklist (`BusinessStores`), no de su
 *    propia nocion.
 *  - Y SI EL AMBITO DE LA PERSONA SOLO TIENE LA TIENDA DE DEMOSTRACION, EL
 *    SELECTOR NO OFRECE NADA: no una tienda de mentira.
 *  - Y EN UNA INSTALACION DE DEMOSTRACION (sin ninguna tienda del negocio) LA
 *    CAJA COBRA EN LA TIENDA DE DEMOSTRACION: una instalacion recien sembrada
 *    no tiene ninguna otra, y una caja sin tienda no tiene donde cobrar.
 *  - Y LA TIENDA DE DEMOSTRACION NO SE PUEDE ELEGIR: cambiar a la tienda de
 *    demostracion se rechaza con su 422, como se rechaza cualquier tienda
 *    donde la persona no puede operar.
 */
test('test_el_selector_no_ofrece_la_tienda_de_demostracion', function () {
    $escenario = escenario_con_negocio();

    // La lista del selector: SOLO la tienda del negocio. La de demostracion
    // esta en el ambito de la persona y en su vinculo, y no sale.
    $this->actingAs($escenario['usuario'])
        ->get('/ventas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('active_store.stores', fn (mixed $tiendas): bool => collect($tiendas)->pluck('id')->all() === [$escenario['negocio']])
            ->etc());
});

/**
 * Y LA CAJA NO COBRA EN ELLA: la tienda donde se cobra sale de la MISMA regla.
 */
test('test_la_caja_no_cobra_en_la_tienda_de_demostracion', function () {
    $escenario = escenario_con_negocio();

    // La caja abre en la tienda DEL NEGOCIO, aunque la de demostracion sea la
    // PRIMERA del vinculo: sin la regla, abriria en la tienda de mentira.
    $this->actingAs($escenario['usuario'])
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('store.id', $escenario['negocio'])
            ->etc());

    // Y el cobro va a esa tienda.
    $this->actingAs($escenario['usuario'])
        ->postJson('/caja/cobrar', [
            'lines' => [
                [
                    'product_id' => $escenario['product_id'],
                    'quantity' => '2',
                    'unit_price' => '25.0000',
                ],
            ],
            'payments' => [
                [
                    'payment_method_id' => $escenario['payment_method_id'],
                    'amount' => '58.0000',
                ],
            ],
        ])
        ->assertCreated();

    $venta = DB::table('sales')->orderByDesc('id')->first();

    expect((int) $venta->store_id)->toBe($escenario['negocio'])
        ->and((int) $venta->store_id)->not->toBe($escenario['demostracion']);
});

/**
 * Y NO SE PUEDE ELEGIR: cambiar a la tienda de demostracion se rechaza.
 */
test('test_no_se_puede_cambiar_la_tienda_activa_a_la_tienda_de_demostracion', function () {
    $escenario = escenario_con_negocio();

    $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['demostracion']])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // Y el contexto NO se ha movido: sigue en la tienda del negocio.
    $this->actingAs($escenario['usuario'])
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('store.id', $escenario['negocio'])
            ->etc());
});

/**
 * Y SI EL AMBITO SOLO TIENE LA TIENDA DE DEMOSTRACION, EL SELECTOR NO OFRECE
 * NADA: no una tienda de mentira.
 */
test('test_el_selector_no_ofrece_nada_si_el_ambito_solo_tiene_la_tienda_de_demostracion', function () {
    $escenario = escenario_con_negocio();

    // Una persona cuyo ambito es SOLO la tienda de demostracion.
    $rol = PermissionFixture::rol('solo-demonstracion-'.uniqid(), [
        Permission::PosAccess->value,
        Permission::SalesCreate->value,
        Permission::SalesRead->value,
        Permission::StoreSelect->value,
    ]);

    PermissionFixture::ambito($rol, [$escenario['demostracion']]);

    $usuario = PermissionFixture::usuarioEnTiendas($rol, [$escenario['demostracion']]);

    $this->actingAs($usuario)
        ->get('/ventas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('active_store.stores', fn (mixed $tiendas): bool => count($tiendas) === 0)
            ->etc());
});

/**
 * Y EN UNA INSTALACION DE DEMOSTRACION LA CAJA COBRA EN LA TIENDA DE
 * DEMOSTRACION: es la unica que hay, y una caja sin tienda no cobra.
 */
test('test_en_una_instalacion_de_demostracion_la_caja_cobra_en_la_tienda_de_demostracion', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('cajero-de-demostracion-'.uniqid(), [
        Permission::PosAccess->value,
        Permission::SalesCreate->value,
        Permission::SalesRead->value,
        Permission::StoreSelect->value,
    ]);

    $usuario = PermissionFixture::usuarioEnTiendas($rol, [(int) $escenario['store_id']]);

    // La caja abre en la tienda de demostracion: la instalacion no tiene
    // ninguna tienda del negocio.
    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('store.id', (int) $escenario['store_id'])
            ->etc());

    // Y el selector NO ofrece nada: la unica tienda que hay es de
    // demostracion, y no es una tienda del negocio.
    $this->actingAs($usuario)
        ->get('/ventas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('active_store.stores', fn (mixed $tiendas): bool => count($tiendas) === 0)
            ->etc());
});

/**
 * Y UNA TIENDA SIN MONEDA NO ES UNA TIENDA DONDE LA CAJA COBRA: una tienda sin
 * perfil fiscal ni pais no tiene moneda, y el motor de impuestos no puede
 * cobrar ahi. La instalacion de DEMOSTRACION (la que se siembra) tiene la
 * tienda de demostracion y, quiza, un almacen de mas (como el que usa el E2E
 * de las transferencias): con ese almacen delante, la caja sigue en la tienda
 * de demostracion, porque es la unica donde puede cobrar.
 */
test('test_una_tienda_sin_moneda_no_toma_el_lugar_de_la_tienda_de_demostracion', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    // Un almacen de mas, SIN MONEDA: ni perfil fiscal ni pais. Es el almacen
    // que se crea por debajo en el E2E de las transferencias.
    $almacen = (int) DB::table('stores')->insertGetId([
        'name' => 'Almacen destino del E2E',
        'code_name' => 'E2E-ALMACEN',
        'sort_order' => 99,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $rol = PermissionFixture::rol('cajero-de-demostracion-'.uniqid(), [
        Permission::PosAccess->value,
        Permission::SalesCreate->value,
        Permission::SalesRead->value,
        Permission::StoreSelect->value,
    ]);

    $usuario = PermissionFixture::usuarioEnTiendas($rol, [(int) $escenario['store_id']]);

    // La caja sigue en la tienda de demostracion: es la unica donde puede
    // cobrar.
    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('store.id', (int) $escenario['store_id'])
            ->etc());

    // Y el almacen sin moneda NO se ofrece: un boton que va a fallar no es un
    // boton.
    $this->actingAs($usuario)
        ->get('/ventas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('active_store.stores', fn (mixed $tiendas): bool => count($tiendas) === 0)
            ->etc());

    expect($almacen)->toBeGreaterThan(0);
});

/**
 * EL ESCENARIO CON LAS DOS TIENDAS: la de DEMOSTRACION (que no es del
 * negocio) y una del NEGOCIO.
 *
 * Y LA TIENDA DEL NEGOCIO ES LA DE LA SEMBRADA, CON OTRO CODIGO: la regla es
 * del CODIGO NATURAL, no de la fila. Una prueba que solo usara la fila
 * sembrada probaria el nombre de una fila, no la regla.
 *
 * @return array{
 *     negocio: int,
 *     demostracion: int,
 *     product_id: int,
 *     payment_method_id: int,
 *     usuario: User
 * }
 */
function escenario_con_negocio(): array
{
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    // La tienda de la semilla (con el catalogo, el stock, las series y el
    // plan de cuentas del escenario) cambia de CODIGO: en cuanto su codigo
    // deja de ser el de la demostracion, es una tienda DEL NEGOCIO.
    DB::table('stores')->where('id', $escenario['store_id'])->update([
        'code_name' => 'NEGOCIO-'.uniqid(),
        'name' => 'Sucursal Norte',
    ]);

    // Y la tienda DE DEMOSTRACION es una fila nueva, con el codigo natural de
    // la demostracion: eso es lo que la regla mira.
    $demostracion = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de demostracion',
        'code_name' => BusinessStores::DEMO_CODE_NAME,
        'sort_order' => 0,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $rol = PermissionFixture::rol('cajero-del-negocio-'.uniqid(), [
        Permission::PosAccess->value,
        Permission::SalesCreate->value,
        Permission::SalesRead->value,
        Permission::StoreSelect->value,
    ]);

    // El AMBITO del rol alcanza las dos tiendas: la exclusion no viene del
    // ambito, viene de la regla.
    PermissionFixture::ambito($rol, [$demostracion, (int) $escenario['store_id']]);

    // Y la PERSONA tiene vinculo por las dos, con la de DEMOSTRACION PRIMERO:
    // sin la regla, la caja abriria en la tienda de mentira.
    $usuario = PermissionFixture::usuarioEnTiendas($rol, [$demostracion, (int) $escenario['store_id']]);

    // La CAJA DEL DIA de la tienda del negocio, para el cobro.
    (new CashRegisterService(DB::connection()))->open(
        (int) $escenario['store_id'],
        (new PosContext(DB::connection()))->businessDateOf((int) $escenario['store_id']),
        '0.0000',
        null,
        (int) $usuario->id
    );

    return [
        'negocio' => (int) $escenario['store_id'],
        'demostracion' => $demostracion,
        'product_id' => (int) $escenario['product_id'],
        'payment_method_id' => (int) $escenario['payment_method_id'],
        'usuario' => $usuario,
    ];
}
