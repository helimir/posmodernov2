<?php

use App\Domain\Auth\PersonEnrollment;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Stores\BusinessStores;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-72-c — EL ALTA DE UNA PERSONA, en el DOMINIO.
 *
 * REGLA que fija: *las reglas del alta son del DOMINIO*, no de la puerta que
 * las pide. La puerta del administrador y la que aprueba una solicitud las
 * leen aqui, y una segunda copia de la regla es una regla que se queda atras.
 *
 * Y LAS TRES REGLAS, una por test:
 *
 *  - el ROL tiene que EXISTIR: sin rol, la persona no puede hacer nada;
 *  - las TIENDAS tienen que ser del NEGOCIO: la tienda de demostracion no es
 *    una tienda del negocio;
 *  - y las TIENDAS tienen que estar dentro del AMBITO DEL ROL: el ambito del
 *    rol es la frontera, y nadie se instala donde su rol no llega.
 */

/**
 * La CLAVE con la que se instalan las personas del escenario.
 */
const CLAVE_DE_LA_PERSONA = 'una-clave-larga';

/**
 * El DOMINIO del alta de una persona.
 */
function dominioDeLaPersona(): PersonEnrollment
{
    return new PersonEnrollment(DB::connection());
}

/**
 * El ESCENARIO del alta: el rol con su ambito y la tienda del negocio.
 *
 * @param  list<string>  $permisos
 * @return array{0: Role, 1: int}
 */
function escenarioDeLaPersona(int $storeId, array $permisos = []): array
{
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('cajero-'.uniqid(), $permisos);

    PermissionFixture::ambito($rol, [$storeId]);

    return [$rol, $storeId];
}

/**
 * La persona se instala CON SU ROL, CON SU AMBITO y CON SUS CREDENCIALES.
 *
 * Y LA CLAVE se guarda CON HASH: nunca en claro, como en el legacy.
 */
test('test_una_persona_se_instala_con_su_rol_su_ambito_y_su_clave', function () {
    $escenario = PosFixture::escenario();

    [$rol, $tiendaId] = escenarioDeLaPersona((int) $escenario['store_id']);

    $correo = 'instalada.'.uniqid().'@example.com';

    $personaId = dominioDeLaPersona()->enroll(
        username: 'persona.'.uniqid(),
        name: 'Persona que se instala',
        email: $correo,
        mobile: null,
        password: CLAVE_DE_LA_PERSONA,
        roleId: (int) $rol->id,
        storeIds: [$tiendaId],
    );

    $persona = User::query()->find($personaId);

    expect($persona)->not->toBeNull('La persona no se instalo.')
        ->and((int) $persona->group_id)->toBe((int) $rol->id)
        ->and(Hash::check(CLAVE_DE_LA_PERSONA, $persona->password))->toBeTrue()
        ->and($persona->password)->not->toBe(CLAVE_DE_LA_PERSONA);

    // Y EL AMBITO: el vinculo por tienda, ACTIVO.
    $vinculos = DB::table('user_stores')->where('user_id', $personaId)->get();

    expect($vinculos)->toHaveCount(1)
        ->and((int) $vinculos->first()->store_id)->toBe($tiendaId)
        ->and((string) $vinculos->first()->status)->toBe('active');
});

/**
 * EL ROL TIENE QUE EXISTIR: sin rol, la persona no puede hacer nada.
 */
