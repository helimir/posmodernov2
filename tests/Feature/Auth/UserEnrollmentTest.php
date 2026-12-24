<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Stores\BusinessStores;
use App\Models\Role;
use App\Models\User;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-71-a — EL ALTA DE UNA PERSONA.
 *
 * REGLA que fija: *una persona se da de alta DESDE LA APLICACION, con su rol,
 * con su ambito de tiendas y con sus credenciales*. Antes de esta unidad el
 * unico camino era el SQL.
 *
 * Y LAS TRES PIEZAS, QUE SON LAS QUE YA HAY: el ROL (`users.group_id`), el
 * AMBITO (el vinculo por tienda `user_stores`, dentro de la frontera del rol
 * `role_store_scopes`) y las CREDENCIALES (usuario, correo y clave, con hash).
 * Y `user.create` protege el alta. Y LA TIENDA DE DEMOSTRACION NO ES UNA
 * TIENDA DEL NEGOCIO: la regla es la de `BusinessStores` (F3-61 y F3-62).
 */

/** La CLAVE con la que se da de alta a las personas del escenario. */
const CLAVE = 'una-clave-larga';

/**
 * El ALTA de una persona: los datos minimos de la que va a operar.
 *
 * @param  list<int>  $tiendas
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function datosDeAlta(int $roleId, array $tiendas, array $extra = []): array
{
    return array_merge([
        'username' => 'persona.'.uniqid(),
        'name' => 'Persona del alta',
        'email' => 'persona.'.uniqid().'@example.com',
        'password' => CLAVE,
        'password_confirmation' => CLAVE,
        'role_id' => $roleId,
        'stores' => $tiendas,
    ], $extra);
}

/**
 * El ESCENARIO del alta: el rol con su ambito de tiendas y quien administra.
 *
 * @param  list<string>  $permisos
 * @return array{0: Role, 1: User}
 */
function escenarioDelAlta(int $storeId, array $permisos = [Permission::SalesCreate->value]): array
{
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('cajero-'.uniqid(), $permisos);

    PermissionFixture::ambito($rol, [$storeId]);

    $admin = PermissionFixture::usuario(PermissionFixture::superusuario(), $storeId);

    return [$rol, $admin];
}

/**
 * La TIENDA de la semilla pasa a ser DEL NEGOCIO: con otro codigo deja de ser
 * la tienda de demostracion.
 */
function tiendaDelNegocio(int $storeId): void
{
    DB::table('stores')->where('id', $storeId)->update(['code_name' => 'NEGOCIO-'.uniqid()]);
}

/**
 * La persona se da de alta con su rol, con su ambito y con su clave.
 */
test('test_una_persona_se_da_de_alta_con_su_rol_y_su_ambito_de_tiendas', function () {
    $escenario = PosFixture::escenario();

    [$cajero, $admin] = escenarioDelAlta($escenario['store_id']);

    $alta = datosDeAlta($cajero->id, [$escenario['store_id']], ['mobile' => '04121234567']);

    $this->actingAs($admin)
        ->postJson('/api/usuarios', $alta)
        ->assertCreated()
        ->assertJsonPath('role.slug', $cajero->slug);

    $persona = User::query()->where('email', $alta['email'])->first();

    expect($persona)->not->toBeNull('La persona no se dio de alta.');

    // EL ROL: el que se pidio. Y LA CLAVE: con hash, nunca en claro.
    expect((int) $persona->group_id)->toBe((int) $cajero->id)
        ->and(Hash::check(CLAVE, $persona->password))->toBeTrue()
        ->and($persona->password)->not->toBe(CLAVE);

    // EL AMBITO DE TIENDAS: el vinculo por tienda, ACTIVO.
    $vinculos = DB::table('user_stores')->where('user_id', $persona->id)->get();

    expect($vinculos)->toHaveCount(1)
        ->and((int) $vinculos->first()->store_id)->toBe((int) $escenario['store_id'])
        ->and((string) $vinculos->first()->status)->toBe('active');
});

/**
 * Sin el permiso de crear personas, no se da de alta nadie.
 */
test('test_sin_el_permiso_de_crear_personas_no_se_da_de_alta_nadie', function () {
    $escenario = PosFixture::escenario();

    [$rol] = escenarioDelAlta($escenario['store_id']);

    $cajero = PermissionFixture::usuario($rol, $escenario['store_id']);

    $alta = datosDeAlta((int) $cajero->group_id, [$escenario['store_id']]);

    $this->actingAs($cajero)
        ->postJson('/api/usuarios', $alta)
        ->assertStatus(403);

    expect(User::query()->where('email', $alta['email'])->count())->toBe(0);
});

/**
 * Un correo que ya existe NO se puede repetir: la persona es unica.
 */
