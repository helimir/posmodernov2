<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Auth\Enums\Permission;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Stores\BusinessStores;
use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-71-b3 — EL ALTA DE UNA TIENDA DESDE LA APLICACION.
 *
 * REGLA que fija: *una tienda se da de alta DESDE LA APLICACION*. Antes de
 * esta unidad el unico camino era el SQL, y el dominio (F3-71-b2) no tenia
 * puerta por la que hablarle.
 *
 * Y LAS TRES PIEZAS DE LA PUERTA:
 *
 *  - el PERMISO (`store.create`), que **no** es `store.update`: cambiar la
 *    configuracion de la tienda activa es supervisar; INSTALAR una tienda es
 *    otra cosa, y la instala el superusuario (el mismo criterio que dejo
 *    `user.create` en sus manos en la F3-71-a);
 *  - el ENDPOINT (`POST /api/tiendas`), que devuelve el 201 con la tienda y
 *    el 422 con el motivo cuando no puede;
 *  - la AUDITORIA (`store.created`): quien instalo la tienda, desde donde y
 *    con que datos.
 *
 * Y LA TIENDA DE DEMOSTRACION NO ES UNA TIENDA DEL NEGOCIO: la pantalla
 * lista las de `BusinessStores`, la misma regla que leen la puerta del
 * arranque y el selector del mostrador (F3-61 y F3-62).
 */

/**
 * Los DATOS del alta: el nombre, el codigo natural, el pais y la inscripcion
 * fiscal.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function datosDeAltaDeTienda(array $extra = []): array
{
    return array_merge([
        'name' => 'Sucursal Norte',
        'code_name' => 'NORTE-'.uniqid(),
        'country_id' => (int) DB::table('countries')->where('iso_code', 'VE')->value('id'),
        'tax_id' => 'J-12345678-9',
    ], $extra);
}

/**
 * El ESCENARIO del alta: quien administra las tiendas del negocio.
 *
 * Y ES EL SUPERUSUARIO: su poder no viene de la matriz de permisos, sino del
 * `Gate::before`, que lo reconoce por su rol. El que INSTALA una tienda es el
 * superusuario, el mismo criterio que dejo `user.create` en sus manos en la
 * F3-71-a.
 */
function escenarioDelAltaDeTienda(int $storeId): User
{
    PermissionFixture::catalogo();

    return PermissionFixture::usuario(PermissionFixture::superusuario(), $storeId);
}

/**
 * LA PANTALLA DE LAS TIENDAS lista las tiendas DEL NEGOCIO, y la de
 * demostracion NO sale: no es una tienda del negocio.
 */
test('test_la_pantalla_de_las_tiendas_lista_las_tiendas_del_negocio_y_no_la_de_demostracion', function () {
    $escenario = PosFixture::escenario();

    $admin = escenarioDelAltaDeTienda($escenario['store_id']);

    // La tienda de la semilla es la de DEMOSTRACION: deja de serlo para que
    // el negocio tenga una tienda propia, y la de demostracion se crea aparte.
    DB::table('stores')->where('id', $escenario['store_id'])->update([
        'name' => 'Sucursal Centro',
        'code_name' => 'NEGOCIO-'.uniqid(),
    ]);

    $demoId = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de demostracion',
        'code_name' => BusinessStores::DEMO_CODE_NAME,
        'sort_order' => 0,
        'status' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $respuesta = $this->actingAs($admin)->get('/tiendas')->assertOk();

    $respuesta->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('stores/index')
        // Y LA LISTA es la del NEGOCIO: la tienda propia esta.
        ->has('stores', 1)
        ->where('stores.0.id', (int) $escenario['store_id'])
        ->where('stores.0.name', 'Sucursal Centro')
        // Y el selector trae los PAISES: el pais es el que trae la moneda
        // y el regimen de la tienda.
        ->has('countries')
        ->etc());

    // Y LA TIENDA DE DEMOSTRACION NO ESTA: no es una tienda del negocio, y la
    // lista sale de `BusinessStores`, la misma regla que leen la puerta del
    // arranque y el selector del mostrador.
    $listadas = array_column($respuesta->viewData('page')['props']['stores'], 'id');

    expect($listadas)->not->toContain($demoId)
        ->and($listadas)->toContain((int) $escenario['store_id']);
});

/**
 * Sin el permiso de alta, no se da de alta ninguna tienda.
 */
test('test_sin_el_permiso_de_alta_no_se_da_de_alta_ninguna_tienda', function () {
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $cajero = PermissionFixture::usuario(
        PermissionFixture::rol('cajero-'.uniqid(), [Permission::SalesCreate->value]),
        $escenario['store_id'],
    );

    $alta = datosDeAltaDeTienda();

    $this->actingAs($cajero)
        ->postJson('/api/tiendas', $alta)
        ->assertStatus(403);

    expect(DB::table('stores')->where('name', $alta['name'])->count())->toBe(0);
});

