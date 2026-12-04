<?php

use Tests\Support\CatalogAreaScanner;

/**
 * F3-25 — D4: el CATALOGO se parte por areas, y cada pantalla DECLARA las suyas.
 *
 * REGLA que fija: *el area de una clave es su prefijo, y la pantalla que usa
 * esa clave DECLARA el area*. El navegador pide el area que la pantalla
 * declara, y si la pantalla usa un area que no ha declarado, la clave no
 * llega: la persona ve `cash.day.title` en vez del texto, y la suite sigue en
 * VERDE.
 *
 * EL PROBLEMA que esta regla cierra: el catalogo se pidio por areas para que
 * el copy no pagara en cada pagina (medido: era el 88 % del peso con gzip de
 * la pagina del mostrador). Pero una particion sin declaracion es una
 * particion a medias: el area que falta es una pantalla que enseña claves.
 *
 * Y LA DECLARACION esta en UN sitio (`resources/js/lib/i18n-areas.json`), que
 * lo leen el navegador y este escaner: no hay dos verdades.
 *
 * Y EL ESCANER NO ES VACIO: mira el mapa Y las pantallas, y ademas mira las
 * areas que usa cada pantalla, con los archivos que importa (un componente con
 * copy de otro area pertenece a la pantalla que lo usa).
 */
test('test_cada_pantalla_declara_las_areas_del_catalogo_que_usa', function () {
    $hallazgos = CatalogAreaScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(CatalogAreaScanner::mensajeDeFallo($hallazgos));
});

/**
 * Y EL ESCANER ESCUCHA: ve las areas de una pantalla, y ve las de los
 * componentes que esa pantalla importa.
 *
 * Sin esta prueba, un escaner que no escanea pasaria en verde, y el
 * guardiano que no mira no vigila nada.
 */
test('test_el_escaner_de_areas_ve_las_areas_de_la_pantalla_y_de_sus_componentes', function () {
    // 1. La pantalla de la caja usa el area `pos`.
    expect(CatalogAreaScanner::areasDe('pos/index'))->toContain('pos');

    // 2. Y la de los reportes usa `reports`, que llega por el componente
    //    `report-shell` (no por la pagina): el area de un componente es el
    //    area de la pantalla que lo usa.
    expect(CatalogAreaScanner::areasDe('reports/sales'))->toContain('reports');

    // 3. Y el `common` es el area de todas las pantallas: viaja en la prop
    //    compartida y no hay que declararlo.
    expect(CatalogAreaScanner::areasDe('pos/index'))->toContain('common');
});
