<?php

use App\Domain\Numeration\PaymentMethodCatalogue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Support\MenuScanner;

/**
 * F3-65-f — LA PANTALLA de la numeracion: las alicuotas, las formas de pago y
 * las monedas, en UNA sola pantalla.
 *
 * REGLA que fija: *la numeracion se administra en UNA pantalla con TRES
 * pestanas*, y la pantalla hace lo que la puerta permite y NADA mas.
 *
 * Y LAS TRES COSAS QUE LA PANTALLA RESPETA: el ESTADO de un medio de pago es
 * POR TIENDA (el que lee la caja); NO SE BORRA NADA (apagar es la operacion,
 * ADR-0004, y una MONEDA no se apaga: no tiene estado); y CONFIRMAR UNA TASA
 * ES CERTIFICAR UN HECHO CONTABLE (la pantalla pide la FUENTE que la
 * respalda, y quien confirma es la persona de la sesion).
 */
beforeEach(function () {
    $this->escenario = PosFixture::escenario();

    PermissionFixture::catalogo();
});

/**
 * La persona con los permisos que se le pasan.
 *
 * Y LA TIENDA es la de demostracion, la que siembra el escenario: el estado de
 * un medio de pago es por tienda, y la pantalla enseña el de esta.
 */
function numeracion_persona(array $permisos): User
{
    static $contador = 0;

    $contador++;

    $rol = PermissionFixture::rol('numeracion_'.$contador.'_'.substr(md5(implode(',', $permisos)), 0, 6), $permisos);

    return PermissionFixture::usuario($rol, (int) DB::table('stores')->where('code_name', 'DEMO')->value('id'));
}

/**
 * EL CODIGO de la pantalla de la numeracion.
 */
function numeracion_codigo(): string
{
    return (string) file_get_contents(base_path('resources/js/pages/numeracion/index.tsx'));
}

/**
 * LAS ESCRITURAS de la pantalla: las URLs de la puerta que la pantalla usa.
 *
 * Y SE NORMALIZAN las plantillas (`${...}` -> `{id}`): lo que se compara es la
 * lista de PUERTAS que la pantalla abre, no la forma de escribir el id.
 *
 * @return list<string>
 */
function numeracion_escrituras(string $codigo): array
{
    preg_match_all('/(?:`|\')(\/api\/numeracion\/[^`\']*)/', $codigo, $encontradas);

    $urls = [];

    foreach ($encontradas[1] as $url) {
        $urls[] = (string) preg_replace('/\$\{[^}]+\}/', '{id}', $url);
    }

    sort($urls);

    return array_values(array_unique($urls));
}

/**
 * LA PANTALLA existe, y enseña las TRES listas de la numeracion.
 */
test('test_la_pantalla_de_la_numeracion_muestra_las_tres_listas_en_una_sola_pestana', function () {
    $persona = numeracion_persona(['numeration.read']);

    test()->actingAs($persona)
        ->get('/numeracion')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('numeracion/index')
            ->has('rates')
            ->has('payment_methods')
            ->has('currencies')
            ->etc());
});

/**
 * LA PANTALLA EXIGE SU PERMISO: sin `numeration.read` no se abre, y el permiso
 * del catalogo de PRODUCTOS no la abre (son dos puertas distintas).
 */
test('test_la_pantalla_de_la_numeracion_exige_su_permiso_de_lectura', function () {
    test()->actingAs(numeracion_persona([]))->get('/numeracion')->assertStatus(403);

    test()->actingAs(numeracion_persona(['catalog.read']))->get('/numeracion')->assertStatus(403);
});

/**
 * EL ESTADO DE UN MEDIO DE PAGO ES POR TIENDA: el que lee la caja, y la
 * pantalla enseña el de la tienda donde se opera.
 */
test('test_el_estado_de_los_medios_de_pago_es_el_de_la_tienda_que_se_opera', function () {
    $persona = numeracion_persona(['numeration.read']);

    $catalogo = new PaymentMethodCatalogue(DB::connection());

    $ofrecido = $catalogo->create('TARJ-NUM', 'Tarjeta de la tienda', PaymentMethodCatalogue::TIPO_TARJETA);
    $catalogo->enableIn($ofrecido, (int) $this->escenario['store_id']);

    $apagado = $catalogo->create('CHEQ-NUM', 'Cheque de la tienda', PaymentMethodCatalogue::TIPO_TRANSFERENCIA);

    test()->actingAs($persona)
        ->get('/numeracion')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('numeracion/index')
            ->where('payment_methods', fn ($lista): bool => collect($lista)->firstWhere('id', $ofrecido)['status'] === 'active')
            ->where('payment_methods', fn ($lista): bool => collect($lista)->firstWhere('id', $apagado)['status'] === 'inactive')
            ->etc());
});

/**
 * LA PANTALLA ESCRIBE SOLO POR LA PUERTA, Y NO BORRA NADA.
 *
 * Y LA MONEDA NO SE APAGA: no tiene estado, y apagarla reescribiria lo ya
 * cobrado. Las cuatro escrituras son las de la puerta (F3-65-e): confirmar
 * una tasa, encender y apagar un medio de pago, y anadir una moneda de mas.
 */
test('test_la_pantalla_de_la_numeracion_escribe_solo_por_la_puerta_y_no_borra_nada', function () {
    $codigo = numeracion_codigo();

    expect(numeracion_escrituras($codigo))->toBe([
        '/api/numeracion/alicuotas/{id}/confirmar',
        '/api/numeracion/formas-de-pago/{id}/activar',
        '/api/numeracion/formas-de-pago/{id}/desactivar',
        '/api/numeracion/monedas',
    ]);

    // Y NO HAY BORRADO: la pantalla no llama a la API del borrado, porque no
    // la hay (apagar es la operacion, ADR-0004).
    expect($codigo)->not->toContain('deleteJson');
});

/**
 * CONFIRMAR UNA TASA PIDE LA FUENTE: la pantalla la pide y la envia, porque
 * sin respaldo una cifra no se puede defender.
 */
test('test_la_confirmacion_de_una_tasa_pide_la_fuente_que_la_respalda', function () {
    $codigo = numeracion_codigo();

    expect($codigo)->toContain('source_ref')
        ->and($codigo)->toContain('tax-rate-source');
});

/**
 * LA PANTALLA ESTA EN EL MENU: la entrada nombra su ruta (no una URL escrita
 * a mano) y pide el MISMO permiso que la protege.
 */
test('test_el_menu_lateral_tiene_la_entrada_de_la_numeracion', function () {
    $entrada = collect(MenuScanner::entradas())->firstWhere('ruta', 'numeracion.index');

    expect($entrada)->not->toBeNull('La pantalla de la numeracion no tiene entrada en el menu.')
        ->and($entrada['url'])->toBe("route('numeracion.index')")
        ->and($entrada['permiso'])->toBe('numeration.read');
});
