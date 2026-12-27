<?php

use App\Domain\Enrollment\EnrollmentRequests;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-74 — EL PLANIFICADOR QUE CIERRA LAS SOLICITUDES DE ALTA VENCIDAS.
 *
 * REGLA que fija este fichero: *una solicitud vencida se CIERRA sola, y la
 * cierra el TIEMPO*. El dominio dice que una solicitud espera treinta dias
 * (`DIAS_PARA_APROBAR`) y que pasado ese plazo ya no espera a nadie: pero
 * sin un trabajo programado que la cierre, la solicitud se queda en la cola
 * de la base de datos PARA SIEMPRE, y la cola del administrador la esconde
 * sin cerrarla.
 *
 * Y UNA PETICION QUE SE PIERDE ES UNA PETICION QUE NADIE PUEDE DEFENDER
 * DESPUES: el cierre por caducidad es un HECHO, y un hecho va escrito.
 *
 * Y LAS SIETE REGLAS DEL PLANIFICADOR, una por test:
 *
 *  - CIERRA LAS VENCIDAS: las pendientes cuyo plazo se vencio, y las cierra
 *    SIN AUTOR (la cerro el tiempo, no una persona);
 *  - NO TOCA LAS QUE AUN ESPERAN: una solicitud que no ha caducado, espera;
 *  - NO TOCA LO DECIDIDO: una solicitud aprobada o rechazada no se cierra ni
 *    se reescribe;
 *  - ES IDEMPOTENTE: el plan corre cada cinco minutos y dos ejecuciones
 *    pueden solaparse, asi que cerrar una solicitud ya cerrada no puede ser
 *    un fallo;
 *  - NO FALLA CUANDO NO HAY NADA QUE CERRAR: la mayor parte de las veces no
 *    hay nada que cerrar;
 *  - DEJA CONSTANCIA: el cierre va escrito, con su accion y SIN actor;
 *  - AVISA POR EL LOG: un operador tiene que ver que la cola se vacia.
 */

/**
 * El DOMINIO de las solicitudes de alta.
 */
function dominioDelPlanificador(): EnrollmentRequests
{
    return new EnrollmentRequests(DB::connection());
}

/**
 * Una solicitud de alta PENDIENTE, con el plazo que se le pida.
 */
function solicitudDelPlanificador(string $correo, string $plazo): int
{
    $id = dominioDelPlanificador()->create('Persona que pide el alta', $correo);

    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => $plazo,
    ]);

    return $id;
}

/**
 * Una solicitud de alta que YA CADUCO.
 */
function solicitudVencidaDelPlanificador(string $correo): int
{
    return solicitudDelPlanificador($correo, (string) now()->subDay());
}

/**
 * Una solicitud de alta que AUN ESPERA.
 */
function solicitudVigenteDelPlanificador(string $correo): int
{
    return solicitudDelPlanificador($correo, (string) now()->addDays(30));
}

/**
 * Una solicitud de alta que un ADMINISTRADOR YA APROBO.
 *
 * Y SU PLAZO VENCIDO DESPUES: una solicitud aprobada el dia cinco, con el
 * plazo de los treinta dias ya pasado, es el caso que el planificador tiene
 * que respetar: el hecho ya esta, y no se reescribe.
 */
function solicitudAprobadaDelPlanificador(string $correo): int
{
    $id = solicitudDelPlanificador($correo, (string) now()->addDays(30));

    $rol = PermissionFixture::rol('rol-'.uniqid());
    $instalada = User::factory()->create();
    $quienDecide = User::factory()->create();

    dominioDelPlanificador()->approve($id, (int) $instalada->id, (int) $rol->id, [1], (int) $quienDecide->id);

    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    return $id;
}

/**
 * Una solicitud de alta que un ADMINISTRADOR YA RECHAZO.
 *
 * Y CON SU MOTIVO: el planificador no borra el motivo de un rechazo para
 * poner el suyo (que no existe).
 */
function solicitudRechazadaDelPlanificador(string $correo): int
{
    $id = solicitudDelPlanificador($correo, (string) now()->addDays(30));

    $quienDecide = User::factory()->create();

    dominioDelPlanificador()->reject($id, 'No es del negocio', (int) $quienDecide->id);

    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    return $id;
}

/**
 * EL PLANIFICADOR CIERRA LAS SOLICITUDES VENCIDAS.
 *
 * Y LA CIERRA SIN AUTOR: su `decided_by` queda en `null` y su motivo en
 * `null`, porque no fue una persona quien la rechazo: la cerro el tiempo. Un
 * motivo inventado es una mentira con fecha.
 */
test('test_el_planificador_cierra_las_solicitudes_de_alta_vencidas', function () {
    $id = solicitudVencidaDelPlanificador('vencida.'.uniqid().'@example.com');

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and($fila->decided_by)->toBeNull('La caducidad no la decidio nadie.')
        ->and($fila->rejection_reason)->toBeNull('La caducidad no tiene motivo: la cerro el tiempo.')
        ->and($fila->decided_at)->not->toBeNull();
});

/**
 * EL PLANIFICADOR NO TOCA LAS SOLICITUDES QUE AUN ESPERAN.
 *
 * Y LA REGLA es la del plazo: una solicitud que no ha caducado todavia
 * espera a un administrador, y el planificador no adelanta el cierre.
 */
