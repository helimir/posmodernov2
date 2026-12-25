<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Catalog\TaxonomyCatalog;
use App\Domain\Exceptions\DomainErrorCode;
use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CatalogFixture;
use Tests\Fixtures\PermissionFixture;

/**
 * F3-65-b — LA PUERTA de las taxonomias: el cliente administra el catalogo
 * maestro desde la aplicacion.
 *
 * REGLA que fija: *las taxonomias tienen su PROPIA puerta, con su PROPIO
 * permiso, y cada escritura deja CONSTANCIA*.
 *
 * Y POR QUE NO SIRVE `catalog.read`: el `catalog.read` es el CRUD de
 * PRODUCTOS (su ficha, su precio y su categoria), y el catalogo MAESTRO (las
 * categorias, las marcas, las unidades y las cajas) es otra cosa: cuatro
 * selectores que se administraban por SQL. Ver el catalogo de productos NO da
 * el catalogo maestro, y ver el catalogo maestro NO da el catalogo de
 * productos: son dos puertas, y por eso dos permisos.
 *
 * Y POR QUE EL ALTA TIENE PERMISO PROPIO: *instalar un maestro no es
 * supervisarlo*, el mismo criterio con el que la F3-71-a separo `user.create`
 * de `user.update` y la F3-71-b separo `store.create` de `store.update`.
 *
 * Y LA CONSTANCIA: cada escritura (alta, edicion, apagado y encendido) deja su
 * fila en `audit_logs`, con QUIEN la hizo. Un cambio de administracion que no
 * se puede revisar no es un cambio administrable.
 *
 * Y LO QUE NO SE ESCRIBE: un maestro en uso NO SE BORRA, SE APAGA (ADR-0004).
 * La fila se queda con su historia y deja de ofrecerse; encenderla lo vuelve
 * a ofrecer.
 */

/**
 * El ALTA de un maestro: su codigo (la clave natural) y su nombre.
 *
 * Y LA PUERTA ES DE LAS TAXONOMIAS: el permiso es `taxonomy.create`, y el
 * maestro nace ACTIVO (apagarlo es una decision posterior y explicita).
 */
test('test_dar_de_alta_un_maestro_lo_hace_la_puerta_de_las_taxonomias', function () {
    $persona = persona_con_permisos(['taxonomy.create']);

    $respuesta = test()->actingAs($persona)
        ->postJson('/api/catalogos/category', [
            'code' => 'ALIMENTOS',
            'name' => 'Alimentos',
        ]);

    $respuesta->assertStatus(201)->assertJsonStructure(['id', 'code', 'name', 'is_active']);

    expect((string) $respuesta->json('code'))->toBe('ALIMENTOS')
        ->and((string) $respuesta->json('name'))->toBe('Alimentos')
        ->and($respuesta->json('is_active'))->toBeTrue();

    $fila = DB::table('categories')->where('code', 'ALIMENTOS')->first();

    expect($fila)->not->toBeNull('La categoria no se dio de alta.')
        ->and((bool) $fila->is_active)->toBeTrue();
});

/**
 * LAS CUATRO TAXONOMIAS se administran por la MISMA puerta: son la misma cosa
 * con distinto nombre (lo dice el dominio), y por eso no hay cuatro puertas.
 */
test('test_las_cuatro_taxonomias_se_administran_por_la_misma_puerta', function () {
    $persona = persona_con_permisos([
        'taxonomy.create',
        'taxonomy.read',
    ]);

    $taxonomias = [
        'category' => ['categories', 'ALIMENTOS'],
        'brand' => ['brands', 'INCA-KOLA'],
        'unit' => ['units', 'PIEZA'],
        'box' => ['boxes', 'CAJA-12'],
    ];

    foreach ($taxonomias as $taxonomia => [$tabla, $codigo]) {
        test()->actingAs($persona)
            ->postJson('/api/catalogos/'.$taxonomia, [
                'code' => $codigo,
                'name' => 'Maestro de '.$taxonomia,
            ])
            ->assertStatus(201);

        expect(DB::table($tabla)->where('code', $codigo)->first())->not->toBeNull(
            'El maestro de '.$taxonomia.' no se dio de alta.'
        );
    }
});

