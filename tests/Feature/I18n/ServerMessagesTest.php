<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use App\Models\UserSetting;
use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-13b - La i18n del SERVIDOR: los mensajes del BORDE.
 *
 * REGLA que fija este fichero: *el mensaje que el servidor escribe al
 * usuario sale del CATALOGO, en el idioma ACTIVO, y no del codigo*.
 *
 * EL PROBLEMA que esta regla cierra: el `errorMsg` del contrato de la API
 * estaba en castellano, escrito a pelo en el codigo, mientras la pantalla
 * hablaba ingles. Dos idiomas en la misma aplicacion, y el que mandaba en
 * el servidor era el que nadie traducia. Y un mensaje a pelo no se puede
 * revisar: nadie lo busca, nadie lo traduce y nadie sabe que existe.
 *
 * Y EL CONTRATO JSON NO CAMBIA: el campo sigue siendo `errorMsg` y el valor
 * sigue siendo el mensaje. Lo que cambia es DE DONDE sale el mensaje.
 *
 * Y EL IDIOMA ACTIVO es el del USUARIO (F3-13a): el mismo motor, el mismo
 * servicio, la misma cadena de respaldo. El servidor usa el MISMO
 * `TranslationCatalog` que el navegador.
 *
 * Y LA INTERPOLACION: los mensajes con un dato (el numero de la tienda, el
 * documento) llevan su marcador `{nombre}`, y el dato entra en la llamada.
 */
beforeEach(function () {
    Cache::flush();

    // Los DOS idiomas de la maquina NO pueden decidir lo que se comprueba.
    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);

    // El CATALOGO es DATO: se siembra y se consulta.
    $this->seed(LanguageCatalogSeeder::class);
});

/**
 * El ESCENARIO del mensaje del borde: una persona con dos tiendas en su
 * ambito y una tercera FUERA, a la que no puede operar.
 *
 * @return array{usuario: User, tienda_fuera: int}
 */
function escenario_del_mensaje_del_borde(): array
{
    $escenario = PosFixture::escenario();

    PermissionFixture::catalogo();

    $paisId = DB::table('stores')->where('id', $escenario['store_id'])->value('country_id');
    $perfilId = DB::table('stores')->where('id', $escenario['store_id'])->value('fiscal_profile_id');

    $tiendaFuera = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda fuera del ambito',
        'code_name' => 'FUERA-'.uniqid(),
        'country_id' => $paisId === null ? null : (int) $paisId,
        'fiscal_profile_id' => $perfilId === null ? null : (int) $perfilId,
        'sort_order' => 9,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $rol = PermissionFixture::rol('mensaje-borde-'.uniqid(), [
        Permission::PosAccess->value,
        Permission::StoreSelect->value,
    ]);

    PermissionFixture::ambito($rol, [(int) $escenario['store_id']]);

    $usuario = PermissionFixture::usuarioEnTiendas($rol, [(int) $escenario['store_id'], $tiendaFuera]);

    return [
        'usuario' => $usuario,
        'tienda_fuera' => $tiendaFuera,
    ];
}

/**
 * F3-13b - El mensaje del BORDE sale del CATALOGO.
 *
 * REGLA que fija: *el `errorMsg` del borde es el texto del catalogo*. No es
 * un literal escrito en el controlador, y no es la clave en crudo: es el
 * texto, en el idioma activo.
 */
test('test_el_mensaje_del_borde_sale_del_catalogo_y_no_del_codigo', function () {
    $escenario = escenario_del_mensaje_del_borde();

    $respuesta = $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_fuera']]);

    // 1. El CONTRATO no cambia: el campo sigue siendo `errorMsg` y el estado
    //    sigue siendo el 422 de siempre.
    $respuesta->assertStatus(422)->assertJsonStructure(['errorMsg']);

    $mensaje = (string) $respuesta->json('errorMsg');

    // 2. Y el mensaje es el del CATALOGO, no el literal del codigo y no la
    //    clave en crudo.
    expect($mensaje)->toBe(app(TranslationCatalog::class)->trans('store.activa.no_operable', [
        'store' => $escenario['tienda_fuera'],
    ]))
        ->and($mensaje)->not->toBe('store.activa.no_operable')
        ->and($mensaje)->not->toContain('no es una tienda donde puedas operar');
});

/**
 * F3-13b - El mensaje sale en el IDIOMA ACTIVO, que es el del USUARIO.
 *
 * REGLA que fija: *el mensaje sigue el idioma de quien esta delante de la
 * pantalla*. Es el MISMO motor de F3-13a: el servidor usa el mismo
 * `TranslationCatalog` y el mismo idioma activo.
 */
test('test_el_mensaje_del_borde_sale_en_el_idioma_activo_del_usuario', function () {
    $escenario = escenario_del_mensaje_del_borde();

    $catalogo = app(TranslationCatalog::class);

    $datos = ['store' => $escenario['tienda_fuera']];

    $ingles = $catalogo->trans('store.activa.no_operable', $datos, 'en');
    $espanol = $catalogo->trans('store.activa.no_operable', $datos, 'es');

    // Los dos idiomas DICEN cosas distintas: si fueran iguales, esta prueba
    // no probaria nada.
    expect($ingles)->not->toBe($espanol);

    // 1. Con el usuario en ESPANOL: el mensaje va en espanol.
    UserSetting::query()->create([
        'user_id' => $escenario['usuario']->id,
        'language' => 'es',
    ]);

    $enEspanol = (string) $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_fuera']])
        ->json('errorMsg');

    expect($enEspanol)->toBe($espanol);

    // 2. Y con el usuario en INGLES: el mensaje va en ingles.
    UserSetting::query()->where('user_id', $escenario['usuario']->id)->update(['language' => 'en']);

    $enIngles = (string) $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_fuera']])
        ->json('errorMsg');

    expect($enIngles)->toBe($ingles)
        ->and($enIngles)->not->toBe($enEspanol);
});

/**
 * F3-13b - El mensaje con un DATO lo lleva interpolado.
 *
 * REGLA que fija: *el valor viaja en la llamada, con su marcador*. El
 * mensaje del catalogo es el molde, y el dato (la tienda) se escribe en el.
 */
test('test_el_mensaje_del_borde_con_un_dato_lo_lleva_interpolado', function () {
    $escenario = escenario_del_mensaje_del_borde();

    $mensaje = (string) $this->actingAs($escenario['usuario'])
        ->putJson('/api/tienda-activa', ['store_id' => $escenario['tienda_fuera']])
        ->json('errorMsg');

    // El DATO esta en el mensaje: la tienda que se pidio.
    expect($mensaje)->toContain((string) $escenario['tienda_fuera']);
});
