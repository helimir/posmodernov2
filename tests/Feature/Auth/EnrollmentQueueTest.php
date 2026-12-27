<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Enrollment\EnrollmentRequests;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-72-c — LA COLA DE LAS SOLICITUDES DE ALTA.
 *
 * REGLA que fija: *aprobar una solicitud ES dar de alta a una persona*, con su
 * rol, con su ambito y con sus credenciales; y la solicitud se DECIDE UNA VEZ.
 *
 * Y LAS CINCO COSAS QUE EL ADMINISTRADOR HACE EN LA COLA:
 *
 *  - VE las pendientes (y solo las pendientes: una solicitud vencida ya no
 *    espera a nadie);
 *  - APRUEBA una: instala a la persona y decide la solicitud, en la MISMA
 *    transaccion (o no hay ni persona ni decision);
 *  - RECHAZA una: con su motivo;
 *  - NO puede decidir una solicitud ya decidida;
 *  - y todo lo que decide QUEDA AUDITADO, con quien decide.
 *
 * Y EL PERMISO es `user.create`: aprobar una solicitud es dar de alta a una
 * persona, y dar de alta a una persona es INSTALARLA (no `user.update`, que es
 * supervisar).
 */

/**
 * La CLAVE con la que se instalan las personas de la cola.
 */
const CLAVE_DE_LA_COLA = 'una-clave-larga';

/**
 * El DOMINIO de las solicitudes de alta.
 */
function dominioDeLaCola(): EnrollmentRequests
{
    return new EnrollmentRequests(DB::connection());
}

/**
 * Una SOLICITUD de alta PENDIENTE.
 */
function solicitudDeLaCola(string $correo, string $nombre = 'Persona que pide el alta'): int
{
    return dominioDeLaCola()->create($nombre, $correo);
}

/**
 * El ESCENARIO de la cola: el rol con su ambito y quien administra.
 *
 * @param  list<string>  $permisos
 * @return array{0: Role, 1: User}
 */
function escenarioDeLaCola(int $storeId, array $permisos = [Permission::SalesCreate->value]): array
{
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('cajero-'.uniqid(), $permisos);

    PermissionFixture::ambito($rol, [$storeId]);

    $admin = PermissionFixture::usuario(PermissionFixture::superusuario(), $storeId);

    return [$rol, $admin];
}

/**
 * El ALTA que el administrador hace al aprobar: su usuario, su clave, su rol
 * y su ambito.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function altaDeLaCola(int $rolId, array $tiendas, array $extra = []): array
{
    return array_merge([
        'username' => 'persona.'.uniqid(),
        'password' => CLAVE_DE_LA_COLA,
        'password_confirmation' => CLAVE_DE_LA_COLA,
        'role_id' => $rolId,
        'stores' => $tiendas,
    ], $extra);
}

/**
 * La COLA se ve en la pantalla de las personas: la mesa de trabajo de quien
 * puede instalar.
 */