/**
 * VER los maestros exige SU permiso, y no el del catalogo de productos.
 *
 * Y LAS DOS PUERTAS NO SE CONFUNDEN: `catalog.read` (productos) NO abre la
 * puerta de los maestros, y `taxonomy.read` NO abre el catalogo de productos.
 */
test('test_la_puerta_de_las_taxonomias_no_es_la_del_catalogo_de_productos', function () {
    $conCatalogo = persona_con_permisos([Permission::CatalogRead->value]);

    $conTaxonomias = persona_con_permisos(['taxonomy.read']);

    // 1. El `catalog.read` NO abre la puerta de los maestros.
    test()->actingAs($conCatalogo)
        ->getJson('/api/catalogos/category')
        ->assertStatus(403);

    // 2. Y el `taxonomy.read` NO abre el catalogo de productos.
    test()->actingAs($conTaxonomias)
        ->getJson('/catalogo')
        ->assertStatus(403);

    // 3. Y con SU permiso, la puerta de los maestros se abre.
    test()->actingAs($conTaxonomias)
        ->getJson('/api/catalogos/category')
        ->assertStatus(200);
});

/**
 * INSTALAR un maestro es un acto propio: el permiso de VER no basta para
 * DARLO DE ALTA, y el de VER tampoco da el de SUPERVISARLO.
 */
test('test_instalar_un_maestro_exige_su_permiso_y_no_el_de_verlos', function () {
    $soloVe = persona_con_permisos(['taxonomy.read']);

    $soloActualiza = persona_con_permisos(['taxonomy.update']);

    // 1. Ver NO es instalar.
    test()->actingAs($soloVe)
        ->postJson('/api/catalogos/category', ['code' => 'ALIMENTOS', 'name' => 'Alimentos'])
        ->assertStatus(403);

    // 2. Y supervisar NO es instalar.
    test()->actingAs($soloActualiza)
        ->postJson('/api/catalogos/category', ['code' => 'ALIMENTOS', 'name' => 'Alimentos'])
        ->assertStatus(403);

    expect(DB::table('categories')->where('code', 'ALIMENTOS')->first())->toBeNull();
});

/**
 * La LISTA de los maestros: los de una taxonomia, con su ESTADO (activo o
 * apagado), porque el estado es lo que hay que ver para saber si el negocio
 * lo ofrece.
 */
test('test_la_lista_de_los_maestros_dice_cual_esta_apagado', function () {
    $persona = persona_con_permisos(['taxonomy.read']);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $activo = $catalogo->create('brand', 'INCA-KOLA', 'Inca Kola');

    $apagado = $catalogo->create('brand', 'PEPSI', 'Pepsi');

    $catalogo->deactivate('brand', $apagado);

    $respuesta = test()->actingAs($persona)->getJson('/api/catalogos/brand');

    $respuesta->assertStatus(200);

    $maestros = collect($respuesta->json('masters'));

    expect($maestros)->toHaveCount(2)
        ->and($maestros->firstWhere('id', $activo)['is_active'])->toBeTrue()
        ->and($maestros->firstWhere('id', $apagado)['is_active'])->toBeFalse();
});

/**
 * APAGAR un maestro: la fila se QUEDA (con su historia) y deja de ofrecerse.
 *
 * Y NO SE BORRA: en el v2 no se borran hechos (ADR-0004).
 */
