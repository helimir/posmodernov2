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
 * EL SELECTOR DE TIENDA: la TIENDA ACTIVA de la sesion.
 *
 * REGLA que fija este fichero: *la tienda activa se guarda en la SESION y
 * sobrevive a la peticion*. Y la tienda activa es la que usa la CAJA: el
 * mismo contexto que resuelve las series, el plan de cuentas y la fecha de
 * negocio.
 *
 * Y POR QUE ESTA EN LA SESION Y NO EN EL USUARIO: la tienda activa es la
 * tienda donde se esta OPERANDO AHORA, no un dato de la persona. El legacy
 * hacia lo mismo (`$_SESSION['store_id']`), y el ambito es el de la sesion:
 * dos personas en el mismo navegador pueden estar en tiendas distintas, y la
 * sesion es lo que separa a una de otra.
 *
 * Y EL AMBITO DEL ROL NO SE TOCA: el selector elige DONDE se opera, no lo que
 * se puede leer. El ambito del rol sigue siendo el de las listas y de los
 * reportes, y el del `StoreScope` (F3-04) sigue siendo el que acota las
 * ventas.
 *
 * Y LA TIENDA NUNCA VIENE DEL CUERPO DE LA PETICION: la peticion PROPONE una
 * tienda y el servidor la COMPRUEBA contra las tiendas donde el usuario puede
 * operar. Una tienda que no esta permitida se rechaza con un 422, y el
 * contexto sigue siendo el de antes.
 *
 * Y LA TIENDA DE DEMOSTRACION NO ES UNA TIENDA QUE SE PUEDA ELEGIR (F3-62): no
 * es una tienda del negocio. Y EL ESCENARIO DE ESTE FICHERO LO DICE: la tienda
 * sembrada (que tiene el catalogo, el stock, las series y el plan de cuentas
 * del escenario) cambia de CODIGO y se convierte en una tienda DEL NEGOCIO, y
 * la fila con el codigo de la demostracion es una tienda nueva. La regla es
 * del CODIGO NATURAL, no de la fila: una prueba que solo usara la fila
 * sembrada probaria el nombre de una fila, no la regla.
 */
test('test_la_tienda_activa_se_guarda_en_la_sesion_y_sobrevive_a_la_peticion_siguiente', function () {
    $escenario = selector_escenario();

    // La peticion que CAMBIA la tienda activa.
    $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_negocio']])
        ->assertOk()
        ->assertJsonPath('id', $escenario['tienda_negocio']);

    // Y la peticion SIGUIENTE ya ve la tienda nueva: la sesion la recuerda.
    $this->actingAs($escenario['usuario'])
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('store.id', $escenario['tienda_negocio'])
            ->where('store.name', 'Sucursal Centro')
            ->etc());
});

test('test_cambiar_la_tienda_activa_a_una_tienda_no_permitida_falla_con_422', function () {
    $escenario = selector_escenario();

    // Una tienda que NO esta en el ambito del rol: el usuario tiene el
    // vinculo, pero el rol no alcanza esa tienda. El ambito manda.
    $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_fuera']])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // Y el contexto NO se ha movido: sigue en la tienda de antes.
    $this->actingAs($escenario['usuario'])
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('store.id', $escenario['tienda_al_lado'])
            ->etc());
});

test('test_cambiar_la_tienda_activa_se_anota_en_la_auditoria', function () {
    $escenario = selector_escenario();

    $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_negocio']])
        ->assertOk();

    $anotacion = DB::table('audit_logs')
        ->where('action', 'store.active_changed')
        ->orderByDesc('id')
        ->first();

    expect($anotacion)->not->toBeNull('El cambio de la tienda activa no quedo auditado.')
        ->and((int) $anotacion->user_id)->toBe((int) $escenario['usuario']->id)
        ->and((int) $anotacion->entity_id)->toBe($escenario['tienda_negocio'])
        ->and((int) $anotacion->store_id)->toBe($escenario['tienda_negocio']);
});

test('test_la_caja_cobra_en_la_tienda_activa_y_no_en_la_primera', function () {
    $escenario = selector_escenario();

    // La caja esta en la tienda ELEGIDA, no en la primera del vinculo.
    $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_negocio']])
        ->assertOk();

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

    // La venta es de la TIENDA ACTIVA. Antes del selector, esta venta habria
    // ido a la primera tienda del vinculo del usuario.
    $venta = DB::table('sales')->orderByDesc('id')->first();

    expect($venta)->not->toBeNull()
        ->and((int) $venta->store_id)->toBe($escenario['tienda_negocio']);
});

test('test_el_ambito_del_rol_no_se_mueve_con_el_selector', function () {
    $escenario = selector_escenario();

    // Antes del cambio, el ambito del rol son las tres tiendas de dentro.
    expect((new PosContext(DB::connection(), (int) $escenario['usuario']->id))->scopeIds())
        ->toEqualCanonicalizing([
            $escenario['tienda_al_lado'],
            $escenario['tienda_negocio'],
            $escenario['tienda_demo'],
        ]);

    $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_negocio']])
        ->assertOk();

    // Y despues, el MISMO ambito: el selector elige donde se opera, no lo que
    // se puede leer. El `StoreScope` de las ventas (F3-04) sigue siendo el del
    // rol.
    expect((new PosContext(DB::connection(), (int) $escenario['usuario']->id))->scopeIds())
        ->toEqualCanonicalizing([
            $escenario['tienda_al_lado'],
            $escenario['tienda_negocio'],
            $escenario['tienda_demo'],
        ]);
});

