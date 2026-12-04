<?php

use App\Models\User;
use App\Models\UserSetting;
use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/**
 * F3-13a - La i18n: el MOTOR y las pantallas del MOSTRADOR.
 *
 * El CATALOGO es la BASE (`languages` + `language_translations`), no un
 * directorio de ficheros: las tablas de M25 ya existen y no se sembraban ni se
 * consultaban. Y el copy no vive en el codigo: se siembra y se consulta.
 *
 * Reglas que fija este fichero:
 *
 *  - el catalogo se SIEMBRA con los idiomas y sus traducciones, y el ingles
 *    es la FUENTE: el español es la traduccion;
 *  - el idioma ACTIVO es el AJUSTE del propio usuario (`user_settings
 *    .language`), y su valor es el SLUG de un idioma de la tabla `languages`;
 *    sin ajuste, es el idioma por defecto de la instalacion;
 *  - la CADENA DE RESPALDO es el idioma activo, luego el idioma por defecto
 *    de la instalacion, y por ultimo la CLAVE: una clave sin fila no es un
 *    error, y la pantalla NUNCA queda en blanco;
 *  - el catalogo se CACHEA, y la cache se invalida cuando el catalogo se
 *    escribe: leer la base en cada peticion es una tonteria;
 *  - la interfaz recibe SOLO el idioma activo, como prop compartida de
 *    Inertia, y nunca los dos idiomas por el cable;
 *  - los mensajes de AUTENTICACION salen del catalogo: hoy muestran la clave
 *    en crudo, y eso es un defecto vivo.
 */

/**
 * La cache se vacia antes de cada prueba: el almacen de la suite es el de
 * memoria, y una cache de una prueba puede sobrevivir a la siguiente.
 */
beforeEach(function () {
    Cache::flush();

    // Los DOS idiomas de la configuracion se declaran en la prueba: el de la
    // maquina (`APP_LOCALE`, `I18N_FALLBACK_LOCALE`) no puede decidir lo que se
    // comprueba.
    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);
});

/**
 * El catalogo se SIEMBRA: los idiomas y sus traducciones son DATO, no
 * codigo.
 */
test('test_el_catalogo_se_siembra_con_los_idiomas_y_sus_traducciones', function () {
    $this->seed(LanguageCatalogSeeder::class);

    // 1. Los IDIOMAS: el ingles (la fuente) y el español (la traduccion).
    expect(DB::table('languages')->pluck('slug')->all())->toContain('en', 'es');

    // 2. Y las TRADUCCIONES: la clave del area del mostrador existe en los
    //    dos idiomas, y el español es espanol natural (con acentos).
    $es = DB::table('languages')->where('slug', 'es')->value('id');

    expect($es)->not->toBeNull();

    $traducciones = DB::table('language_translations')
        ->where('lang_id', $es)
        ->whereIn('lang_key', ['pos.cart.title', 'sales.list.title', 'cash.day.title'])
        ->pluck('lang_value', 'lang_key')
        ->all();

    expect($traducciones)->toHaveKeys(['pos.cart.title', 'sales.list.title', 'cash.day.title'])
        ->and($traducciones['pos.cart.title'])->toBe('Carrito')
        // El español del v2 es natural y CON ACENTOS: el estilo en mayusculas
        // sin acentos era el de la tabla del legacy.
        ->and($traducciones['cash.day.title'])->toBe('Caja del día');
});

/**
 * El idioma ACTIVO es el ajuste del PROPIO usuario, y su valor es el slug de
 * un idioma de la tabla `languages`.
 */