test('test_el_alta_rechaza_un_correo_que_ya_existe', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDelAlta($escenario['store_id']);

    $alta = datosDeAlta($rol->id, [$escenario['store_id']]);

    $this->actingAs($admin)->postJson('/api/usuarios', $alta)->assertCreated();

    // Y EL SEGUNDO ALTA CON EL MISMO CORREO SE RECHAZA, CON SU MOTIVO.
    $this->actingAs($admin)
        ->postJson('/api/usuarios', $alta)
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect(User::query()->where('email', $alta['email'])->count())->toBe(1);
});

/**
 * Una tienda que el ROL no alcanza NO es una tienda donde la persona pueda
 * operar: el alta lo rechaza y lo dice.
 */
test('test_el_alta_rechaza_una_tienda_que_el_rol_no_alcanza', function () {
    $escenario = PosFixture::escenario();

    // Las dos tiendas son DEL NEGOCIO, para que el rechazo sea el del AMBITO y
    // no el de la tienda de demostracion.
    tiendaDelNegocio((int) $escenario['store_id']);

    $otra = (int) DB::table('stores')->insertGetId([
        'name' => 'Sucursal Norte',
        'code_name' => 'NEGOCIO-'.uniqid(),
        'sort_order' => 1,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El rol alcanza SOLO la tienda de la semilla.
    [$rol, $admin] = escenarioDelAlta($escenario['store_id']);

    $alta = datosDeAlta($rol->id, [$otra]);

    $this->actingAs($admin)
        ->postJson('/api/usuarios', $alta)
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // Y NO SE HA CREADO NINGUNA PERSONA: el alta es de todo o de nada.
    expect(User::query()->where('email', $alta['email'])->count())->toBe(0);
});

/**
 * El ALTA de una persona queda AUDITADA: quien la dio de alta, sobre quien y
 * con que rol y en que tiendas.
 */
test('test_el_alta_de_una_persona_queda_auditada', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDelAlta($escenario['store_id']);

    $alta = datosDeAlta($rol->id, [$escenario['store_id']]);

    $this->actingAs($admin)->postJson('/api/usuarios', $alta)->assertCreated();

    $auditoria = DB::table('audit_logs')
        ->where('action', 'user.created')
        ->orderByDesc('id')
        ->first();

    expect($auditoria)->not->toBeNull('El alta no quedo auditada.')
        ->and((int) $auditoria->user_id)->toBe((int) $admin->id)
        ->and((string) $auditoria->entity_type)->toBe('user')
        ->and((string) $auditoria->ip_address)->not->toBe('');

    $contexto = json_decode((string) $auditoria->context, true);

    expect($contexto)->toBeArray()
        ->and((int) $contexto['role_id'])->toBe((int) $rol->id)
        ->and($contexto['stores'])->toBe([(int) $escenario['store_id']]);
});

/**
 * La persona dada de alta PUEDE OPERAR en la tienda donde se la dio de alta:
 * el alta no deja a nadie sin caja.
 */
test('test_la_persona_dada_de_alta_puede_operar_en_su_tienda', function () {
    $escenario = PosFixture::escenario();

    tiendaDelNegocio((int) $escenario['store_id']);

    [$rol, $admin] = escenarioDelAlta($escenario['store_id'], [Permission::PosAccess->value, Permission::SalesCreate->value]);

    $alta = datosDeAlta($rol->id, [$escenario['store_id']]);

    $this->actingAs($admin)->postJson('/api/usuarios', $alta)->assertCreated();

    $persona = User::query()->where('email', $alta['email'])->firstOrFail();

    // Y EL CONTEXTO DE LA CAJA la ofrece: la tienda donde se la dio de alta.
    $contexto = new PosContext(DB::connection(), (int) $persona->id);

    expect($contexto->permittedStoreIds())->toBe([(int) $escenario['store_id']]);
});

/**
 * LA TIENDA DE DEMOSTRACION NO SE OFRECE cuando la instalacion tiene una
 * tienda DEL NEGOCIO: la regla es la de `BusinessStores`, la misma que leen
 * la puerta del arranque y el selector del mostrador.
 */
test('test_la_tienda_de_demostracion_no_se_ofrece_cuando_hay_una_tienda_del_negocio', function () {
    $escenario = PosFixture::escenario();

    tiendaDelNegocio((int) $escenario['store_id']);

    DB::table('stores')->insert([
        'name' => 'Tienda de demostracion',
        'code_name' => BusinessStores::DEMO_CODE_NAME,
        'sort_order' => 0,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    [, $admin] = escenarioDelAlta($escenario['store_id']);

    $this->actingAs($admin)
        ->get('/usuarios')
        ->assertOk()
        ->assertInertia(fn ($page): mixed => $page
            ->component('users/index')
            ->where('stores', fn (mixed $tiendas): bool => collect($tiendas)->pluck('id')->all() === [$escenario['store_id']])
            ->etc());
});
