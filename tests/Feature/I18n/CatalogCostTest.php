<?php

use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;
use Tests\Support\CatalogCost;
use Tighten\Ziggy\BladeRouteGenerator;

/**
 * F3-25 — D3: el COSTE del catalogo esta MEDIDO y tiene TECHO.
 *
 * REGLA que fija: *el catalogo no crece en silencio*. Se mide su peso real
 * (el JSON de un idioma, su peso con gzip, y lo que paga en una pagina del
 * mostrador) y ese peso tiene un techo que un test vigila.
 *
 * Y POR QUE UN TECHO Y NO UNA MEDICION: una medicion sin techo es una
 * fotografia: el dia que el catalogo crezca, nadie se entera. El techo es
 * la PROMESA que se rompe en la CI.
 *
 * Y LO QUE SE MIDE:
 *
 *  - el catalogo ENTERO: son 1 220 claves hoy (84 884 bytes de JSON y 21 639
 *    con gzip), y es lo que el navegador se descarga a lo largo de una sesion
 *    (cada area, con cache).
 *  - lo que el catalogo PAGA en la pagina del mostrador: que es la cifra
 *    que ve el cliente en cada pantalla.
 *
 * Y LA PAGINA DEL MOSTRADOR se mide CON y SIN el catalogo: el coste del copy
 * es la DIFERENCIA, y la diferencia es lo que se puede reducir.
 */
beforeEach(function () {
    Cache::flush();

    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);
});

/**
 * El CATALOGO ENTERO no pasa del techo.
 *
 * Y SE MIDEN LOS DOS IDIOMAS: el techo tiene que valer para el idioma que
 * sea (el ingles es la fuente y el espanol la traduccion, y el espanol suele
 * ser mas largo).
 */
test('test_el_catalogo_entero_no_pasa_del_techo', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $catalogo = app(TranslationCatalog::class);

    foreach (['en', 'es'] as $locale) {
        $coste = CatalogCost::de($catalogo->catalog($locale));

        fwrite(STDERR, CatalogCost::informe('EL COSTE DEL CATALOGO ENTERO ('.$locale.')', $coste));

        expect($coste['claves'])->toBeGreaterThan(100, 'La medicion no esta midiendo el catalogo.')
            ->and($coste['json'])->toBeLessThanOrEqual(
                CatalogCost::TECHO_JSON,
                'El catalogo ('.$locale.') pesa '.$coste['json'].' bytes de JSON, y el techo son '.CatalogCost::TECHO_JSON.'.'
            )
            ->and($coste['gzip'])->toBeLessThanOrEqual(
                CatalogCost::TECHO_GZIP,
                'El catalogo ('.$locale.') pesa '.$coste['gzip'].' bytes con gzip, y el techo son '.CatalogCost::TECHO_GZIP.'.'
            );
    }
});

/**
 * La PAGINA del mostrador no paga el catalogo entero.
 *
 * Y SE MIDE CON Y SIN: el coste del copy es la diferencia entre las dos
 * paginas, y la diferencia es lo que la particion reduce.
 */
test('test_la_pagina_del_mostrador_no_paga_el_catalogo_entero', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    // 1. La pagina CON el catalogo de la prop compartida.
    //
    // Y EL SCRIPT DE ZIGGY se genera UNA VEZ por proceso (la primera pagina
    // lleva el script entero y las siguientes, solo las rutas): las dos
    // paginas se miden en el MISMO estado, o la medicion mide el script de
    // Ziggy en vez del copy.
    BladeRouteGenerator::$generated = false;

    $conCatalogo = $this->actingAs($usuario)->get('/caja')->getContent();

    // 2. Y la MISMA pagina SIN catalogo: el coste del copy es la diferencia.
    $vacio = new class(DB::connection(), Cache::store()) extends TranslationCatalog
    {
        public function catalog(string $locale): array
        {
            return [];
        }

        public function bundle(string $locale, string $area): array
        {
            return [];
        }
    };

    app()->instance(TranslationCatalog::class, $vacio);

    BladeRouteGenerator::$generated = false;

    $sinCatalogo = $this->actingAs($usuario)->get('/caja')->getContent();

    $con = CatalogCost::pagina($conCatalogo);
    $sin = CatalogCost::pagina($sinCatalogo);

    $costeDelCopy = $con['html_gzip'] - $sin['html_gzip'];

    fwrite(STDERR, CatalogCost::informe('LA PAGINA DEL MOSTRADOR', [
        'con catalogo (html, gzip)' => $con['html'].' / '.$con['html_gzip'],
        'sin catalogo (html, gzip)' => $sin['html'].' / '.$sin['html_gzip'],
        'con catalogo (datos, gzip)' => $con['datos'].' / '.$con['datos_gzip'],
        'sin catalogo (datos, gzip)' => $sin['datos'].' / '.$sin['datos_gzip'],
        'lo que paga el copy (gzip)' => $costeDelCopy,
        'techo' => CatalogCost::TECHO_PAGINA,
    ]));

    // 3. Y la pagina que ve el cliente no paga mas de lo pactado.
    expect($costeDelCopy)->toBeGreaterThan(0, 'La medicion no esta midiendo el copy de la pagina.')
        ->and($costeDelCopy)->toBeLessThanOrEqual(
            CatalogCost::TECHO_PAGINA,
            'El copy paga '.$costeDelCopy.' bytes con gzip en la pagina del mostrador, y el techo son '.CatalogCost::TECHO_PAGINA.'.'
        );
});

/**
 * Y EL `common` (lo que viaja en cada pagina) tampoco se dispara.
 */
test('test_el_common_que_viaja_en_cada_pagina_no_pasa_del_techo', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $comun = app(TranslationCatalog::class)->bundle('en', 'common');

    $coste = CatalogCost::de($comun);

    fwrite(STDERR, CatalogCost::informe('EL COMMON (VIAJA EN CADA PAGINA)', $coste));

    expect($coste['claves'])->toBeGreaterThan(0)
        ->and($coste['gzip'])->toBeLessThanOrEqual(
            CatalogCost::TECHO_PAGINA,
            'El common pesa '.$coste['gzip'].' bytes con gzip, y el techo son '.CatalogCost::TECHO_PAGINA.'.'
        );
});