test('test_el_alta_rechaza_un_rol_que_no_existe', function () {
    $escenario = PosFixture::escenario();

    [$rol, $tiendaId] = escenarioDeLaPersona((int) $escenario['store_id']);

    $correo = 'sinrol.'.uniqid().'@example.com';

    $fallo = null;

    try {
        dominioDeLaPersona()->enroll(
            username: 'persona.'.uniqid(),
            name: 'Persona sin rol',
            email: $correo,
            mobile: null,
            password: CLAVE_DE_LA_PERSONA,
            roleId: 999999,
            storeIds: [$tiendaId],
        );
    } catch (DomainException $fallo) {
        // El fallo del DOMINIO: su codigo, no su frase.
    }

    expect($fallo)->not->toBeNull('El alta acepto un rol que no existe.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::PERSONAS_ROL_NO_EXISTE);

    // Y NO SE INSTALA A NADIE: el alta es de todo o de nada.
    expect(User::query()->where('email', $correo)->count())->toBe(0);
});

/**
 * LAS TIENDAS TIENEN QUE SER DEL NEGOCIO: la tienda de demostracion no es una
 * tienda del negocio, y una persona no se instala en una tienda de mentira.
 */
test('test_el_alta_rechaza_una_tienda_que_no_es_del_negocio', function () {
    $escenario = PosFixture::escenario();

    [$rol, $tiendaId] = escenarioDeLaPersona((int) $escenario['store_id']);

    // LA TIENDA DE DEMOSTRACION deja de ser la de la instalacion: en cuanto
    // hay una tienda DEL NEGOCIO, la de demostracion es el resto que vino de
    // la semilla (la regla es la de `BusinessStores`).
    DB::table('stores')->where('id', $tiendaId)->update(['code_name' => 'NEGOCIO-'.uniqid()]);

    $demostracion = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de demostracion',
        'code_name' => BusinessStores::DEMO_CODE_NAME,
        'sort_order' => 9,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $fallo = null;

    $correo = 'sintienda.'.uniqid().'@example.com';

    try {
        dominioDeLaPersona()->enroll(
            username: 'persona.'.uniqid(),
            name: 'Persona sin tienda',
            email: $correo,
            mobile: null,
            password: CLAVE_DE_LA_PERSONA,
            roleId: (int) $rol->id,
            storeIds: [$demostracion],
        );
    } catch (DomainException $fallo) {
        // El fallo del DOMINIO: su codigo, no su frase.
    }

    expect($fallo)->not->toBeNull('El alta acepto una tienda que no es del negocio.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::PERSONAS_TIENDA_NO_DISPONIBLE);

    // Y NO SE INSTALA A NADIE: el alta es de todo o de nada.
    expect(User::query()->where('email', $correo)->count())->toBe(0);
});

/**
 * EL AMBITO DEL ROL es la FRONTIERA: nadie se instala donde su rol no llega.
 */
test('test_el_alta_rechaza_una_tienda_fuera_del_ambito_del_rol', function () {
    $escenario = PosFixture::escenario();

    [$rol, $tiendaId] = escenarioDeLaPersona((int) $escenario['store_id']);

    // LAS DOS TIENDAS son del NEGOCIO, para que el rechazo sea el del AMBITO
    // y no el de la tienda que no cuenta.
    DB::table('stores')->where('id', $tiendaId)->update(['code_name' => 'NEGOCIO-'.uniqid()]);

    $otra = (int) DB::table('stores')->insertGetId([
        'name' => 'Sucursal Norte',
        'code_name' => 'NEGOCIO-'.uniqid(),
        'sort_order' => 8,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $fallo = null;

    $correo = 'fuera.'.uniqid().'@example.com';

    try {
        dominioDeLaPersona()->enroll(
            username: 'persona.'.uniqid(),
            name: 'Persona fuera del ambito',
            email: $correo,
            mobile: null,
            password: CLAVE_DE_LA_PERSONA,
            roleId: (int) $rol->id,
            storeIds: [$otra],
        );
    } catch (DomainException $fallo) {
        // El fallo del DOMINIO: su codigo, no su frase.
    }

    expect($fallo)->not->toBeNull('El alta acepto una tienda fuera del ambito del rol.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::PERSONAS_TIENDA_FUERA_DEL_AMBITO);

    // Y NO SE INSTALA A NADIE: el alta es de todo o de nada.
    expect(User::query()->where('email', $correo)->count())->toBe(0);
});
