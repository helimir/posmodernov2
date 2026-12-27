<?php

use App\Domain\Enrollment\EnrollmentRequests;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-72-a — EL DOMINIO DE LA SOLICITUD DE ALTA.
 *
 * REGLA que fija: *el registro publico NO crea personas: crea una SOLICITUD
 * que espera a un administrador*. Antes de esta unidad el registro publico
 * creaba una persona INCOMPLETA (sin rol, sin ambito y sin auditoria) y la
 * dejaba entrar en la aplicacion en el acto.
 *
 * Y LAS CINCO REGLAS DEL DOMINIO, una por test:
 *
 *  - la solicitud guarda SOLO su nombre y su correo (y ninguna contrasena);
 *  - la solicitud NO crea ninguna persona;
 *  - un correo NO se solicita dos veces (ni entre solicitudes pendientes ni
 *    contra una persona que ya existe);
 *  - una solicitud NO se aprueba dos veces, y NO se aprueba sin rol ni sin
 *    ambito;
 *  - una solicitud CADUCADA no se aprueba.
 *
 * Y LA APROBACION es un HECHO con su rastro: la solicitud queda con quien la
 * aprobo, con que rol y con que ambito.
 */

/**
 * El DOMINIO de las solicitudes de alta.
 */
function dominioDeSolicitudes(): EnrollmentRequests
{
    return new EnrollmentRequests(DB::connection());
}

/**
 * Una SOLICITUD de alta: su nombre y su correo, y nada mas.
 */
function solicitudDeAlta(string $correo, string $nombre = 'Persona que pide el alta'): int
{
    return dominioDeSolicitudes()->create($nombre, $correo);
}

/**
 * El FALLO del dominio, o `null` si no hubo ninguno.
 */
function falloDelDominio(callable $accion): ?DomainException
{
    try {
        $accion();
    } catch (DomainException $fallo) {
        return $fallo;
    }

    return null;
}

/**
 * La solicitud de alta guarda SOLO su nombre y su correo.
 *
 * Y ADEMAS esta PENDIENTE: una solicitud que espera no tiene ni persona, ni
 * rol, ni ambito, ni fecha de decision. Los tres los pone el administrador.
 */
test('test_una_solicitud_de_alta_guarda_solo_el_nombre_y_el_correo', function () {
    $correo = 'solicitud.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect($fila)->not->toBeNull('La solicitud no se registro.')
        ->and((string) $fila->name)->toBe('Persona que pide el alta')
        ->and((string) $fila->email)->toBe($correo)
        ->and((string) $fila->status)->toBe('pending')
        ->and($fila->decided_by)->toBeNull()
        ->and($fila->decided_at)->toBeNull()
        ->and($fila->user_id)->toBeNull()
        ->and($fila->role_id)->toBeNull()
        ->and($fila->rejection_reason)->toBeNull();
});

/**
 * La solicitud de alta NO guarda ninguna contrasena.
 *
 * Y LA REGLA es la del mantenedor: *una contrasena nunca se guarda en una
 * tabla publica*. La la pone el administrador al aprobar, y la que se guarda
 * es la de la persona (con hash), no la de la solicitud.
 */
test('test_la_solicitud_de_alta_no_guarda_ninguna_contrasena', function () {
    expect(Schema::hasTable('enrollment_requests'))->toBeTrue(
        'La tabla de las solicitudes no existe: la prueba passaria sin comprobar nada.'
    );

    expect(Schema::hasColumn('enrollment_requests', 'password'))->toBeFalse(
        'La solicitud guarda una contrasena: una credencial en una tabla que escribe una puerta publica.'
    );

    expect(Schema::getColumnListing('enrollment_requests'))->not->toContain('password');
});

/**
 * El registro publico NO crea ninguna persona.
 *
 * Y ESTO es lo que cambia: antes de esta unidad, el registro publico creaba
 * una persona sin rol, sin ambito y sin auditoria, y la dejaba entrar.
 */
test('test_el_registro_publico_no_crea_ninguna_persona', function () {
    solicitudDeAlta('nadie.'.uniqid().'@example.com');

    expect(User::query()->count())->toBe(0);
});

/**
 * Un correo NO se solicita dos veces.
 *
 * Y LA REGLA es la de la persona: el correo es su identidad, y dos
 * solicitudes del mismo correo son dos peticiones de la MISMA persona, y la
 * segunda pisa a la primera.
 */