test('test_apagar_un_maestro_lo_deja_apagado_y_no_borrado', function () {
    $persona = persona_con_permisos([
        'taxonomy.create',
        'taxonomy.update',
    ]);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $id = $catalogo->create('unit', 'PIEZA', 'Pieza');

    test()->actingAs($persona)
        ->postJson('/api/catalogos/unit/'.$id.'/desactivar')
        ->assertStatus(200);

    $fila = DB::table('units')->where('id', $id)->first();

    expect($fila)->not->toBeNull('El maestro se borro: en el v2 no se borran hechos.')
        ->and((bool) $fila->is_active)->toBeFalse();

    // Y ya no se ofrece: el que lo ofrece es el dominio.
    expect($catalogo->all('unit'))->toBe([])
        ->and($catalogo->all('unit', true))->toHaveCount(1);
});

/**
 * ENCENDER un maestro apagado: apagar no es borrar, y encender lo deja otra
 * vez en lo que estaba.
 */
test('test_un_maestro_apagado_se_vuelve_a_encender_desde_la_puerta', function () {
    $persona = persona_con_permisos(['taxonomy.update']);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $id = $catalogo->create('box', 'CAJA-12', 'Caja de 12');

    $catalogo->deactivate('box', $id);

    test()->actingAs($persona)
        ->postJson('/api/catalogos/box/'.$id.'/encender')
        ->assertStatus(200);

    expect((bool) DB::table('boxes')->where('id', $id)->value('is_active'))->toBeTrue()
        ->and($catalogo->all('box'))->toHaveCount(1);
});

/**
 * La EDICION cambia el NOMBRE (y el PADRE de una categoria), y NO el codigo:
 * el codigo es la clave natural y se escribe en el alta.
 */
test('test_la_edicion_de_un_maestro_no_mueve_su_codigo', function () {
    $persona = persona_con_permisos(['taxonomy.update']);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $id = $catalogo->create('category', 'ALIMENTOS', 'Alimentos');

    test()->actingAs($persona)
        ->putJson('/api/catalogos/category/'.$id, ['name' => 'Alimentos y bebidas'])
        ->assertStatus(200);

    $fila = DB::table('categories')->where('id', $id)->first();

    expect((string) $fila->name)->toBe('Alimentos y bebidas')
        ->and((string) $fila->code)->toBe('ALIMENTOS');
});

/**
 * CADA ESCRITURA DEJA CONSTANCIA: el alta, la edicion, el apagado y el
 * encendido dejan su fila en la auditoria, con quien los hizo.
 */
test('test_cada_escritura_de_las_taxonomias_deja_constancia_en_la_auditoria', function () {
    $persona = persona_con_permisos([
        'taxonomy.create',
        'taxonomy.update',
    ]);

    $catalogo = new TaxonomyCatalog(DB::connection());

    $alta = test()->actingAs($persona)
        ->postJson('/api/catalogos/category', ['code' => 'ALIMENTOS', 'name' => 'Alimentos'])
        ->assertStatus(201);

    $id = (int) $alta->json('id');

    test()->actingAs($persona)->putJson('/api/catalogos/category/'.$id, ['name' => 'Alimentos y bebidas']);
    test()->actingAs($persona)->postJson('/api/catalogos/category/'.$id.'/desactivar');
    test()->actingAs($persona)->postJson('/api/catalogos/category/'.$id.'/encender');

    $acciones = ['taxonomy.created', 'taxonomy.renamed', 'taxonomy.deactivated', 'taxonomy.activated'];

    foreach ($acciones as $accion) {
        $fila = DB::table('audit_logs')->where('action', $accion)->first();

        expect($fila)->not->toBeNull('La escritura '.$accion.' no dejo constancia.')
            ->and((string) $fila->entity_type)->toBe('category')
            ->and((int) $fila->entity_id)->toBe($id)
            ->and((int) $fila->user_id)->toBe((int) $persona->id);
    }
});

/**
 * LA AUDITORIA DE UN MAESTRO NO ES DE UNA TIENDA: los maestros son GLOBALES
 * (los comparten todas las tiendas del negocio), y por eso su fila no lleva
 * tienda.
 *
 * Y EL MAESTRO SE VE DESDE CUALQUIER TIENDA: es global.
 */
