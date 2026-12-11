<?php

use App\Domain\Accounting\CashRegisterService;
use App\Domain\Auth\Enums\Permission;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * El MOSTRADOR ofrece la caja del dia.
 *
 * Esta es la deuda que la unidad cierra: el mostrador es a proposito la
 * pantalla COMPLETA, sin menu, y desde `/caja` no se llegaba a la caja del
 * dia. Cuando el cobro se rechazaba con "la caja del dia no esta abierta"
 * (el defecto que aparecio al probar el F3-13), el POS pintaba el texto y
 * nada mas: el cajero tenia que salir del mostrador, ir al menu del
 * backoffice y abrir la caja desde alli, con un viaje de ida y vuelta por un
 * terminal que no es suyo.
 *
 * Reglas que fija:
 *
 *  - los PROPS de la pagina de la caja DICEN si la caja del dia esta abierta y
 *    si el usuario PUEDE abrirla: no es un dato de adorno, es lo que permite
 *    que el mostrador avise ANTES de cobrar;
 *  - el AVISO aparece SOLO cuando la caja no esta abierta: con la caja
 *    abierta el aviso estorba;
 *  - el ENLACE aparece SOLO cuando el usuario puede abrirla: un enlace que no
 *    lleva a ningun sitio es una trampa;
 *  - la caja del dia es POR TIENDA: el mostrador opera en la tienda activa, y
 *    el aviso habla de la caja de ESA tienda;
 *  - el COPY es del CATALOGO, en los dos idiomas: el aviso y el texto del
 *    enlace son claves, no literales.
 */

/**
 * Una TIENDA mas, con su zona horaria y su plan de cuentas minimo.
 *
 * La caja del dia es POR TIENDA, y para probarlo hace falta una segunda
 * tienda: una caja abierta en otra tienda no puede cambiar lo que ve el
 * mostrador de la tienda activa.
 *
 * @return int El id de la tienda nueva.
 */
function mostrador_tienda_remanente(): int
{
    $storeId = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda remanente del mostrador',
        'code_name' => 'REMANENTE',
        'country_id' => DB::table('stores')->where('code_name', 'DEMO')->value('country_id'),
        'sort_order' => 99,
        'status' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('store_settings')->insert([
        'store_id' => $storeId,
        'timezone' => 'America/Caracas',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El PLAN minimo: sin cuenta de efectivo la tienda no abre caja.
    PosFixture::planDeCaja($storeId);

    return $storeId;
}

/**
 * El MOSTRADOR dice que la caja del dia NO esta abierta, y que el usuario
 * PUEDE abrirla.
 *
 * Y son DOS datos distintos: el estado de la caja y el permiso del usuario.
 * El permiso lo comprueba el SERVIDOR (los props), no el boton: el boton se
 * puede abrir sin permiso, y el enlace que sale de ahi tiene que ser el que
 * el servidor dice.
 */
test('test_el_mostrador_dice_si_la_caja_del_dia_esta_abierta_y_si_se_puede_abrir', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            // La caja del dia NO esta abierta.
            ->where('register_state', 'not_opened')
            // Y este usuario PUEDE abrirla: el superusuario lo puede todo.
            ->where('can_open_register', true)
            ->etc());
});

/**
 * Con la caja del dia ABIERTA, el mostrador no avisa: el aviso estorba.
 */
test('test_con_la_caja_del_dia_abierta_el_mostrador_no_avisa', function () {
    $escenario = PosFixture::escenario();

    // El escenario de la caja trae la caja del dia ABIERTA.
    $usuario = PosFixture::usuario($escenario['store_id']);

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('register_state', 'open')
            ->etc());
});

/**
 * SIN el permiso de abrir la caja del dia, el mostrador NO ofrece el
 * enlace: el aviso es solo el texto.
 *
 * Y ESTO SE COMPRUEBA EN EL SERVIDOR: el permiso viaja en los props, y el
 * boton del navegador es una cortesia.
 */
test('test_sin_el_permiso_de_abrir_la_caja_del_dia_el_mostrador_no_ofrece_el_enlace', function () {
    PermissionFixture::catalogo();

    $escenario = PosFixture::escenario();

    // Un rol que puede COBRAR pero NO abrir la caja del dia.
    $rol = PermissionFixture::rol('mostrador_sin_apertura', [
        Permission::PosAccess->value,
        Permission::PosBudget->value,
        Permission::SalesCreate->value,
    ]);

    $usuario = PermissionFixture::usuario($rol, $escenario['store_id']);

    expect($usuario->can(Permission::CashDayOpen->value))->toBeFalse();

    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            // La caja del dia NO esta abierta: el aviso sale igual.
            ->where('register_state', 'not_opened')
            // Pero este usuario NO puede abrirla: el aviso es solo texto.
            ->where('can_open_register', false)
            ->etc());
});

/**
 * La caja del dia es POR TIENDA: la de otra tienda no dice nada de la
 * tienda activa.
 */
test('test_la_caja_del_dia_es_por_tienda', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuarioSinCaja($escenario['store_id']);

    // Otra tienda, con su caja del dia ABIERTA.
    $otraTienda = mostrador_tienda_remanente();

    (new CashRegisterService(DB::connection()))->open(
        $otraTienda,
        (new PosContext(DB::connection()))->businessDateOf($otraTienda),
        '0.0000',
        null,
        (int) $usuario->id
    );

    // Y el mostrador de la tienda activa sigue sin caja: la caja del dia es
    // POR TIENDA, y el aviso habla de la de la tienda donde se cobra.
    $this->actingAs($usuario)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('register_state', 'not_opened')
            ->etc());
});

/**
 * El COPY del aviso y del enlace esta en el CATALOGO, en los dos idiomas.
 *
 * El copy no vive en el codigo: el aviso y el texto del enlace son CLAVES,
 * y el E2E las toma del catalogo que entrega la aplicacion, no de un texto
 * escrito en el test.
 */
test('test_el_copy_del_aviso_y_del_enlace_esta_en_el_catalogo_en_los_dos_idiomas', function () {

    $catalogo = app(TranslationCatalog::class);

    foreach (['en', 'es'] as $idioma) {
        $texto = $catalogo->catalog($idioma);

        expect($texto)->toHaveKey('pos.register.not_opened_notice')
            ->and($texto)->toHaveKey('pos.register.open_link')
            // El texto es de verdad: una clave sin texto ensena la clave.
            ->and($texto['pos.register.not_opened_notice'])->not->toBe('pos.register.not_opened_notice')
            ->and($texto['pos.register.open_link'])->not->toBe('pos.register.open_link')
            ->and($texto['pos.register.not_opened_notice'])->not->toBe('')
            ->and($texto['pos.register.open_link'])->not->toBe('');
    }

    // Y los dos idiomas DICEN cosas distintas: una traduccion que copia el
    // original no es una traduccion.
    expect($catalogo->catalog('es')['pos.register.not_opened_notice'])
        ->not->toBe($catalogo->catalog('en')['pos.register.not_opened_notice'])
        ->and($catalogo->catalog('es')['pos.register.open_link'])
        ->not->toBe($catalogo->catalog('en')['pos.register.open_link']);
});
