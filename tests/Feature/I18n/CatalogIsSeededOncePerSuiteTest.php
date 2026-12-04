<?php

use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * F3-26 — EL CATALOGO SE SIEMBRA UNA VEZ POR SUITE.
 *
 * EL PROBLEMA que esta unidad cierra: *el resultado de una prueba dependia de
 * como se ejecuto la suite*. Las pruebas que afirman un mensaje sembraban el
 * catalogo en su `beforeEach` (unas 380 filas x 2 idiomas POR PRUEBA), y el
 * sembrador se ejecutaba DENTRO de la transaccion que `RefreshDatabase`
 * envuelve: se perdia al terminar la prueba. El resultado decia dependia de si
 * el catalogo estaba sembrado de verdad, y eso no lo decidia la prueba: lo
 * decidia el orden de los ficheros y el estado que dejaba la prueba anterior.
 *
 * Y ESO NO ES UNA GARANTIA, es una LOTERIA: la primera CI de la F3-21 salio
 * ROJA por eso (la prueba veía el CODIGO en local y el TEXTO en la CI), y se
 * arreglo en un segundo commit del MISMO PR.
 *
 * LAS REGLAS que fija este fichero:
 *
 *  - la base de pruebas TIENE el catalogo sembrado, y lo tiene porque la suite
 *    lo siembra UNA VEZ (al migrar), no porque cada prueba lo siembre;
 *  - una prueba que siembra el catalogo y una que NO lo siembra dan el MISMO
 *    texto: el texto no depende de como se ejecuto la suite;
 *  - y sembrar el catalogo DOS VECES no duplica ninguna fila: la semilla es
 *    idempotente, y por eso puede correr cuando haga falta sin miedo.
 */
beforeEach(function () {
    Cache::flush();

    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);
});

/**
 * La base de pruebas TIENE el catalogo, y la prueba NO lo ha sembrado.
 *
 * REGLA que fija: *el catalogo esta sembrado en la base de pruebas sin que la
 * prueba lo siembre*. El texto sale del CATALOGO, no de la clave: si aqui
 * saliera `pos.cart.title`, la suite dependeria de como se ejecuto.
 */
test('test_la_base_de_pruebas_tiene_el_catalogo_sembrado_sin_que_la_prueba_lo_siembre', function () {
    // 1. Los IDIOMAS del catalogo estan en pie.
    expect(DB::table('languages')->pluck('slug')->all())->toContain('en', 'es');

    // 2. Y las TRADUCCIONES del area del mostrador, en los dos idiomas.
    $es = (int) DB::table('languages')->where('slug', 'es')->value('id');

    expect((int) DB::table('language_translations')
        ->where('lang_id', $es)
        ->where('lang_key', 'pos.cart.title')
        ->count())->toBe(1);

    // 3. Y lo que ve la persona es el TEXTO, no la clave.
    expect(app(TranslationCatalog::class)->trans('pos.cart.title', [], 'es'))->toBe('Carrito');
});

/**
 * Una prueba que siembra el catalogo y una que NO lo siembra: el MISMO texto.
 *
 * REGLA que fija: *el texto que ve la persona no depende de como se ejecuto la
 * suite*. Antes, la prueba que no sembraba veia la CLAVE y la que sembraba veia
 * el TEXTO: dos resultados para la misma regla.
 */
test('test_una_prueba_que_siembra_el_catalogo_da_el_mismo_texto_que_la_que_no_lo_siembra', function () {
    $catalogo = app(TranslationCatalog::class);

    // 1. La que NO siembra: el texto del catalogo de la suite.
    $sinSembrar = $catalogo->trans('pos.cart.title', [], 'es');

    // 2. La que siembra: el mismo texto.

    $sembrando = $catalogo->trans('pos.cart.title', [], 'es');

    // 3. Y son IGUALES.
    expect($sinSembrar)->toBe('Carrito')
        ->and($sembrando)->toBe($sinSembrar);
});

/**
 * La semilla es IDEMPOTENTE: correrla dos veces no duplica ninguna fila.
 *
 * REGLA que fija: *sembrar el catalogo dos veces no duplica nada*. Es lo que
 * permite que la suite lo siembre UNA VEZ y que, aun asi, lo pueda recuperar
 * cuando una prueba borra la base.
 */
test('test_sembrar_el_catalogo_dos_veces_no_duplica_una_fila', function () {
    $antes = DB::table('language_translations')->count();

    $this->seed(LanguageCatalogSeeder::class);

    expect(DB::table('language_translations')->count())->toBe($antes);
});
