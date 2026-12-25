<?php

use App\Domain\Catalog\TaxonomyCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CatalogFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Support\MenuScanner;

/**
 * F3-65-c — LA PANTALLA de las taxonomias: el cliente administra las cuatro.
 *
 * REGLA que fija: *las cuatro taxonomias se administran en UNA pantalla, con
 * PESTANAS, y el estado de cada maestro se ve*.
 *
 * Y POR QUE UNA SOLA PANTALLA: las cuatro taxonomías son **la misma cosa con
 * distinto nombre** (lo dice el dominio: `TaxonomyCatalog::TAXONOMIAS`). Cuatro
 * pantallas serían cuatro copias de la misma pantalla y cuatro entradas de menú
 * para el mismo acto. Las pestañas son de categorías, marcas, unidades y cajas.
 *
 * Y EL ESTADO SE VE: un maestro **apagado** sigue en la pantalla, con su
 * etiqueta de apagado, porque el estado es lo que hay que ver para saber si el
 * negocio lo ofrece (y apagar NO es borrar: la fila se queda, ADR-0004).
 *
 * Y LA PANTALLA ES DISTINTA DEL CATALOGO DE PRODUCTOS: `/catalogos` (los
 * maestros) y `/catalogo` (los productos) son dos puertas, con dos permisos.
 */ beforeEach(function () {
    $this->escenario = CatalogFixture::escenario();

    PermissionFixture::catalogo();
});

/**
 * La persona con los permisos que se le pasan.
 *
 * Y EL ROL se nombra con un contador: dos personas con los mismos permisos en
 * el mismo test son dos roles distintos (el slug es unico).
 */
function pantalla_persona(array $permisos): User
{
    static $contador = 0;

    $contador++;

    $escenario = CatalogFixture::escenario();

    $rol = PermissionFixture::rol('pantalla_'.$contador.'_'.substr(md5(implode(',', $permisos)), 0, 6), $permisos);

    return PermissionFixture::usuario($rol, (int) $escenario['store_id']);
}

/**
 * LA PANTALLA existe, y enseña las CUATRO taxonomías con sus maestros.
 */
test('test_la_pantalla_de_las_taxonomias_muestra_las_cuatro_con_su_estado', function () {
    $persona = pantalla_persona(['taxonomy.read']);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $catalogo->create('brand', 'INCA-KOLA', 'Inca Kola');

    test()->actingAs($persona)
        ->get('/catalogos')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('taxonomies/index')
            ->has('taxonomies', 4)
            ->where('taxonomies.0.key', 'category')
            ->where('taxonomies.1.key', 'brand')
            ->where('taxonomies.2.key', 'unit')
            ->where('taxonomies.3.key', 'box')
            ->etc());
});

/**
 * Y LOS MAESTROS APAGADOS SE VEN: un maestro apagado que no sale en la
 * pantalla es un maestro que no existe a ojos de quien administra.
 */
test('test_la_pantalla_de_las_taxonomias_ensena_los_maestros_apagados', function () {
    $persona = pantalla_persona(['taxonomy.read']);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $apagado = $catalogo->create('unit', 'PIEZA', 'Pieza');

    $catalogo->deactivate('unit', $apagado);

    test()->actingAs($persona)
        ->get('/catalogos')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('taxonomies/index')
            // Las unidades son la TERCERA pestana, y su maestro apagado sigue
            // en la lista, con su estado.
            ->where('taxonomies.2.key', 'unit')
            ->has('taxonomies.2.masters', 1)
            ->where('taxonomies.2.masters.0.id', $apagado)
            ->where('taxonomies.2.masters.0.is_active', false)
            ->etc());
});

/**
 * Y SOLO LA CATEGORIA TIENE PADRE: el arbol de categorias es lo que el legacy
 * tenia, y las otras tres taxonomias no cuelgan de nadie.
 */
test('test_solo_las_categorias_de_la_pantalla_tienen_padre', function () {
    $persona = pantalla_persona(['taxonomy.read']);

    test()->actingAs($persona)
        ->get('/catalogos')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('taxonomies/index')
            ->where('taxonomies.0.has_parent', true)
            ->where('taxonomies.1.has_parent', false)
            ->where('taxonomies.2.has_parent', false)
            ->where('taxonomies.3.has_parent', false)
            ->etc());
});

/**
 * LA PANTALLA EXIGE SU PERMISO: sin `taxonomy.read` no se abre, y el permiso
 * del catálogo de PRODUCTOS no la abre.
 */
test('test_la_pantalla_de_las_taxonomias_exige_su_permiso', function () {
    $sinNada = pantalla_persona([]);

    $conCatalogo = pantalla_persona(['catalog.read']);

    test()->actingAs($sinNada)->get('/catalogos')->assertStatus(403);
    test()->actingAs($conCatalogo)->get('/catalogos')->assertStatus(403);

    // Y la puerta del catálogo de PRODUCTOS es otra: la de los productos sigue
    // donde estaba.
    test()->actingAs(pantalla_persona(['catalog.read']))->get('/catalogo')->assertOk();
});

/**
 * LA PANTALLA ESTA EN EL MENU: la entrada nombra su ruta (no una URL escrita
 * a mano) y pide el MISMO permiso que la protege.
 */
test('test_el_menu_lateral_tiene_la_entrada_de_las_taxonomias', function () {
    $entrada = collect(MenuScanner::entradas())->firstWhere('ruta', 'catalogos.index');

    expect($entrada)->not->toBeNull('La pantalla de las taxonomias no tiene entrada en el menu.')
        ->and($entrada['url'])->toBe("route('catalogos.index')")
        ->and($entrada['permiso'])->toBe('taxonomy.read');
});
