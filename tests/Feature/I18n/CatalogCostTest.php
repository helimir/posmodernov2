<?php

use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\Cache;
use Tests\Fixtures\PosFixture;
use Tests\Support\CatalogAreaScanner;
use Tests\Support\CatalogCost;
use Tighten\Ziggy\BladeRouteGenerator;

/**
 * F3-25 / F3-29 / F3-32 — D3: el COSTE del catalogo esta MEDIDO y tiene TECHO.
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
 * Y DESDE LA F3-32 LA PAGINA NO LLEVA COPY: el `common` es un area mas, y el
 * area se baja por su recurso. La pagina lleva el idioma y los datos, y el
 * copy que se ve en ella es CERO. El techo de la pagina NO cambia (5 000
 * bytes): lo que promete es que una pagina nunca lleva mas de 5 KB de copy en
 * su HTML.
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
                    CatalogCost::techoJsonDeArea($area),
                    'El area '.$area.' ('.$locale.') pesa '.$coste['json'].' bytes de JSON, y el techo son '.CatalogCost::techoJsonDeArea($area).'.'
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
 * La PAGINA del mostrador no lleva el catalogo entero: no lleva NINGUN copy.
 *
 * REGLA que fija: *el copy no viaja en la prop compartida*. La pagina del
 * mostrador lleva el idioma y los datos de la caja, y nada de copy: el
 * `common` es un area mas, y el navegador lo pide por su recurso (con cache).
 *
 * Y SE MIDE LO QUE SE PAGA: el copy que viaja en los datos compartidos de la
 * pagina. Antes eran 2 465 bytes con gzip (el `common` entero, 243 claves), y
 * ahora son cero.
 *
 * Y EL TECHO NO CAMBIA (5 000 bytes): lo que promete es que una pagina nunca
 * lleva mas de 5 KB de copy en su HTML. Hoy no lleva ninguno, y el dia que
 * alguien meta el catalogo en la prop, la cifra salta y el techo se rompe.
 */
test('test_la_pagina_del_mostrador_no_lleva_el_catalogo_entero', function () {

    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    // Y EL SCRIPT DE ZIGGY se genera UNA VEZ por proceso (la primera pagina
    // lleva el script entero y las siguientes, solo las rutas): la pagina se
    // mide en el MISMO estado, o la medicion mide el script de Ziggy en vez
    // del copy.
    BladeRouteGenerator::$generated = false;

    $pagina = $this->actingAs($usuario)->get('/caja')->getContent();

    // 1. El COPY que viaja en los datos compartidos: las claves y sus textos.
    $copy = CatalogCost::copyEn($pagina);

    $medida = CatalogCost::pagina($pagina);

    $coste = CatalogCost::costeDeCopy($copy);

    fwrite(STDERR, CatalogCost::informe('LA PAGINA DEL MOSTRADOR', [
        'html, gzip' => $medida['html'].' / '.$medida['html_gzip'],
        'datos, gzip' => $medida['datos'].' / '.$medida['datos_gzip'],
        'el copy que viaja en la pagina (claves, json, gzip)' => $coste,
        'techo del copy de la pagina' => CatalogCost::TECHO_PAGINA,
    ]));

    // 2. Y la pagina que ve el cliente no lleva ni una clave del catalogo.
    expect($copy)->toBeEmpty('La prop compartida lleva copy: el catalogo vuelve a viajar en cada pagina.');

    // 3. Y lo que el copy paga no pasa de lo pactado.
    expect($coste['gzip'])->toBeLessThanOrEqual(
        CatalogCost::TECHO_PAGINA,
        'El copy paga '.$coste['gzip'].' bytes con gzip en la pagina del mostrador, y el techo son '.CatalogCost::TECHO_PAGINA.'.'
    );
});

/**
 * Y EL `common` ES UN AREA COMO CUALQUIERA: lo que se baja UNA vez, con su
 * propio techo.
 *
 * REGLA que fija: *el `common` ya no viaja en cada pagina, asi que no lo
 * vigila el techo de la pagina*. Lo vigila el techo del AREA (lo que el
 * navegador baja de una vez, con cache), que es el mismo que el de las demas
 * areas.
 */
test('test_el_common_es_un_area_como_cualquiera_y_no_pasa_del_techo_de_area', function () {

    $comun = app(TranslationCatalog::class)->bundle('en', 'common');

    $coste = CatalogCost::de($comun);

    fwrite(STDERR, CatalogCost::informe('EL COMMON (UN AREA, SE BAJA UNA VEZ)', $coste));

    expect($coste['claves'])->toBeGreaterThan(0)
        ->and($coste['json'])->toBeLessThanOrEqual(
            CatalogCost::TECHO_AREA_JSON,
            'El common pesa '.$coste['json'].' bytes de JSON, y el techo son '.CatalogCost::TECHO_AREA_JSON.'.'
        )
        ->and($coste['gzip'])->toBeLessThanOrEqual(
            CatalogCost::TECHO_AREA_GZIP,
            'El common pesa '.$coste['gzip'].' bytes con gzip, y el techo son '.CatalogCost::TECHO_AREA_GZIP.'.'
        );
});

/**
 * Y EL TECHO DEL CATALOGO ENTERO ESTA RETIRADO: no mide nada.
 *
 * REGLA que fija: *el techo del catalogo entero ya no vigila nada*. Media una
 * SUMA (las 1 220 claves) que NO viaja por ninguna pagina: el copy va por
 * areas, en recursos aparte, y la pagina no lleva ni una clave. Por eso el
 * techo que vigila es el del AREA (lo que el navegador baja de una vez) y el
 * de la pagina (que ya no lleva copy).
 *
 * Y POR QUE SE AFIRMA IGUAL: un techo retirado que nadie comprueba es una
 * deuda. Lo que se afirma aqui es el MOTIVO de la retirada, medido: el
 * catalogo entero es mas grande que el techo de un area (y por eso no puede
 * ser el techo de nadie), y la pagina del mostrador no lleva ni una clave.
 */
test('test_el_techo_del_catalogo_entero_esta_retirado_porque_ninguna_pagina_lo_lleva_entero', function () {

    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    BladeRouteGenerator::$generated = false;

    $pagina = $this->actingAs($usuario)->get('/caja')->getContent();

    $catalogo = app(TranslationCatalog::class)->catalog('en');

    $entero = CatalogCost::de($catalogo);

    $copy = CatalogCost::copyEn($pagina);

    fwrite(STDERR, CatalogCost::informe('EL TECHO DEL CATALOGO ENTERO (RETIRADO)', [
        'el catalogo entero (claves, json, gzip)' => $entero,
        'la pagina del mostrador lleva (claves, json, gzip)' => CatalogCost::costeDeCopy($copy),
        'techo del area (json, gzip)' => CatalogCost::TECHO_AREA_JSON.' / '.CatalogCost::TECHO_AREA_GZIP,
    ]));

    // 1. El catalogo entero es MAS GRANDE que el techo de un area: por eso no
    //    puede ser el techo de nadie (seria un techo que mide una suma que
    //    nadie descarga de una vez).
    expect($entero['json'])->toBeGreaterThan(CatalogCost::TECHO_AREA_JSON);

    // 2. Y la pagina no lleva ni una clave: la suma no viaja porningun sitio.
    expect($copy)->toBeEmpty();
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