test('test_la_pantalla_de_las_personas_muestra_la_cola_de_las_solicitudes_pendientes', function () {
    $escenario = PosFixture::escenario();

    [, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $id = solicitudDeLaCola('cola.'.uniqid().'@example.com', 'Persona de la cola');

    $this->actingAs($admin)
        ->get('/usuarios')
        ->assertOk()
        ->assertInertia(fn ($page): mixed => $page
            ->component('users/index')
            ->has('requests')
            ->where('requests', fn (mixed $cola): bool => collect($cola)->pluck('id')->all() === [$id])
            ->etc());
});

/**
 * La COLA tambien se pide como RECURSO: la puerta que la devuelve.
 */
test('test_la_cola_de_las_solicitudes_se_pide_como_recurso_json', function () {
    $escenario = PosFixture::escenario();

    [, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $correo = 'recurso.'.uniqid().'@example.com';
    $id = solicitudDeLaCola($correo, 'Persona del recurso');

    $this->actingAs($admin)
        ->getJson('/api/solicitudes-de-alta')
        ->assertOk()
        ->assertJsonPath('requests.0.id', $id)
        ->assertJsonPath('requests.0.email', $correo)
        ->assertJsonPath('requests.0.status', 'pending');
});

/**
 * APROBAR una solicitud INSTALA a la persona y DECIDE la solicitud.
 *
 * Y LAS DOS COSAS JUNTAS: la persona sale con el rol, con el ambito y con la
 * clave que el administrador dio, y la solicitud queda aprobada con quien la
 * aprobo.
 */
test('test_aprobar_una_solicitud_instala_a_la_persona_y_decide_la_solicitud', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $correo = 'aprobar.'.uniqid().'@example.com';
    $id = solicitudDeLaCola($correo, 'Persona que pide el alta');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/aprobacion', altaDeLaCola((int) $rol->id, [(int) $escenario['store_id']]))
        ->assertCreated()
        ->assertJsonPath('id', $id)
        ->assertJsonPath('status', 'approved');

    // LA PERSONA: con el rol, con el ambito y con la clave dada.
    $persona = User::query()->where('email', $correo)->first();

    expect($persona)->not->toBeNull('La solicitud aprobada no instalo a nadie.')
        ->and((int) $persona->group_id)->toBe((int) $rol->id)
        ->and(Hash::check(CLAVE_DE_LA_COLA, $persona->password))->toBeTrue();

    $vinculos = DB::table('user_stores')->where('user_id', $persona->id)->get();

    expect($vinculos)->toHaveCount(1)
        ->and((int) $vinculos->first()->store_id)->toBe((int) $escenario['store_id'])
        ->and((string) $vinculos->first()->status)->toBe('active');

    // Y LA SOLICITUD queda decidida, con quien decidio y con que persona.
    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('approved')
        ->and((int) $fila->user_id)->toBe((int) $persona->id)
        ->and((int) $fila->role_id)->toBe((int) $rol->id)
        ->and((int) $fila->decided_by)->toBe((int) $admin->id)
        ->and($fila->decided_at)->not->toBeNull();
});

/**
 * NO SE APRUEBA SIN ROL NI SIN AMBITO: una persona sin rol no puede hacer
 * nada, y una sin ambito no puede cobrar en ninguna parte.
 *
 * Y LA APROBACION ES DE TODO O DE NADA: sin persona y sin decision.
 */
test('test_aprobar_una_solicitud_sin_rol_ni_sin_ambito_no_instala_a_nadie', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $correo = 'sinrol.'.uniqid().'@example.com';
    $id = solicitudDeLaCola($correo, 'Persona sin rol');

    // SIN ROL.
    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/aprobacion', altaDeLaCola(0, [(int) $escenario['store_id']]))
        ->assertStatus(422);

    // SIN AMBITO.
    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/aprobacion', altaDeLaCola((int) $rol->id, []))
        ->assertStatus(422);

    // Y NO HAY PERSONA NI DECISION: la solicitud sigue esperando.
    expect(User::query()->where('email', $correo)->count())->toBe(0)
        ->and((string) DB::table('enrollment_requests')->where('id', $id)->value('status'))->toBe('pending');
});

/**
 * UNA SOLICITUD YA DECIDIDA no se vuelve a decidir: una aprobacion o un
 * rechazo son hechos, y un hecho no se repite.
 */
test('test_una_solicitud_ya_decidida_no_se_vuelve_a_decidir', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $correo = 'decidida.'.uniqid().'@example.com';
    $id = solicitudDeLaCola($correo, 'Persona que ya fue decidida');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/aprobacion', altaDeLaCola((int) $rol->id, [(int) $escenario['store_id']]))
        ->assertCreated();

    // Y EL RECHAZO de una solicitud ya aprobada tampoco se acepta.
    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/rechazo', ['reason' => 'Otro motivo'])
        ->assertStatus(422);

    // Y LA APROBACION de una solicitud ya RECHAZADA tampoco.
    $otra = solicitudDeLaCola('rechazada.'.uniqid().'@example.com');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$otra.'/rechazo', ['reason' => 'No es del negocio'])
        ->assertOk();

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$otra.'/aprobacion', altaDeLaCola((int) $rol->id, [(int) $escenario['store_id']]))
        ->assertStatus(422);

    // Y NO SE INSTALA A NADIE: una segunda decision no instala una segunda
    // persona con el mismo correo.
    expect(User::query()->where('email', $correo)->count())->toBe(1);
});

/**
 * RECHAZAR una solicitud deja su MOTIVO y QUIEN la rechazo.
 *
 * Y EL RECHAZO NO INSTALA A NADIE: un "no" no es una persona.
 */