test('test_el_idioma_activo_es_el_ajuste_del_usuario_y_luego_el_por_defecto', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $catalogo = app(TranslationCatalog::class);

    // 1. Sin ajuste: el idioma por defecto de la instalacion.
    $usuario = User::factory()->create();

    expect($catalogo->locale($usuario))->toBe('en');

    // 2. Con ajuste: el del usuario.
    UserSetting::query()->create(['user_id' => $usuario->id, 'language' => 'es']);

    expect($catalogo->locale($usuario->fresh()))->toBe('es');

    // 3. Y un ajuste que NO es un idioma del catalogo se IGNORA: un valor
    //    viejo o escrito a mano no puede dejar la pantalla sin texto.
    UserSetting::query()->where('user_id', $usuario->id)->update(['language' => 'xx']);

    expect($catalogo->locale($usuario->fresh()))->toBe('en');
});

/**
 * LA CADENA DE RESPALDO: el idioma activo, luego el idioma de RESPALDO del
 * catalogo, y por ultimo la CLAVE.
 *
 * Y EL IDIOMA DE RESPALDO NO ES EL IDIOMA POR DEFECTO DE LA INSTALACION: son
 * dos cosas distintas. `app.locale` es el idioma que se usa cuando la persona
 * no ha elegido ninguno; `i18n.fallback_locale` es la FUENTE del catalogo, de
 * donde sale el texto de una clave que el idioma activo no trae.
 *
 * Y POR ESO ESTA PRUEBA LOS SEPARA, con VALORES DISTINTOS en cada mitad: un
 * motor que usara `app.locale` para el respaldo pasaria un test que no los
 * separa, y este los separa. La garantia es que la regla queda FIJADA, no
 * solo enunciada.
 */
test('test_la_cadena_de_respaldo_es_el_idioma_activo_luego_el_de_respaldo_y_luego_la_clave', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $catalogo = app(TranslationCatalog::class);

    // 1. El idioma por defecto de la INSTALACION es 'es' y el de RESPALDO es
    //    'en': son distintos, y por eso este test puede distinguirlos.
    config([
        'app.locale' => 'es',
        'i18n.fallback_locale' => 'en',
    ]);

    expect($catalogo->defaultLocale())->toBe('es')
        ->and($catalogo->fallbackLocale())->toBe('en');

    // 2. Una clave que SOLO tiene el idioma de respaldo: sale el INGLES, y
    //    no el idioma por defecto de la instalacion.
    $catalogo->write('en', ['prueba.solo_en' => 'Only English']);
    $catalogo->write('es', ['prueba.solo_en' => null]);

    expect($catalogo->trans('prueba.solo_en', [], 'es'))->toBe('Only English');

    // 3. Y AL REVES, con los papeles cambiados: el de respaldo es 'es' y el
    //    por defecto de la instalacion es 'en'. Ahora la clave sale del
    //    ESPANOL, y no del ingles: el respaldo viene de `i18n.fallback_locale`
    //    y NO de `app.locale`.
    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'es',
    ]);

    $catalogo->write('es', ['prueba.solo_es' => 'Solo español']);
    $catalogo->write('en', ['prueba.solo_es' => null]);

    expect($catalogo->trans('prueba.solo_es', [], 'en'))->toBe('Solo español');

    // 4. Una clave que NO tiene fila en ningun idioma: la CLAVE, visible y
    //    nunca vacia. Una clave sin traducir NO es un error.
    expect($catalogo->trans('prueba.inexistente', [], 'es'))->toBe('prueba.inexistente');

    // 5. Y la clave activa manda cuando existe en los dos.
    $catalogo->write('es', ['prueba.solo_en' => 'Solo español']);

    expect($catalogo->trans('prueba.solo_en', [], 'es'))->toBe('Solo español');
});

/**
 * El catalogo se CACHEA, y la cache se invalida cuando el catalogo se
 * escribe.
 */
