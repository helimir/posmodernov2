<?php

use App\Domain\Catalog\TaxonomyCatalog;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CatalogFixture;

/**
 * F3-65-a1 — EL CATALOGO MAESTRO: las taxonomias del negocio.
 *
 * REGLA que fija: *un maestro del catalogo se da de alta, se edita y se
 * apaga; no se borra*. Un maestro que se usa (una categoria con productos, una
 * marca con productos) es un HECHO, y el v2 no borra hechos (ADR-0004): lo
 * apaga. Apagado deja de ofrecerse, encendido lo vuelve a ofrecer, y la fila
 * NO se destruye: los productos que la apuntan siguen apuntando a ella.
 *
 * Y LAS CUATRO TAXONOMIAS (categorias, marcas, unidades y cajas) son la MISMA
 * cosa con distinto nombre: el codigo es la clave natural, el nombre no puede
 * estar vacio, y se apagan y se encienden igual. Por eso viven en un dominio
 * y no en cuatro: cuatro copias de las reglas son cuatro reglas que se
 * quedan atras.
 *
 * Y EL CODIGO NO SE EDITA: se escribe en el alta y es la clave natural. Un
 * codigo que cambia es un codigo nuevo, y el corte con el legacy busca por
 * codigo.
 *
 * Y LA CATEGORIA TIENE PADRE y las demas no: el padre tiene que EXISTIR y no
 * puede ser un descendiente de la propia categoria (un arbol con un ciclo no
 * se puede dibujar).
 */

/**
 * El ALTA de una categoria: su codigo (la clave natural) y su nombre. Y la
 * fila nace ACTIVA.
 */
test('test_una_categoria_se_da_de_alta_con_su_codigo_y_su_nombre', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $id = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');

    $fila = DB::table('categories')->where('id', $id)->first();

    expect($fila)->not->toBeNull('La categoria no se dio de alta.')
        ->and((string) $fila->code)->toBe('ALIMENTOS')
        ->and((string) $fila->name)->toBe('Alimentos')
        // Y nace ACTIVA: un maestro nuevo se ofrece.
        ->and((bool) $fila->is_active)->toBeTrue()
        ->and($fila->parent_id)->toBeNull();
});

/**
 * El codigo es la clave natural: dos categorias con el mismo codigo son la
 * misma categoria (aunque una este en mayusculas y la otra no), y el error lo
 * dice el DOMINIO, con SUS palabras, y no PostgreSQL con las suyas.
 */
test('test_el_codigo_es_la_clave_natural_y_no_se_repite', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $catalogo->create('category', 'ALIMENTOS', 'Alimentos');

    $fallo = null;

    try {
        $catalogo->create('category', 'alimentos', 'Alimentos otra vez');
    } catch (Throwable $e) {
        $fallo = $e;
    }

    expect($fallo)->toBeInstanceOf(RuntimeException::class)
        // Y NO es el error de PostgreSQL: el dominio lo dice con sus palabras.
        ->and($fallo)->not->toBeInstanceOf(QueryException::class)
        ->and($fallo->getMessage())->toContain('domain.catalog.codigo_duplicado');

    // Y NO se duplico.
    expect(DB::table('categories')->count())->toBe(1);
});

/**
 * Un maestro en uso NO SE BORRA: SE APAGA. La fila se queda (su historia se
 * queda) y deja de ofrecerse.
 */
test('test_un_maestro_se_apaga_y_no_se_borra', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $id = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');

    $catalogo->deactivate('category', $id);

    $fila = DB::table('categories')->where('id', $id)->first();

    // La fila SIGUE ahi: un maestro apagado conserva su historia.
    expect($fila)->not->toBeNull('El maestro se borro: en el v2 no se borran hechos.')
        ->and((bool) $fila->is_active)->toBeFalse();

    // Y ya no se ofrece: el que lo ofrece es el dominio.
    expect($catalogo->all('category'))->toBe([])
        ->and($catalogo->all('category', true))->toHaveCount(1);
});