test('test_rechazar_una_solicitud_deja_su_motivo_y_quien_la_rechazo', function () {
    $escenario = PosFixture::escenario();

    [, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $correo = 'rechazar.'.uniqid().'@example.com';
    $id = solicitudDeLaCola($correo, 'Persona que se rechaza');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/rechazo', ['reason' => 'No es del negocio'])
        ->assertOk()
        ->assertJsonPath('id', $id)
        ->assertJsonPath('status', 'rejected');

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and((string) $fila->rejection_reason)->toBe('No es del negocio')
        ->and((int) $fila->decided_by)->toBe((int) $admin->id)
        ->and($fila->decided_at)->not->toBeNull()
        ->and($fila->user_id)->toBeNull();

    // Y NO HAY PERSONA: un rechazo no instala a nadie.
    expect(User::query()->where('email', $correo)->count())->toBe(0);
});

/**
 * EL RECHAZO EXIGE UN MOTIVO: un "no" sin explicacion no le dice nada a
 * quien pidio el alta.
 */
test('test_rechazar_una_solicitud_sin_motivo_no_la_rechaza', function () {
    $escenario = PosFixture::escenario();

    [, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $id = solicitudDeLaCola('sinmotivo.'.uniqid().'@example.com');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/rechazo', ['reason' => '   '])
        ->assertStatus(422);

    // Y LA SOLICITUD SIGUE ESPERANDO.
    expect((string) DB::table('enrollment_requests')->where('id', $id)->value('status'))->toBe('pending');
});

/**
 * SIN EL PERMISO DE CREAR PERSONAS no se decide ninguna solicitud: la puerta
 * la protege el MISMO slug que protege el alta.
 */
test('test_sin_el_permiso_de_crear_personas_no_se_aprueba_ninguna_solicitud', function () {
    $escenario = PosFixture::escenario();

    [$rol] = escenarioDeLaCola((int) $escenario['store_id']);

    // Un cajero: puede cobrar, no instalar personas.
    $cajero = PermissionFixture::usuario($rol, (int) $escenario['store_id']);

    $correo = 'sinpermiso.'.uniqid().'@example.com';
    $id = solicitudDeLaCola($correo, 'Persona sin permiso');

    $this->actingAs($cajero)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/aprobacion', altaDeLaCola((int) $rol->id, [(int) $escenario['store_id']]))
        ->assertStatus(403);

    $this->actingAs($cajero)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/rechazo', ['reason' => 'No es del negocio'])
        ->assertStatus(403);

    // Y NI PERSONA NI DECISION.
    expect(User::query()->where('email', $correo)->count())->toBe(0)
        ->and((string) DB::table('enrollment_requests')->where('id', $id)->value('status'))->toBe('pending');
});

/**
 * LA DECISION QUEDA AUDITADA, con QUIEN decide.
 *
 * Y LA APROBACION TAMBIEN: la persona que se instalo es un hecho con su
 * propio rastro.
 */
test('test_la_decision_de_una_solicitud_queda_auditada_con_quien_decide', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDeLaCola((int) $escenario['store_id']);

    $aprobada = solicitudDeLaCola('auditada.'.uniqid().'@example.com');
    $rechazada = solicitudDeLaCola('auditada.'.uniqid().'@example.com');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$aprobada.'/aprobacion', altaDeLaCola((int) $rol->id, [(int) $escenario['store_id']]))
        ->assertCreated();

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$rechazada.'/rechazo', ['reason' => 'No es del negocio'])
        ->assertOk();

    // LA APROBACION: con quien decidio, sobre que solicitud y desde donde.
    $auditoria = DB::table('audit_logs')
        ->where('action', 'enrollment.approved')
        ->orderByDesc('id')
        ->first();

    expect($auditoria)->not->toBeNull('La aprobacion no quedo auditada.')
        ->and((int) $auditoria->user_id)->toBe((int) $admin->id)
        ->and((string) $auditoria->entity_type)->toBe('enrollment_request')
        ->and((int) $auditoria->entity_id)->toBe((int) $aprobada)
        ->and((string) $auditoria->ip_address)->not->toBe('');

    $contexto = json_decode((string) $auditoria->context, true);

    expect($contexto)->toBeArray()
        ->and((int) $contexto['role_id'])->toBe((int) $rol->id)
        ->and($contexto['stores'])->toBe([(int) $escenario['store_id']]);

    // Y EL RECHAZO: con su motivo y con quien rechazo.
    $delRechazo = DB::table('audit_logs')
        ->where('action', 'enrollment.rejected')
        ->orderByDesc('id')
        ->first();

    expect($delRechazo)->not->toBeNull('El rechazo no quedo auditado.')
        ->and((int) $delRechazo->user_id)->toBe((int) $admin->id)
        ->and((string) $delRechazo->entity_type)->toBe('enrollment_request')
        ->and((int) $delRechazo->entity_id)->toBe((int) $rechazada);

    $contextoDelRechazo = json_decode((string) $delRechazo->context, true);

    expect($contextoDelRechazo)->toBeArray()
        ->and((string) $contextoDelRechazo['reason'])->toBe('No es del negocio');
});

/**
 * LA PERSONA INSTALADA POR UNA APROBACION puede entrar con las credenciales
 * que el administrador le dio: la puerta de verdad, con su sesion.
 */
test('test_la_persona_instalada_por_una_aprobacion_entra_con_las_credenciales_dadas', function () {
    $escenario = PosFixture::escenario();

    [$rol, $admin] = escenarioDeLaCola((int) $escenario['store_id'], [
        Permission::PosAccess->value,
        Permission::SalesCreate->value,
    ]);

    $correo = 'entra.'.uniqid().'@example.com';
    $usuario = 'persona.'.uniqid();

    $id = solicitudDeLaCola($correo, 'Persona que entra');

    $this->actingAs($admin)
        ->postJson('/api/solicitudes-de-alta/'.$id.'/aprobacion', altaDeLaCola((int) $rol->id, [(int) $escenario['store_id']], [
            'username' => $usuario,
        ]))
        ->assertCreated();

    // Y LA PERSONA ENTRA: con su clave y con su ambito.
    $this->post('/login', [
        'email' => $correo,
        'password' => CLAVE_DE_LA_COLA,
    ])->assertRedirect();

    $this->assertAuthenticated();
});
