<?php

use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\Cache;

/**
 * F3-25 — D4: el CATALOGO se PARTE por area, y cada area viaja con CACHE.
 *
 * REGLA que fija: *el catalogo que viaja en CADA pagina es el de `common.*`, y
 * el resto viaja por areas, en recursos aparte que el navegador pide una vez
 * y reutiliza*.
 *
 * EL PROBLEMA que esta regla cierra (medido, no supuesto): el catalogo
 * entero viajaba en la prop compartida de Inertia, y por eso viajaba en
 * CADA pagina. Hoy son 1 220 claves: 84 884 bytes de JSON y 21 639 bytes con
 * gzip. La pagina del mostrador (`/caja`) pesaba 34 041 bytes con gzip, y de
 * ellos 29 942 eran el catalogo: **el 88 % del peso de la pagina era copy**.
 *
 * Y UN CATALOGO CRECE CON CADA UNIDAD: sin particion, cada clave nueva se
 * paga en cada pagina, para siempre.
 *
 * Y LA PARTICION ES POR EL PREFIJO DE LA CLAVE (`common.`, `pos.`, `sales.`,
 * `fiscal.`, `domain.`...), que YA EXISTE: no hay que inventar un esquema
 * nuevo, y el area de una clave es su prefijo.
 *
 * Y EL RECURSO VIAJA CON CACHE: el navegador pide el area una vez y la
 * reutiliza (el `ETag` y el `Cache-Control` son la garantia), de modo que la
 * segunda visita a una pantalla no paga el copy otra vez.
 */
beforeEach(function () {
    Cache::flush();

    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);
});

/**
 * El area de la POS devuelve SUS claves y SOLO las suyas.
 */
test('test_el_area_de_la_caja_devuelve_sus_claves_y_solo_las_suyas', function () {

    $respuesta = $this->get('/i18n/es/pos');

    $respuesta->assertOk();

    $bundle = $respuesta->json();

    // 1. Las claves del area, con el texto del idioma pedido.
    expect($bundle)->toHaveKey('pos.cart.title')
        ->and($bundle['pos.cart.title'])->toBe('Carrito');

    // 2. Y SOLO las del area: el area de `pos` no trae las de `sales`, y el
    //    `common` tampoco (el `common` viaja en la prop compartida).
    foreach (array_keys($bundle) as $clave) {
        expect(str_starts_with($clave, 'pos.'))->toBeTrue('El area de pos trae la clave "'.$clave.'" de otro area.');
    }
});

/**
 * El area se PIDE por el idioma, y el idioma que no existe no se sirve.
 */
test('test_un_area_de_un_idioma_que_no_existe_no_se_sirve', function () {

    // 1. El idioma que no esta en el catalogo de idiomas: un 404, y no una
    //    pagina vacia.
    $this->get('/i18n/xx/pos')->assertNotFound();

    // 2. Y el area que no existe: tambien un 404.
    $this->get('/i18n/es/inventada')->assertNotFound();
});

/**
 * El area VIAJA CON CACHE: el navegador la pide una vez y la reutiliza.
 */
test('test_el_area_del_catalogo_viaja_con_cache_y_con_un_etag', function () {

    $respuesta = $this->get('/i18n/es/pos');

    $respuesta->assertOk();

    // 1. La CACHE: el navegador guarda el area y no la vuelve a pedir.
    expect($respuesta->headers->get('Cache-Control'))->toContain('max-age=')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('public');

    // 2. Y el ETAG: con el mismo `If-None-Match`, el servidor responde 304 y
    //    no manda un solo byte del catalogo.
    $etag = $respuesta->headers->get('ETag');

    expect($etag)->not->toBeNull();

    $this->withHeaders(['If-None-Match' => (string) $etag])
        ->get('/i18n/es/pos')
        ->assertStatus(304);
});

/**
 * La prop compartida NO lleva NINGUN copy.
 *
 * REGLA que fija: *el copy no viaja en la prop compartida*. Ni el `common` ni
 * ninguna otra area: la prop lleva el IDIOMA (que es lo que dice que area hay
 * que pedir) y nada mas. El copy viaja por areas, en recursos aparte que el
 * navegador pide una vez y reutiliza.
 *
 * Y POR QUE: el `common` viaja en CADA pagina, y la prop compartida se
 * ESCRIBE DENTRO del HTML (cada comilla son seis bytes). Medido: eran 2 465
 * bytes con gzip en la pagina del mostrador, y el `common` son 243 claves
 * (7 720 bytes de JSON) que se pagan en cada pantalla aunque la pantalla no
 * las use.
 *
 * Y LA CONSECUENCIA en el navegador: el area se pide ANTES de pintar, y por
 * eso el copy no puede aparecer como clave ni un instante.
 */
test('test_la_propiedad_compartida_no_lleva_ningun_copy', function () {

    $respuesta = $this->get('/');

    $respuesta->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('i18n.locale', 'en')
            // Y el copy NO esta: ni el `common` ni ninguna otra area.
            ->missing('i18n.translations')
            ->etc());
});

/**
 * El `common` se sirve como un AREA MAS: por su recurso, con cache.
 *
 * REGLA que fija: *el `common` es un area como cualquier otra*. Se pide por
 * `GET /i18n/{locale}/common`, con su `ETag` y su `Cache-Control`, y el
 * navegador lo guarda como cualquier otro: la segunda visita a una pantalla no
 * vuelve a pagar el copy.
 *
 * Y NO LLEVA EL MAPA DE AREAS en la prop: el navegador lo lleva en su propio
 * codigo (los assets se cachean como los de JavaScript), y el mapa no tiene que
 * viajar en cada pagina.
 */
test('test_el_common_se_sirve_como_un_area_mas_y_con_cache', function () {

    $respuesta = $this->get('/i18n/es/common');

    $respuesta->assertOk();

    $bundle = $respuesta->json();

    // 1. El area tiene SUS claves, y SOLO las suyas.
    expect($bundle)->not->toBeEmpty()
        ->and($bundle)->toHaveKey('common.cancel');

    foreach (array_keys($bundle) as $clave) {
        expect((string) $clave)->toStartWith('common.');
    }

    // 2. Y viaja CON CACHE, como cualquier area: el navegador la pide una vez.
    expect($respuesta->headers->get('Cache-Control'))->toContain('max-age=')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('public')
        ->and($respuesta->headers->get('ETag'))->not->toBeNull();
});

/**
 * El motor resuelve el area de una clave: el area es el PREFIJO, y no hay
 * que inventar un esquema nuevo.
 */
test('test_el_motor_resuelve_el_area_de_una_clave_por_su_prefijo', function () {

    $catalogo = app(TranslationCatalog::class);

    // 1. Las areas que existen son las que el catalogo declara.
    expect($catalogo->areas('en'))->toContain('common', 'pos', 'sales', 'fiscal', 'domain');

    // 2. Y el area de una clave es su prefijo.
    expect($catalogo->areaDe('pos.cart.title'))->toBe('pos')
        ->and($catalogo->areaDe('common.cancel'))->toBe('common');
});
