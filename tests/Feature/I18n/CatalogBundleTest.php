<?php

use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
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
    $this->seed(LanguageCatalogSeeder::class);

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
    $this->seed(LanguageCatalogSeeder::class);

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
    $this->seed(LanguageCatalogSeeder::class);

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
 * La prop compartida lleva el `common.*` y SOLO el `common.*`.
 *
 * Y NO LLEVA EL MAPA DE AREAS: el navegador lo lleva en su propio codigo
 * (los assets se cachean como los de JavaScript), y el mapa no tiene que
 * viajar en cada pagina.
 */
test('test_la_propiedad_compartida_lleva_el_common_y_solo_el_common', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $respuesta = $this->get('/');

    $respuesta->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('i18n.locale', 'en')
            ->where('i18n.translations', function ($traducciones): bool {
                // La prop llega como COLECCION (es lo que entrega la
                // comprobacion de Inertia), no como array.
                $claves = is_array($traducciones)
                    ? array_keys($traducciones)
                    : $traducciones->keys()->all();

                if ($claves === []) {
                    return false;
                }

                foreach ($claves as $clave) {
                    if (! str_starts_with((string) $clave, 'common.')) {
                        return false;
                    }
                }

                return true;
            })
            ->etc());
});

/**
 * El motor resuelve el area de una clave: el area es el PREFIJO, y no hay
 * que inventar un esquema nuevo.
 */
test('test_el_motor_resuelve_el_area_de_una_clave_por_su_prefijo', function () {
    $this->seed(LanguageCatalogSeeder::class);

    $catalogo = app(TranslationCatalog::class);

    // 1. Las areas que existen son las que el catalogo declara.
    expect($catalogo->areas('en'))->toContain('common', 'pos', 'sales', 'fiscal', 'domain');

    // 2. Y el area de una clave es su prefijo.
    expect($catalogo->areaDe('pos.cart.title'))->toBe('pos')
        ->and($catalogo->areaDe('common.cancel'))->toBe('common');
});