test('test_el_selector_no_se_ofrece_a_un_rol_sin_el_permiso_de_elegir_tienda', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    // Un rol que PUEDE leer las ventas pero NO puede elegir tienda.
    $rol = PermissionFixture::rol('sin-selector-'.uniqid(), [
        Permission::SalesRead->value,
    ]);

    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    // La pagina NO le ofrece el selector: un boton que va a fallar no es un
    // boton, es una trampa.
    $this->actingAs($usuario)
        ->get('/ventas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('active_store.id', $escenario['store_id'])
            ->where('active_store.stores', fn (mixed $tiendas): bool => count($tiendas) === 0)
            ->etc());

    // Y la escritura la rechaza el SERVIDOR, con su 403 de siempre.
    $this->actingAs($usuario)
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['store_id']])
        ->assertStatus(403);
});

/**
 * La TIENDA DE AL LADO: una segunda tienda, con el pais y el perfil fiscal de
 * la de demostracion.
 *
 * Y CON UN CODIGO PROPIO: el codigo natural de la demostracion es el de la
 * demostracion, y una tienda con ese codigo es una tienda de mentira (F3-62).
 */
function selector_tienda_al_lado(?int $countryId, ?int $profileId, ?string $codeName = null): int
{
    return (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de al lado del selector',
        'code_name' => $codeName ?? 'AL-LADO-'.uniqid(),
        'country_id' => $countryId,
        'fiscal_profile_id' => $profileId,
        'sort_order' => 9,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * El ESCENARIO del selector: tres tiendas dentro del ambito del rol (la del
 * negocio, la de al lado y la de demostracion) y una cuarta FUERA del ambito,
 * con un rol que alcanza las tres primeras y una persona con vinculo por las
 * cuatro, con la de al lado PRIMERO (la que el contexto elegiria sin selector).
 *
 * Y LA TIENDA DE DEMOSTRACION: la fila con el codigo natural de la
 * demostracion. Y LA TIENDA DEL NEGOCIO: la de la semilla, con el catalogo,
 * el stock, las series y el plan de cuentas del escenario, pero con OTRO
 * codigo (la regla es del codigo, no de la fila).
 *
 * @return array{
 *     tienda_negocio: int,
 *     tienda_al_lado: int,
 *     tienda_demo: int,
 *     tienda_fuera: int,
 *     product_id: int,
 *     payment_method_id: int,
 *     usuario: User
 * }
 */
function selector_escenario(): array
{
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $paisId = DB::table('stores')->where('id', $escenario['store_id'])->value('country_id');
    $perfilId = DB::table('stores')->where('id', $escenario['store_id'])->value('fiscal_profile_id');

    // La tienda de la semilla cambia de CODIGO: en cuanto su codigo deja de ser
    // el de la demostracion, es una tienda DEL NEGOCIO (con el catalogo, el
    // stock, las series y el plan de cuentas del escenario).
    DB::table('stores')->where('id', $escenario['store_id'])->update([
        'name' => 'Sucursal Centro',
        'code_name' => 'NEGOCIO-'.uniqid(),
    ]);

    // Y la tienda DE DEMOSTRACION es una fila nueva, con el codigo natural de
    // la demostracion.
    $tiendaDemo = selector_tienda_al_lado(
        $paisId === null ? null : (int) $paisId,
        $perfilId === null ? null : (int) $perfilId,
        BusinessStores::DEMO_CODE_NAME
    );

    $tiendaAlLado = selector_tienda_al_lado(
        $paisId === null ? null : (int) $paisId,
        $perfilId === null ? null : (int) $perfilId
    );

    $tiendaFuera = selector_tienda_al_lado(
        $paisId === null ? null : (int) $paisId,
        $perfilId === null ? null : (int) $perfilId
    );

    // El ROL: alcanza las tres tiendas de dentro y NO la de fuera.
    $rol = PermissionFixture::rol('cajero-dos-tiendas-'.uniqid(), [
        Permission::PosAccess->value,
        Permission::SalesCreate->value,
        Permission::StoreSelect->value,
    ]);

    PermissionFixture::ambito($rol, [$tiendaAlLado, (int) $escenario['store_id'], $tiendaDemo]);

    // La PERSONA: con vinculo por las cuatro, y con la de al lado PRIMERO: sin
    // selector, la tienda de la caja seria la de al lado.
    $usuario = PermissionFixture::usuarioEnTiendas($rol, [
        $tiendaAlLado,
        (int) $escenario['store_id'],
        $tiendaDemo,
        $tiendaFuera,
    ]);

    // La CAJA DEL DIA de la tienda del negocio, para el cobro: la caja
    // abierta es de la tienda donde se cobra.
    (new CashRegisterService(DB::connection()))->open(
        (int) $escenario['store_id'],
        (new PosContext(DB::connection()))->businessDateOf((int) $escenario['store_id']),
        '0.0000',
        null,
        (int) $usuario->id
    );

    return [
        'tienda_negocio' => (int) $escenario['store_id'],
        'tienda_al_lado' => $tiendaAlLado,
        'tienda_demo' => $tiendaDemo,
        'tienda_fuera' => $tiendaFuera,
        'product_id' => (int) $escenario['product_id'],
        'payment_method_id' => (int) $escenario['payment_method_id'],
        'usuario' => $usuario,
    ];
}