/**
 * Un maestro apagado se vuelve a ENCENDER: apagar no es borrar.
 */
test('test_un_maestro_apagado_se_vuelve_a_encender', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $id = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');

    $catalogo->deactivate('category', $id);
    $catalogo->activate('category', $id);

    expect((bool) DB::table('categories')->where('id', $id)->value('is_active'))->toBeTrue()
        ->and($catalogo->all('category'))->toHaveCount(1);
});

/**
 * La EDICION cambia el NOMBRE (y el PADRE de una categoria), y NO el codigo:
 * el codigo es la clave natural y se escribe en el alta.
 */
test('test_un_maestro_se_edita_en_su_nombre_y_su_codigo_no_se_cambia', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $padre = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');
    $hijo = $catalogo->create('category', 'BEBIDAS', 'Bebidas', $padre);

    $catalogo->rename('category', $hijo, 'Bebidas y refrescos', $padre);

    $fila = DB::table('categories')->where('id', $hijo)->first();

    expect((string) $fila->name)->toBe('Bebidas y refrescos')
        // El CODIGO no se toca: es la clave natural.
        ->and((string) $fila->code)->toBe('BEBIDAS')
        ->and((int) $fila->parent_id)->toBe($padre);
});

/**
 * El ARBOL de categorias no tiene CICLOS: el padre no puede ser la propia
 * categoria, ni un descendiente suyo.
 */
test('test_una_categoria_no_puede_ser_una_descendiente_de_si_misma', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $padre = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');
    $hijo = $catalogo->create('category', 'BEBIDAS', 'Bebidas', $padre);

    // El padre no puede ser su propio hijo.
    expect(fn () => $catalogo->rename('category', $padre, 'Alimentos', $hijo))
        ->toThrow(DomainException::class, 'domain.catalog.padre_ciclo');

    // Y una categoria no puede ser su propio padre.
    expect(fn () => $catalogo->rename('category', $hijo, 'Bebidas', $hijo))
        ->toThrow(DomainException::class, 'domain.catalog.padre_ciclo');
});

/**
 * LAS OTRAS TRES taxonomias (marcas, unidades y cajas) se administran igual:
 * el codigo es la clave natural, y se apagan y se encienden.
 */
test('test_las_marcas_las_unidades_y_las_cajas_se_administran_igual_que_las_categorias', function () {
    $catalogo = new TaxonomyCatalog(DB::connection());

    $marca = $catalogo->create('brand', 'INCA-KOLA', 'Inca Kola');
    $unidad = $catalogo->create('unit', 'PIEZA', 'Pieza');
    $caja = $catalogo->create('box', 'CAJA-12', 'Caja de 12');

    expect((string) DB::table('brands')->where('id', $marca)->value('code'))->toBe('INCA-KOLA')
        ->and((string) DB::table('units')->where('id', $unidad)->value('name'))->toBe('Pieza')
        ->and((string) DB::table('boxes')->where('id', $caja)->value('name'))->toBe('Caja de 12');

    // Y se apagan: un maestro se apaga, no se borra.
    $catalogo->deactivate('brand', $marca);

    expect($catalogo->all('brand'))->toBe([])
        ->and(DB::table('brands')->where('id', $marca)->first())->not->toBeNull();
});

/**
 * Y EL PRODUCTO DEJA DE OFRECER un maestro apagado: un selector que ofrece
 * una categoria apagada es una trampa (la persona elige algo que el negocio
 * ya no ofrece).
 */
test('test_el_producto_deja_de_ofrecer_una_categoria_apagada', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxonomyCatalog(DB::connection());
    $id = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');

    $catalogo->deactivate('category', $id);

    $this->actingAs($usuario)
        ->get('/catalogo/nuevo')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('catalog/form')
            ->has('categories', 0)
            ->etc());
});