test('test_el_catalogo_se_cachea_y_la_cache_se_invalida_cuando_se_escribe', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $catalogo = app(TranslationCatalog::class);

    $catalogo->write('en', ['prueba.cache' => 'First']);

    expect($catalogo->trans('prueba.cache', [], 'en'))->toBe('First');

    // Un cambio POR FUERA del servicio no se ve: la cache manda. Por eso la
    // escritura tiene que pasar por el servicio, que invalida.
    DB::table('language_translations')->where('lang_key', 'prueba.cache')->update(['lang_value' => 'Second']);

    expect($catalogo->trans('prueba.cache', [], 'en'))->toBe('First');

    // Y al escribir por el servicio, la cache se invalida.
    $catalogo->write('en', ['prueba.cache' => 'Third']);

    expect($catalogo->trans('prueba.cache', [], 'en'))->toBe('Third');
});

/**
 * La interfaz recibe SOLO el idioma activo: la prop compartida `i18n` lleva
 * el idioma y el `common.*` de su catalogo RESUELTO, y nunca los dos idiomas
 * por el cable.
 *
 * Y EL `common.*` Y SOLO EL `common.*`: el resto del catalogo viaja por areas,
 * en recursos aparte que el navegador pide una vez y reutiliza (F3-25). La
 * pagina del mostrador pagaba 23 052 bytes con gzip de copy antes de la
 * particion, y paga 2 825.
 */
test('test_la_propiedad_compartida_entrega_el_idioma_activo_y_su_catalogo', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $usuario = User::factory()->create();
    UserSetting::query()->create(['user_id' => $usuario->id, 'language' => 'es']);

    $this->actingAs($usuario)
        ->get('/ventas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('i18n.locale', 'es')
            // Las claves del catalogo llevan PUNTOS, asi que se comprueban
            // sobre el mapa: la notacion de punto de Inertia leeria
            // `translations.pos` como una clave anidada.
            ->where('i18n.translations', function ($traducciones): bool {
                if ($traducciones->isEmpty()) {
                    return false;
                }

                // Y el mapa es PLANO: una clave del catalogo y su texto.
                // No es un mapa de idiomas.
                if (! $traducciones->every(fn ($valor): bool => is_string($valor))) {
                    return false;
                }

                // Y solo el `common`: el resto viaja por areas.
                foreach ($traducciones->keys() as $clave) {
                    if (! str_starts_with((string) $clave, 'common.')) {
                        return false;
                    }
                }

                return true;
            })
            ->etc());
});

/**
 * Los mensajes de AUTENTICACION salen del catalogo: hoy muestran la clave en
 * crudo (`auth.failed`), y eso es un defecto vivo.
 */
test('test_los_mensajes_de_autenticacion_vienen_del_catalogo_y_no_de_la_clave', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $usuario = User::factory()->create();

    $this->post('/login', [
        'email' => $usuario->email,
        'password' => 'no-es-la-clave',
    ])->assertSessionHasErrors('email');

    $error = session('errors')->first('email');

    expect($error)->not->toBe('auth.failed')
        ->and($error)->toBe(app(TranslationCatalog::class)->trans('auth.failed'));
});

/**
 * El idioma se cambia en el PERFIL del usuario, sin permiso nuevo: es un
 * ajuste de la persona, como la apariencia.
 */
test('test_el_usuario_cambia_su_idioma_en_su_perfil', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->put('/settings/language', ['language' => 'es'])
        ->assertOk()
        ->assertJsonPath('locale', 'es');

    expect(DB::table('user_settings')->where('user_id', $usuario->id)->value('language'))->toBe('es');

    // Y el cambio se ve en la siguiente pagina: el idioma activo es el del
    // usuario, y la pagina lo lleva en la prop compartida.
    $this->actingAs($usuario)
        ->get('/ventas')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('i18n.locale', 'es')
            ->etc());
});

/**
 * Un idioma que NO esta en el catalogo no se acepta: el ajuste tiene que
 * apuntar a un idioma de verdad.
 */
test('test_un_idioma_que_no_existe_no_se_acepta', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->put('/settings/language', ['language' => 'xx'])
        ->assertSessionHasErrors('language');

    expect(DB::table('user_settings')->where('user_id', $usuario->id)->count())->toBe(0);
});
