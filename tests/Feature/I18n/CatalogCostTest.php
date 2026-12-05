<?php

use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;
use Tests\Support\CatalogAreaScanner;
use Tests\Support\CatalogCost;
use Tighten\Ziggy\BladeRouteGenerator;

/**
 * F3-25 / F3-29 — D3: el COSTE del catalogo esta MEDIDO y tiene TECHO.
 *
 * REGLA que fija: *el catalogo no crece en silencio*. Se mide su peso real
 * (el JSON de un area, su peso con gzip, y lo que paga en una pagina del
 * mostrador) y ese peso tiene un techo que un test vigila.
 *
 * Y POR QUE UN TECHO Y NO UNA MEDICION: una medicion sin techo es una
 * fotografia: el dia que el catalogo crezca, nadie se entera. El techo es
 * la PROMESA que se rompe en la CI.
 *
 * Y LO QUE SE MIDE:
 *
 *  - CADA AREA del catalogo: es lo que el navegador se descarga (una vez, con
 *    cache), y es lo que tiene un techo DESDE la F3-29.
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
 * CADA AREA del catalogo no pasa de SU techo.
 *
 * Y SE MIDEN LOS DOS IDIOMAS: el techo tiene que valer para el idioma que
 * sea (el ingles es la fuente y el espanol la traduccion, y el espanol suele
 * ser mas largo).
 *
 * Y POR QUE EL TECHO ES POR AREA (F3-29): el techo viejo media el catalogo
 * ENTERO, y con la particion por areas esa SUMA ya no viaja por ningun
 * sitio: el navegador baja UN area por recurso (con cache), y lo que viaja en
 * la prop compartida es solo el `common.*`. Un techo que mide una cifra que
 * nadie descarga no vigila nada.
 */
test('test_cada_area_del_catalogo_no_pasa_de_su_techo', function () {
    $catalogo = app(TranslationCatalog::class);

    $medidas = [];

    foreach (['en', 'es'] as $locale) {
        foreach (CatalogCost::areas($catalogo->catalog($locale)) as $area => $coste) {
            $medidas[$locale.'.'.$area] = $coste;

            expect($coste['claves'])->toBeGreaterThan(0, 'La medicion no esta midiendo el area '.$area.'.')
                ->and($coste['json'])->toBeLessThanOrEqual(
                    CatalogCost::TECHO_AREA_JSON,
                    'El area '.$area.' ('.$locale.') pesa '.$coste['json'].' bytes de JSON, y el techo son '.CatalogCost::TECHO_AREA_JSON.'.'
                )
                ->and($coste['gzip'])->toBeLessThanOrEqual(
                    CatalogCost::TECHO_AREA_GZIP,
                    'El area '.$area.' ('.$locale.') pesa '.$coste['gzip'].' bytes con gzip, y el techo son '.CatalogCost::TECHO_AREA_GZIP.'.'
                );
        }
    }

    fwrite(STDERR, CatalogCost::informe('EL COSTE POR AREA DEL CATALOGO', $medidas));
});

/**
 * La PAGINA del mostrador no paga el catalogo entero.
 *
 * Y SE MIDE CON Y SIN: el coste del copy es la diferencia entre las dos
 * paginas, y la diferencia es lo que la particion reduce.
 */
test('test_la_pagina_del_mostrador_no_paga_el_catalogo_entero', function () {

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

    $comun = app(TranslationCatalog::class)->bundle('en', 'common');

    $coste = CatalogCost::de($comun);

    fwrite(STDERR, CatalogCost::informe('EL COMMON (VIAJA EN CADA PAGINA)', $coste));

    expect($coste['claves'])->toBeGreaterThan(0)
        ->and($coste['gzip'])->toBeLessThanOrEqual(
            CatalogCost::TECHO_PAGINA,
            'El common pesa '.$coste['gzip'].' bytes con gzip, y el techo son '.CatalogCost::TECHO_PAGINA.'.'
        );
});

/**
 * Y EL AREA DEL DOMINIO NO LA PAGA NINGUNA PAGINA DEL MOSTRADOR (F3-29).
 *
 * Y POR QUE ESTO ES LO QUE PAGA LA CONVERSION: el area `domain` es la que
 * CRECE con cada codigo nuevo del dominio, y si una pagina del mostrador la
 * descargara, el copy de esa pagina crecia con cada frase convertida. No la
 * descarga: el copy del dominio lo RESUELVE el SERVIDOR (contra el
 * catalogo) y lo devuelve en el `errorMsg` ya traducido, asi que el
 * navegador no necesita el area para leerlo.
 *
 * Y LA DECLARACION es la de `resources/js/lib/i18n-areas.json`: el navegador
 * pide las areas que su pantalla declara, y el escaner de areas vigila esa
 * declaracion.
 */
test('test_el_area_del_dominio_no_la_descarga_ninguna_pagina_del_mostrador', function () {
    $mapa = CatalogAreaScanner::mapa();

    // 1. La pagina del mostrador NO declara el area del dominio.
    expect($mapa)->toHaveKey('pos/index')
        ->and($mapa['pos/index'])->not->toContain('domain');

    // 2. Y NINGUNA pagina declara el area del dominio: su copy lo resuelve
    //    el servidor, no el navegador.
    foreach ($mapa as $pantalla => $areas) {
        expect($areas)->not->toContain('domain');
    }

    // 3. Y el bote que el navegador se descarga del area del mostrador no
    //    lleva NI UNA clave del dominio.
    $pos = app(TranslationCatalog::class)->bundle('en', 'pos');

    expect($pos)->not->toBeEmpty();

    foreach (array_keys($pos) as $clave) {
        expect($clave)->not->toStartWith('domain.');
    }
});
