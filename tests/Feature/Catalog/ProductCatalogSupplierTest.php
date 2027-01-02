<?php

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CatalogFixture;

/**
 * El PROVEEDOR POR DEFECTO del producto: el selector de la ficha.
 *
 * Reglas que fija:
 *
 *  - el proveedor es OPCIONAL: el campo nace VACIO y un producto puede
 *    guardarse SIN proveedor;
 *  - el SELECTOR ofrece los proveedores que tienen ficha en la TIENDA ACTIVA
 *    (`supplier_stores` activa, en una tienda abierta): el proveedor que no
 *    esta en la tienda no es un proveedor de esta tienda;
 *  - el ALTA y la EDICION escriben `products.supplier_id` con lo elegido, y un
 *    campo VACIO lo LIMPIA: no deja el valor viejo;
 *  - la FICHA muestra el proveedor ACTUAL del producto;
 *  - un `supplier_id` que NO existe no se acepta: es un 422 con su motivo.
 *
 * Y POR QUE ESTE FICHERO APARTE: el proveedor por defecto es una CAPA (la de
 * la pantalla), y su regla es la de esa capa. La del maestro de productos es
 * otra, y vive en `ProductCatalogTest`.
 */

/**
 * Un PROVEEDOR, con su ficha en una tienda o sin ella.
 *
 * @param  int|null  $storeId  La tienda de la ficha; `null`, sin ficha.
 * @param  string  $status  El estado de la ficha: `active` o `inactive`.
 */
function proveedor_del_catalogo(string $nombre, ?int $storeId = null, string $status = 'active', bool $activo = true): int
{
    $supplierId = (int) DB::table('suppliers')->insertGetId([
        'name' => $nombre,
        'email' => null,
        'phone' => null,
        'tax_id' => null,
        'is_active' => $activo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if ($storeId !== null) {
        DB::table('supplier_stores')->insert([
            'supplier_id' => $supplierId,
            'store_id' => $storeId,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => $status,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $supplierId;
}

/**
 * Los DATOS de un alta de producto.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function alta_con_proveedor(array $cambios = []): array
{
    return array_merge([
        'code' => 'CAT-PROV-001',
        'name' => 'Producto con proveedor',
        'type' => 'product',
        'is_active' => true,
        'sell_price' => '25.0000',
        'purchase_price' => '10.0000',
    ], $cambios);
}

/**
 * El SELECTOR ofrece los proveedores que tienen ficha en la TIENDA ACTIVA.
 */
test('test_el_selector_de_proveedores_ofrece_solo_los_que_tienen_ficha_en_la_tienda_activa', function () {
    $escenario = CatalogFixture::escenario();
    $otra = CatalogFixture::tienda('Sucursal Norte', 'NORTE');
    $usuario = CatalogFixture::usuario($escenario['store_id']);

    // El que ESTA en la tienda activa, con su ficha ACTIVA.
    $deLaTienda = proveedor_del_catalogo('Distribuidora Alfa', $escenario['store_id']);

    // El que esta en OTRA tienda: no es un proveedor de esta tienda.
    proveedor_del_catalogo('Distribuidora Beta', $otra->id);

    // El que tiene la ficha APAGADA en esta tienda: no se ofrece.
    proveedor_del_catalogo('Distribuidora Gamma', $escenario['store_id'], 'inactive');

    // Y el que NO tiene ficha en ninguna tienda.
    proveedor_del_catalogo('Distribuidora Delta');

    // Y el que tiene la ficha ACTIVA pero el MAESTRO APAGADO: no se ofrece
    // (es el mismo filtro que el del flujo de compras).
    proveedor_del_catalogo('Distribuidora Epsilon', $escenario['store_id'], 'active', false);

    $this->actingAs($usuario)
        ->get('/catalogo/nuevo')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('catalog/form')
            ->has('suppliers', 1)
            ->where('suppliers.0.id', $deLaTienda)
            ->where('suppliers.0.name', 'Distribuidora Alfa')
            ->etc());
});

/**
 * El ALTA guarda el proveedor por defecto QUE SE ELIGE.
 */
test('test_el_alta_guarda_el_proveedor_por_defecto_que_se_elige', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);
    $proveedor = proveedor_del_catalogo('Distribuidora del centro', $escenario['store_id']);

    $this->actingAs($usuario)
        ->post('/catalogo', alta_con_proveedor(['supplier_id' => $proveedor]))
        ->assertRedirect();

    $producto = Product::query()->where('code', 'CAT-PROV-001')->firstOrFail();

    expect((int) $producto->supplier_id)->toBe($proveedor);
});

/**
 * El proveedor es OPCIONAL: un producto puede guardarse SIN proveedor.
 */
test('test_el_alta_sin_proveedor_por_defecto_deja_el_producto_sin_proveedor', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);

    $this->actingAs($usuario)
        ->post('/catalogo', alta_con_proveedor())
        ->assertRedirect();

    $producto = Product::query()->where('code', 'CAT-PROV-001')->firstOrFail();

    expect($producto->supplier_id)->toBeNull();
});