test('test_un_correo_no_se_solicita_dos_veces', function () {
    $correo = 'repetido.'.uniqid().'@example.com';

    solicitudDeAlta($correo);

    $fallo = falloDelDominio(fn () => dominioDeSolicitudes()->create('Otra persona', $correo));

    expect($fallo)->not->toBeNull('La segunda solicitud del mismo correo se acepto.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::ENROLLMENT_EMAIL_TAKEN);

    expect(DB::table('enrollment_requests')->where('email', $correo)->count())->toBe(1);
});

/**
 * El correo de una persona que YA EXISTE no se puede solicitar.
 *
 * Y LA REGLA es la misma: el correo es la identidad de la persona, y no hay
 * dos personas con el mismo correo. Una solicitud de un correo que ya tiene
 * persona es una solicitud de una persona que ya esta dentro.
 */
test('test_el_correo_de_una_persona_que_ya_existe_no_se_solicita', function () {
    $correo = 'existe.'.uniqid().'@example.com';

    User::factory()->create(['email' => $correo]);

    $fallo = falloDelDominio(fn () => solicitudDeAlta($correo));

    expect($fallo)->not->toBeNull('La solicitud del correo de una persona existente se acepto.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::ENROLLMENT_EMAIL_TAKEN);

    expect(DB::table('enrollment_requests')->where('email', $correo)->count())->toBe(0);
});

/**
 * UNA SOLICITUD DECIDIDA LIBERA EL CORREO.
 *
 * Y LA REGLA es la que dice el propio dominio: *el correo es la identidad de
 * la persona, y no se pide dos veces entre solicitudes PENDIENTES ni contra
 * una persona que ya existe*. Una solicitud ya DECIDIDA (rechazada o
 * caducada) es un hecho cerrado: la persona pidio el alta, se le respondio, y
 * puede volver a pedirlo cuando quiera.
 *
 * Y POR QUE ESTO IMPORTA: sin esto, el correo de una persona que pidio el
 * alta una vez queda BLOQUEADO PARA SIEMPRE, y esa persona no puede volver a
 * pedir el alta nunca mas. Y el aviso de la caducidad (que le dice que su
 * solicitud caduco) no podria prometerle que puede volver a pedirlo, porque
 * no podria.
 */
test('test_una_solicitud_decidida_libera_el_correo', function () {
    $correo = 'liberado.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    // LA PERSONA QUE LA RECHAZO.
    $persona = User::factory()->create();

    dominioDeSolicitudes()->reject($id, 'No es del negocio', (int) $persona->id);

    // Y EL CORREO VUELVE A ESTAR LIBRE: la solicitud esta decidida, no
    // pendiente.
    $otra = solicitudDeAlta($correo);

    expect($otra)->not->toBe($id)
        ->and(DB::table('enrollment_requests')->where('email', $correo)->count())->toBe(2);

    $filas = DB::table('enrollment_requests')->where('email', $correo)->orderBy('id')->get();

    expect((string) $filas[0]->status)->toBe('rejected')
        ->and((string) $filas[1]->status)->toBe('pending');
});

/**
 * UNA SOLICITUD CADUCADA TAMBIEN LIBERA EL CORREO.
 *
 * Y LA CADUCIDAD NO ES UN RECHAZO: la cerro el tiempo, no una persona. Y una
 * solicitud caducada es una solicitud DECIDIDA (cerrada), asi que el correo
 * vuelve a estar libre igual que con un rechazo.
 */
test('test_una_solicitud_caducada_libera_el_correo', function () {
    $correo = 'caducado.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    // EL RELOJ se adelanta: la solicitud caduca, y el planificador la cierra.
    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    dominioDeSolicitudes()->expire($id);

    // Y EL CORREO VUELVE A ESTAR LIBRE: puede volver a pedir el alta.
    $otra = solicitudDeAlta($correo);

    expect($otra)->not->toBe($id)
        ->and(DB::table('enrollment_requests')->where('email', $correo)->count())->toBe(2);
});

/**
 * UNA SOLICITUD NO SE APROBA DOS VECES.
 *
 * Y LA REGLA es la de todo hecho cerrado: una aprobacion es un HECHO, y un
 * hecho repetido no es una segunda opinion. Ademas, aprobar dos veces seria
 * instalar DOS personas con el mismo correo.
 */
test('test_una_solicitud_no_se_aprueba_dos_veces', function () {
    $correo = 'aprobada.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    $rol = PermissionFixture::rol('rol-'.uniqid());
    $persona = User::factory()->create();
    $tienda = (int) DB::table('stores')->orderBy('id')->value('id');

    dominioDeSolicitudes()->approve($id, (int) $persona->id, (int) $rol->id, [$tienda], (int) $persona->id);

    $fallo = falloDelDominio(
        fn () => dominioDeSolicitudes()->approve($id, (int) $persona->id, (int) $rol->id, [$tienda], (int) $persona->id)
    );

    expect($fallo)->not->toBeNull('La solicitud se aprobo dos veces.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED);

    expect((string) DB::table('enrollment_requests')->where('id', $id)->value('status'))->toBe('approved');
});

/**
 * Una solicitud NO se aprueba sin rol ni sin ambito.
 *
 * Y LA REGLA es la de la persona: *una persona sin rol no puede hacer nada*
 * (los permisos vienen del rol) y una persona sin ambito no puede cobrar en
 * ninguna parte. Instalar a alguien sin rol ni ambito es instalar a alguien
 * que no puede operar.
 */
test('test_una_solicitud_no_se_aprueba_sin_rol_ni_sin_ambito', function () {
    $correo = 'sinrol.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    $persona = User::factory()->create();
    $tienda = (int) DB::table('stores')->orderBy('id')->value('id');

    // SIN ROL.
    $sinRol = falloDelDominio(
        fn () => dominioDeSolicitudes()->approve($id, (int) $persona->id, null, [$tienda], (int) $persona->id)
    );

    expect($sinRol)->not->toBeNull('La solicitud se aprobo sin rol.')
        ->and($sinRol->errorCode())->toBe(DomainErrorCode::ENROLLMENT_WITHOUT_ROLE);

    // SIN AMBITO.
    $rol = PermissionFixture::rol('rol-'.uniqid());

    $sinAmbito = falloDelDominio(
        fn () => dominioDeSolicitudes()->approve($id, (int) $persona->id, (int) $rol->id, [], (int) $persona->id)
    );

    expect($sinAmbito)->not->toBeNull('La solicitud se aprobo sin ambito.')
        ->and($sinAmbito->errorCode())->toBe(DomainErrorCode::ENROLLMENT_WITHOUT_SCOPE);

    // Y LA SOLICITUD SIGUE PENDIENTE: un rechazo del dominio no la consumio.
    expect((string) DB::table('enrollment_requests')->where('id', $id)->value('status'))->toBe('pending');
});

/**
 * La solicitud APROBADA queda con quien la aprobo, con que rol y con que
 * ambito.
 *
 * Y ADEMAS con la persona que instalo: la solicitud es el hecho, y el hecho
 * dice a quien se instalo.
 */
test('test_una_solicitud_aprobada_queda_con_quien_la_aprobo_y_con_que_rol_y_ambito', function () {
    $correo = 'conrastro.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    $rol = PermissionFixture::rol('rol-'.uniqid());
    $persona = User::factory()->create();
    $instalada = User::factory()->create();
    $tienda = (int) DB::table('stores')->orderBy('id')->value('id');

    dominioDeSolicitudes()->approve($id, (int) $instalada->id, (int) $rol->id, [$tienda], (int) $persona->id);

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('approved')
        ->and((int) $fila->decided_by)->toBe((int) $persona->id)
        ->and($fila->decided_at)->not->toBeNull()
        ->and((int) $fila->user_id)->toBe((int) $instalada->id)
        ->and((int) $fila->role_id)->toBe((int) $rol->id)
        ->and($fila->stores)->not->toBeNull()
        ->and(json_decode((string) $fila->stores, true))->toBe([$tienda]);
});

/**
 * La solicitud se puede RECHAZAR, con su motivo, y no se rechaza dos veces.
 *
 * Y EL RECHAZO ES UN HECHO con su explicacion: un "no" sin motivo no le
 * dice nada a quien pidio el alta.
 */
test('test_una_solicitud_se_rechaza_con_su_motivo_y_no_se_rechaza_dos_veces', function () {
    $correo = 'rechazada.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    $persona = User::factory()->create();

    dominioDeSolicitudes()->reject($id, 'No es del negocio', (int) $persona->id);

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and((string) $fila->rejection_reason)->toBe('No es del negocio')
        ->and((int) $fila->decided_by)->toBe((int) $persona->id);

    // Y NO SE RECHAZA DOS VECES.
    $fallo = falloDelDominio(
        fn () => dominioDeSolicitudes()->reject($id, 'Otro motivo', (int) $persona->id)
    );

    expect($fallo)->not->toBeNull('La solicitud se rechazo dos veces.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED);
});

/**
 * Una solicitud CADUCADA no se aprueba.
 *
 * Y LA CADUCIDAD es del DOMINIO: una solicitud que nadie ha atendido en un
 * plazo no espera nada. El plazo lo declara el dominio, y no el borde.
 */
test('test_una_solicitud_caducada_no_se_aprueba', function () {
    $correo = 'caducada.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    // EL RELOJ se adelanta: la solicitud caduca.
    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    $rol = PermissionFixture::rol('rol-'.uniqid());
    $persona = User::factory()->create();
    $tienda = (int) DB::table('stores')->orderBy('id')->value('id');

    $fallo = falloDelDominio(
        fn () => dominioDeSolicitudes()->approve($id, (int) $persona->id, (int) $rol->id, [$tienda], (int) $persona->id)
    );

    expect($fallo)->not->toBeNull('La solicitud caducada se aprobo.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::ENROLLMENT_EXPIRED);

    expect((string) DB::table('enrollment_requests')->where('id', $id)->value('status'))->toBe('pending');
});

/**
 * Una solicitud CADUCADA se CIERRA, y la cierra el TIEMPO.
 *
 * Y LA CIERRA SIN AUTOR: su `decided_by` queda en `null` y su motivo en
 * `null`, porque no fue una persona quien la rechazo: la cerro el tiempo. Un
 * motivo inventado es una mentira con fecha.
 *
 * Y ESTA ES LA PIEZA QUE EL PLANIFICADOR USA: el trabajo programado cierra
 * las vencidas, y para eso el dominio tiene que saber cerrarlas.
 */
test('test_una_solicitud_caducada_se_cierra_sin_autor', function () {
    $correo = 'vencida.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    // EL RELOJ se adelanta: la solicitud caduca.
    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    dominioDeSolicitudes()->expire($id);

    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and($fila->decided_by)->toBeNull('La caducidad no la decidio nadie.')
        ->and($fila->rejection_reason)->toBeNull('La caducidad no tiene motivo: la cerro el tiempo.')
        ->and($fila->decided_at)->not->toBeNull();
});

/**
 * Una solicitud vencida NO se cierra DOS VECES.
 *
 * Y LA REGLA es la de todo hecho cerrado: cerrar una solicitud ya cerrada es
 * un hecho repetido, y el planificador puede solaparse con otra ejecucion
 * (el plan corre cada cinco minutos). Un cierre repetido no puede ser un
 * fallo: la solicitud ya esta cerrada.
 */
test('test_una_solicitud_caducada_no_se_cierra_dos_veces', function () {
    $correo = 'vencida2.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    dominioDeSolicitudes()->expire($id);

    $fallo = falloDelDominio(fn () => dominioDeSolicitudes()->expire($id));

    expect($fallo)->not->toBeNull('La solicitud vencida se cerro dos veces.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED);
});

/**
 * La COLA de solicitudes solo muestra las PENDIENTES.
 *
 * Y LAS CADUCADAS NO ESPERAN: una solicitud vencida no esta en la mesa de
 * trabajo de quien puede aprobar, porque ya no se puede aprobar.
 */
test('test_la_cola_de_solicitudes_solo_muestra_las_pendientes', function () {
    $correo = 'cola.'.uniqid().'@example.com';

    $id = solicitudDeAlta($correo);

    $rol = PermissionFixture::rol('rol-'.uniqid());
    $persona = User::factory()->create();
    $instalada = User::factory()->create();
    $tienda = (int) DB::table('stores')->orderBy('id')->value('id');

    // UNA CADUCADA, que no puede aparecer en la cola.
    $caducada = solicitudDeAlta('caducada-'.uniqid().'@example.com');

    DB::table('enrollment_requests')->where('id', $caducada)->update([
        'expires_at' => now()->subDay(),
    ]);

    // UNA APROBADA, que tampoco espera.
    $aprobada = solicitudDeAlta('aprobada-'.uniqid().'@example.com');

    dominioDeSolicitudes()->approve($aprobada, (int) $instalada->id, (int) $rol->id, [$tienda], (int) $persona->id);

    $cola = dominioDeSolicitudes()->pending();

    $ids = array_map(static fn (array $fila): int => (int) $fila['id'], $cola);

    expect($ids)->toContain($id)
        ->and($ids)->not->toContain($caducada)
        ->and($ids)->not->toContain($aprobada);

    // Y LA COLA DICE LO QUE LA MESA NECESITA: el nombre, el correo y cuando
    // se pidio.
    $fila = null;

    foreach ($cola as $una) {
        if ((int) $una['id'] === $id) {
            $fila = $una;
        }
    }

    expect($fila)->not->toBeNull()
        ->and((string) $fila['name'])->toBe('Persona que pide el alta')
        ->and((string) $fila['email'])->toBe($correo)
        ->and((string) $fila['status'])->toBe('pending');
});