test('test_los_maestros_son_globales_y_no_de_una_tienda', function () {
    $persona = persona_con_permisos([
        'taxonomy.create',
        'taxonomy.read',
    ]);

    $otraTienda = CatalogFixture::tienda('Tienda del norte', 'NORTE');

    test()->actingAs($persona)
        ->postJson('/api/catalogos/brand', ['code' => 'INCA-KOLA', 'name' => 'Inca Kola'])
        ->assertStatus(201);

    // La fila de la auditoria NO lleva tienda: el maestro no es de ninguna.
    $fila = DB::table('audit_logs')->where('action', 'taxonomy.created')->first();

    expect($fila)->not->toBeNull()
        ->and($fila->store_id)->toBeNull();

    // Y el maestro se ve DESDE la otra tienda: es global.
    $enLaOtra = persona_con_permisos(['taxonomy.read'], (int) $otraTienda->id);

    $respuesta = test()->actingAs($enLaOtra)->getJson('/api/catalogos/brand');

    $respuesta->assertStatus(200);

    expect(collect($respuesta->json('masters'))->pluck('code'))->toContain('INCA-KOLA');
});

/**
 * UN MAESTRO QUE NO EXISTE se rechaza con el motivo del CATALOGO (no con el
 * codigo en crudo): el `errorMsg` es el texto que la persona lee.
 */
test('test_un_maestro_inexistente_se_rechaza_con_el_motivo_del_catalogo', function () {
    $persona = persona_con_permisos(['taxonomy.update']);

    $respuesta = test()->actingAs($persona)
        ->postJson('/api/catalogos/category/999999/desactivar');

    $respuesta->assertStatus(422)->assertJsonStructure(['errorMsg']);

    $esperado = app(TranslationCatalog::class)->translateCode(DomainErrorCode::CATALOG_MASTER_NOT_FOUND, ['id' => 999999]);

    expect((string) $respuesta->json('errorMsg'))->toBe($esperado)
        ->and((string) $respuesta->json('errorMsg'))->not->toBe('domain.catalog.maestro_inexistente');
});

/**
 * UN CODIGO REPETIDO se rechaza con el motivo del catalogo, y NO SE ESCRIBE
 * una segunda fila: el codigo es la clave natural.
 */
test('test_el_codigo_repetido_se_rechaza_y_no_se_escribe_una_segunda_fila', function () {
    $persona = persona_con_permisos(['taxonomy.create']);

    test()->actingAs($persona)
        ->postJson('/api/catalogos/brand', ['code' => 'INCA-KOLA', 'name' => 'Inca Kola'])
        ->assertStatus(201);

    $respuesta = test()->actingAs($persona)
        ->postJson('/api/catalogos/brand', ['code' => 'inca-kola', 'name' => 'Inca Kola otra vez']);

    $respuesta->assertStatus(422)->assertJsonStructure(['errorMsg']);

    expect((string) $respuesta->json('errorMsg'))->not->toBe('domain.catalog.codigo_duplicado')
        ->and(DB::table('brands')->where('code', 'INCA-KOLA')->count())->toBe(1);
});

/**
 * UNA TAXONOMIA QUE NO EXISTE no llega a la consulta: la ruta la acota a las
 * cuatro, y una peticion con otra es un 404.
 */
test('test_la_puerta_no_admite_una_taxonomia_desconocida', function () {
    $persona = persona_con_permisos(['taxonomy.read']);

    test()->actingAs($persona)
        ->getJson('/api/catalogos/impuesto')
        ->assertStatus(404);
});

/**
 * Una PERSONA con los permisos que se le pasan (y su ambito de tienda).
 */
function persona_con_permisos(array $permisos, ?int $storeId = null): User
{
    $escenario = CatalogFixture::escenario();

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('persona_'.substr(md5(implode(',', $permisos)), 0, 8), $permisos);

    return PermissionFixture::usuario($rol, $storeId ?? (int) $escenario['store_id']);
}