/**
 * La EDICION cambia el proveedor por defecto del producto.
 */
test('test_la_edicion_cambia_el_proveedor_por_defecto_del_producto', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);
    $primero = proveedor_del_catalogo('Distribuidora Uno', $escenario['store_id']);
    $segundo = proveedor_del_catalogo('Distribuidora Dos', $escenario['store_id']);

    $this->actingAs($usuario)
        ->post('/catalogo', alta_con_proveedor(['supplier_id' => $primero]))
        ->assertRedirect();

    $this->actingAs($usuario)
        ->put('/catalogo/'.Product::query()->where('code', 'CAT-PROV-001')->value('id'), alta_con_proveedor([
            'supplier_id' => $segundo,
        ]))
        ->assertRedirect();

    $producto = Product::query()->where('code', 'CAT-PROV-001')->firstOrFail();

    expect((int) $producto->supplier_id)->toBe($segundo);
});

/**
 * Un proveedor VACIO en la EDICION lo LIMPIA: no deja el valor viejo.
 */
test('test_la_edicion_con_el_proveedor_vacio_lo_limpia_y_no_deja_el_valor_viejo', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);
    $proveedor = proveedor_del_catalogo('Distribuidora del centro', $escenario['store_id']);

    $this->actingAs($usuario)
        ->post('/catalogo', alta_con_proveedor(['supplier_id' => $proveedor]))
        ->assertRedirect();

    $productoId = (int) Product::query()->where('code', 'CAT-PROV-001')->value('id');

    // El proveedor viene VACIO: se limpia.
    $this->actingAs($usuario)
        ->put('/catalogo/'.$productoId, alta_con_proveedor(['supplier_id' => null]))
        ->assertRedirect();

    $producto = Product::query()->where('id', $productoId)->firstOrFail();

    expect($producto->supplier_id)->toBeNull();
});

/**
 * La FICHA muestra el proveedor ACTUAL del producto.
 */
test('test_la_ficha_del_catalogo_muestra_el_proveedor_actual_del_producto', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);
    $proveedor = proveedor_del_catalogo('Distribuidora del centro', $escenario['store_id']);

    $this->actingAs($usuario)
        ->post('/catalogo', alta_con_proveedor(['supplier_id' => $proveedor]))
        ->assertRedirect();

    $productoId = (int) Product::query()->where('code', 'CAT-PROV-001')->value('id');

    $this->actingAs($usuario)
        ->get('/catalogo/'.$productoId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('catalog/form')
            ->where('product.supplier_id', $proveedor)
            ->where('product.supplier_name', 'Distribuidora del centro')
            ->etc());
});

/**
 * Un `supplier_id` que NO existe no se acepta: es un 422 con su motivo.
 */
test('test_un_proveedor_por_defecto_que_no_existe_no_se_acepta', function () {
    $escenario = CatalogFixture::escenario();
    $usuario = CatalogFixture::usuario($escenario['store_id']);

    $this->actingAs($usuario)
        ->postJson('/catalogo', alta_con_proveedor(['supplier_id' => 999999]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('supplier_id');

    expect(Product::query()->where('code', 'CAT-PROV-001')->count())->toBe(0);
});