/**
 * El ALTA por la aplicacion deja la tienda con sus cinco piezas: el reloj, la
 * inscripcion fiscal, el plan de cuentas y el medio de pago en efectivo.
 */
test('test_el_alta_desde_la_aplicacion_deja_la_tienda_con_su_reloj_su_inscripcion_fiscal_y_su_plan', function () {
    $escenario = PosFixture::escenario();

    $admin = escenarioDelAltaDeTienda($escenario['store_id']);

    $alta = datosDeAltaDeTienda();

    $respuesta = $this->actingAs($admin)
        ->postJson('/api/tiendas', $alta)
        ->assertCreated()
        ->assertJsonPath('code_name', strtoupper($alta['code_name']));

    $tiendaId = (int) $respuesta->json('id');

    // 1. LA TIENDA: su nombre, su codigo natural y su pais.
    $fila = DB::table('stores')->where('id', $tiendaId)->first();

    expect($fila)->not->toBeNull('La tienda no se dio de alta.')
        ->and((string) $fila->name)->toBe($alta['name'])
        ->and((int) $fila->country_id)->toBe((int) $alta['country_id']);

    // 2. EL RELOJ: el del PAIS de la tienda.
    $ajustes = DB::table('store_settings')->where('store_id', $tiendaId)->first();

    expect($ajustes)->not->toBeNull('La tienda no tiene configuracion.')
        ->and((string) $ajustes->timezone)->toBe('America/Caracas');

    // 3. LA INSCRIPCION FISCAL: el identificativo del emisor.
    $inscripcion = DB::table('store_fiscal_registrations')->where('store_id', $tiendaId)->first();

    expect($inscripcion)->not->toBeNull('La tienda no tiene inscripcion fiscal.')
        ->and((string) $inscripcion->tax_id)->toBe($alta['tax_id']);

    // 4. EL PLAN DE CUENTAS por defecto: sin el, la caja no cobra.
    $plan = new ChartOfAccounts(DB::connection());

    expect($plan->plan($tiendaId))->toBe([
        'cash' => '1100000',
        'receivable' => '1200000',
        'revenue' => '4010000',
        'tax_payable' => '2110000',
        'liability' => '2100000',
        'equity' => '3100000',
        'inventory' => '1300000',
        'gift_card_liability' => '2120000',
        'inventory_in_transit' => '1310000',
    ])->and($plan->missingRoles($tiendaId))->toBe([]);

    // 5. Y EL MEDIO DE PAGO EN EFECTIVO: sin el, la caja no cobra en efectivo.
    $medio = DB::table('payment_method_stores')
        ->join('payment_methods', 'payment_methods.id', '=', 'payment_method_stores.payment_method_id')
        ->where('payment_method_stores.store_id', $tiendaId)
        ->where('payment_methods.type', 'cash')
        ->first();

    expect($medio)->not->toBeNull('La tienda no tiene medio de pago en efectivo.');
});

/**
 * EL ALTA de una tienda queda AUDITADA: quien la instalo, sobre cual y con
 * que datos.
 */
test('test_el_alta_de_una_tienda_queda_auditada', function () {
    $escenario = PosFixture::escenario();

    $admin = escenarioDelAltaDeTienda($escenario['store_id']);

    $alta = datosDeAltaDeTienda();

    $this->actingAs($admin)->postJson('/api/tiendas', $alta)->assertCreated();

    $auditoria = DB::table('audit_logs')
        ->where('action', 'store.created')
        ->orderByDesc('id')
        ->first();

    expect($auditoria)->not->toBeNull('El alta no quedo auditada.')
        ->and((int) $auditoria->user_id)->toBe((int) $admin->id)
        ->and((string) $auditoria->entity_type)->toBe('store')
        ->and((string) $auditoria->ip_address)->not->toBe('');
});

/**
 * Un codigo natural REPETIDO se rechaza, y el motivo sale del CATALOGO: el
 * servidor dice lo que no puede ser.
 */
test('test_un_codigo_natural_repetido_se_rechaza_con_el_motivo_del_catalogo', function () {
    $escenario = PosFixture::escenario();

    $admin = escenarioDelAltaDeTienda($escenario['store_id']);

    $alta = datosDeAltaDeTienda();

    $this->actingAs($admin)->postJson('/api/tiendas', $alta)->assertCreated();

    $repetida = datosDeAltaDeTienda([
        'code_name' => $alta['code_name'],
        'name' => 'Otra tienda con el mismo codigo',
    ]);

    $respuesta = $this->actingAs($admin)
        ->postJson('/api/tiendas', $repetida)
        ->assertStatus(422);

    $motivo = app(TranslationCatalog::class)
        ->translateCode(DomainErrorCode::STORES_CODIGO_REPETIDO, [
            'code' => strtoupper($alta['code_name']),
        ]);

    expect((string) $respuesta->json('errorMsg'))->toBe($motivo)
        ->and(DB::table('stores')->where('code_name', strtoupper($alta['code_name']))->count())->toBe(1);
});