test('test_el_planificador_no_toca_las_solicitudes_de_alta_que_aun_esperan', function () {
    $id = solicitudVigenteDelPlanificador('vigente.'.uniqid().'@example.com');

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('pending')
        ->and($fila->decided_at)->toBeNull()
        ->and($fila->decided_by)->toBeNull();
});

/**
 * EL PLANIFICADOR NO TOCA LO DECIDIDO.
 *
 * Y LAS DOS FORMAS: una solicitud APROBADA y una RECHAZADA. Un hecho
 * decidido no se reescribe: una peticion que se pierde es una peticion que
 * nadie puede defender despues.
 */
test('test_el_planificador_no_toca_las_solicitudes_de_alta_ya_decididas', function () {
    $aprobada = solicitudAprobadaDelPlanificador('aprobada.'.uniqid().'@example.com');

    $rechazada = solicitudRechazadaDelPlanificador('rechazada.'.uniqid().'@example.com');

    $antesAprobada = DB::table('enrollment_requests')->where('id', $aprobada)->first();
    $antesRechazada = DB::table('enrollment_requests')->where('id', $rechazada)->first();

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    $despuesAprobada = DB::table('enrollment_requests')->where('id', $aprobada)->first();
    $despuesRechazada = DB::table('enrollment_requests')->where('id', $rechazada)->first();

    // 1. LA APROBADA sigue aprobada, con su persona, su rol y quien la aprobo.
    expect((string) $despuesAprobada->status)->toBe('approved')
        ->and((int) $despuesAprobada->user_id)->toBe((int) $antesAprobada->user_id)
        ->and((int) $despuesAprobada->role_id)->toBe((int) $antesAprobada->role_id)
        ->and((int) $despuesAprobada->decided_by)->toBe((int) $antesAprobada->decided_by)
        ->and((string) $despuesAprobada->decided_at)->toBe((string) $antesAprobada->decided_at);

    // 2. Y LA RECHAZADA sigue rechazada, con SU motivo: el planificador no
    //    borra el motivo de un rechazo para poner el suyo (que no existe).
    expect((string) $despuesRechazada->status)->toBe('rejected')
        ->and((string) $despuesRechazada->rejection_reason)->toBe('No es del negocio')
        ->and((int) $despuesRechazada->decided_by)->toBe((int) $antesRechazada->decided_by)
        ->and((string) $despuesRechazada->decided_at)->toBe((string) $antesRechazada->decided_at);
});

/**
 * EL PLANIFICADOR NO FALLA CUANDO NO HAY NADA QUE CERRAR.
 *
 * Y ESTO ES CADA CINCO MINUTOS: la mayor parte de las veces no hay nada que
 * cerrar, y un planificador que falla cuando no tiene trabajo es un
 * planificador que nadie mira.
 */
test('test_el_planificador_no_falla_cuando_no_hay_nada_que_cerrar', function () {
    $codigo = Artisan::call('ops:expire-enrollment-requests');

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('No hay solicitudes de alta vencidas.');
});

/**
 * EL CIERRE POR CADUCIDAD DEJA CONSTANCIA.
 *
 * Y CON EL ACTOR EN `null`: no lo decidio nadie, la cerro el tiempo. Y CON
 * SU ACCION: `enrollment.expired`, la de un hecho que es una peticion que
 * se pierde.
 */
test('test_el_cierre_por_caducidad_deja_constancia_y_sin_actor', function () {
    $id = solicitudVencidaDelPlanificador('constancia.'.uniqid().'@example.com');

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    $auditoria = DB::table('audit_logs')
        ->where('action', 'enrollment.expired')
        ->where('entity_type', 'enrollment_request')
        ->where('entity_id', $id)
        ->first();

    expect($auditoria)->not->toBeNull('El cierre por caducidad no quedo escrito.')
        ->and($auditoria->user_id)->toBeNull('La caducidad la decidio alguien: no la decidio nadie.')
        ->and($auditoria->store_id)->toBeNull();
});

/**
 * EL PLANIFICADOR ES IDEMPOTENTE.
 *
 * Y EL PLAN CORRE CADA CINCO MINUTOS: la segunda pasada no tiene nada que
 * cerrar (la solicitud ya esta cerrada), no falla, y NO vuelve a escribir la
 * misma auditoria (un cierre es un hecho, y un hecho no se repite).
 */
test('test_el_planificador_es_idempotente', function () {
    $id = solicitudVencidaDelPlanificador('idem.'.uniqid().'@example.com');

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    $despuesDeLaPrimera = DB::table('enrollment_requests')->where('id', $id)->first();

    // LA SEGUNDA PASADA: el plan corre cada cinco minutos.
    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    $despuesDeLaSegunda = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $despuesDeLaSegunda->status)->toBe('rejected')
        ->and((string) $despuesDeLaSegunda->decided_at)->toBe((string) $despuesDeLaPrimera->decided_at)
        ->and(DB::table('audit_logs')->where('action', 'enrollment.expired')->where('entity_id', $id)->count())->toBe(1);
});

/**
 * EL PLANIFICADOR AVISA POR EL LOG QUE CERRO ALGO.
 *
 * Y POR QUE: un operador tiene que VER que la cola se vacia. Un trabajo que
 * cierra en silencio es un trabajo que nadie puede comprobar.
 */
test('test_el_planificador_avisa_por_el_log_que_cerro_la_solicitud', function () {
    $id = solicitudVencidaDelPlanificador('log.'.uniqid().'@example.com');

    $codigo = Artisan::call('ops:expire-enrollment-requests');

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('Solicitud #'.$id)
        ->and($salida)->toContain('caducada');
});
