<?php

use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * F3-38 - la clave de cache del CATALOGO dice de que BASE es.
 *
 * EL DEFECTO que esta prueba cierra: la clave de cache del catalogo era
 * `i18n.catalogo.<locale>`, y NO decia de que base era. En el desarrollo y
 * en el E2E hay DOS bases (la de trabajo y la del E2E) y el MISMO Redis, asi
 * que las dos se pisan: la traduccion de una base aparece en la otra y el E2E
 * da **422 CLAVES FALTANTES FALSAS** (dice que falta una clave que en su base
 * si esta). En produccion hay una sola base y no muerde, pero en local y en el
 * E2E si.
 *
 * REGLA que fija: *la clave de cache del catalogo lleva el nombre de la base*.
 * Una clave que no dice de que base es, en un almacen compartido, es una clave
 * de otra base.
 *
 * Y LA PRUEBA ES DE COMPORTAMIENTO, no de una constante: se escribe un valor
 * en la clave que DECLARA la base y se comprueba que el catalogo lo lee. Con
 * la clave vieja (la que no lleva el nombre de la base) el catalogo leeria
 * OTRA clave, y la prueba falla.
 */
beforeEach(function () {
    Cache::flush();

    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);
});

/**
 * LA CLAVE DE CACHE DEL CATALOGO LLEVA EL NOMBRE DE LA BASE, y dos bases no
 * se pisan.
 */
test('test_la_clave_de_cache_del_catalogo_lleva_el_nombre_de_la_base_y_dos_bases_no_se_pisan', function () {
    $base = (string) DB::connection()->getDatabaseName();

    expect($base)->not->toBe('');

    // 1. Lo que se escribe en la clave QUE DECLARA LA BASE...
    Cache::put(
        (string) config('i18n.cache_prefix').$base.'.en',
        ['prueba.cache' => 'De la clave de la base'],
        60,
    );

    // ...lo lee el catalogo.
    expect(app(TranslationCatalog::class)->trans('prueba.cache', [], 'en'))
        ->toBe('De la clave de la base');

    // 2. Y la clave VIEJA (la que no lleva el nombre de la base) ya no la
    //    usa nadie: con la clave vieja, el catalogo leeria ESTE valor y no el
    //    de arriba, y las dos bases se pisarian.
    Cache::put(
        (string) config('i18n.cache_prefix').'en',
        ['prueba.cache' => 'De la clave vieja'],
        60,
    );

    expect(app(TranslationCatalog::class)->trans('prueba.cache', [], 'en'))
        ->toBe('De la clave de la base');
});
