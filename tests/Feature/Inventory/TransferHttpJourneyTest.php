<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * LAS TRANSFERENCIAS ENTRE ALMACENES, por HTTP.
 *
 * Reglas que fija:
 *
 *  - las PAGINAS son Inertia (la lista y la ficha) y las ESCRITURAS son JSON
 *    con el contrato de siempre (422 con `{"errorMsg": "..."}`);
 *  - el ALTA DECLARA la transferencia (no mueve stock) y la CONFIRMACION la
 *    manda: el stock sale del origen y queda en transito, y la RECEPCION lo
 *    hace llegar al destino;
 *  - CADA TIENDA VE LO SUYO: una transferencia que no es de sus almacenes no
 *    se ve (404 en la ficha) y no se puede crear hacia un almacen al que no
 *    se tiene acceso;
 *  - y los PERMISOS SON PROPIOS: `transfer.read` para ver y
 *    `transfer.create` para mover el stock.
 */
test('test_la_pantalla_de_las_transferencias_es_de_la_tienda_y_su_alta_es_json_con_el_mismo_contrato', function () {
    PermissionFixture::catalogo();

    $e = escenarioTransferencias();
    $usuario = usuarioDeAlmacenes($e, [$e['origen'], $e['destino']]);

    $this->actingAs($usuario)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->has('transfers')
            // Las TIENDAS del ambito: el origen y el destino del traslado.
            ->has('stores')
            // Los LOTES disponibles: el stock sale de un lote concreto.
            ->has('lots')
            ->has('products')
            ->where('store.id', $e['origen'])
            ->etc());

    // EL ALTA: la transferencia nace DECLARADA, con su numero, y sin mover
    // stock (eso es lo que hace la confirmacion).
    $respuesta = $this->actingAs($usuario)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '3'],
            ],
        ]);

    $respuesta->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonStructure(['id', 'number', 'status', 'value']);

    $transferId = (int) $respuesta->json('id');

    expect((string) $respuesta->json('number'))->toMatch('/^TR-\d{6}$/')
        ->and(DB::table('transfers')->where('id', $transferId)->count())->toBe(1)
        ->and(DB::table('transfer_items')->where('transfer_id', $transferId)->count())->toBe(1)
        // Y EL ALTA NO MUEVE STOCK: el lote sigue entero.
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote'])->value('available'))->toBe('10.0000');

    // Y LA AUDITORIA dice quien declaro la transferencia.
    expect(DB::table('audit_logs')
        ->where('action', 'transfer.created')
        ->where('entity_type', 'transfer')
        ->where('entity_id', $transferId)
        ->count())->toBe(1);
});

/**
 * EL TRASLADO ENTERO, por HTTP: se declara, se confirma (el stock sale del
 * origen y NO ha llegado todavia) y se recibe (el stock llega y nace el lote
 * de destino con el mismo coste).
 */
test('test_el_traslado_entero_por_http_mueve_el_stock_y_lo_deja_visto', function () {
    PermissionFixture::catalogo();

    $e = escenarioTransferencias();
    $usuario = usuarioDeAlmacenes($e, [$e['origen'], $e['destino']]);

    $alta = $this->actingAs($usuario)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '3'],
            ],
        ]);

    $alta->assertCreated();

    $transferId = (int) $alta->json('id');

    // LA CONFIRMACION: el stock sale del origen y queda EN TRANSITO.
    $confirmacion = $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/confirmar');

    $confirmacion->assertOk()->assertJsonPath('status', 'in_transit');

    expect((string) DB::table('inventory_lots')->where('id', $e['lote'])->value('available'))->toBe('7.0000')
        ->and((string) DB::table('product_stores')
            ->where('product_id', $e['producto'])
            ->where('store_id', $e['origen'])
            ->value('quantity_in_stock'))->toBe('7.0000')
        // Y EN EL DESTINO AUN NO HAY NADA: el stock esta en el camino.
        ->and(DB::table('inventory_lots')->where('store_id', $e['destino'])->count())->toBe(0);

    // LA RECEPCION: el stock llega y nace el lote de destino.
    $recepcion = $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/recibir');

    $recepcion->assertOk()->assertJsonPath('status', 'received');

    $loteDestino = DB::table('inventory_lots')->where('store_id', $e['destino'])->first();

    expect($loteDestino)->not->toBeNull()
        ->and((int) $loteDestino->source_lot_id)->toBe($e['lote'])
        ->and((string) $loteDestino->unit_cost)->toBe('10.0000')
        ->and((string) $loteDestino->available)->toBe('3.0000')
        ->and((string) DB::table('product_stores')
            ->where('product_id', $e['producto'])
            ->where('store_id', $e['destino'])
            ->value('quantity_in_stock'))->toBe('3.0000');

    // Y LA FICHA: la lista y la ficha enseñan el traslado con sus dos
    // almacenes, su fecha y su numero.
    $this->actingAs($usuario)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->has('transfers', 1)
            ->where('transfers.0.number', (string) $alta->json('number'))
            ->where('transfers.0.status', 'received')
            ->where('transfers.0.source.id', $e['origen'])
            ->where('transfers.0.destination.id', $e['destino'])
            ->etc());

    $this->actingAs($usuario)
        ->get('/transferencias/'.$transferId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfer')
            ->has('transfer')
            ->has('lines', 1)
            ->where('transfer.number', (string) $alta->json('number'))
            ->where('lines.0.product.id', $e['producto'])
            ->where('lines.0.quantity', '3.0000')
            ->where('lines.0.unit_cost', '10.0000')
            ->where('lines.0.source_lot.id', $e['lote'])
            ->etc());
});

/**
 * CADA TIENDA VE LO SUYO: una transferencia que no es de sus almacenes no se
 * ve, y no se puede crear hacia un almacen al que no se tiene acceso.
 */
test('test_una_transferencia_de_otra_tienda_no_se_ve_y_no_se_puede_crear_hacia_un_almacen_sin_acceso', function () {
    PermissionFixture::catalogo();

    $e = escenarioTransferencias();

    // La persona que mueve el stock ENTRE las dos tiendas de su ambito.
    $persona = usuarioDeAlmacenes($e, [$e['origen'], $e['destino']]);

    // Y la que solo tiene la tienda de origen en su ambito.
    $soloOrigen = usuarioDeAlmacenes($e, [$e['origen']]);

    // UNA TRANSFERENCIA DE SU TIENDA: se declara y se ve.
    $alta = $this->actingAs($persona)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ]);

    $alta->assertCreated();

    $transferId = (int) $alta->json('id');

    $this->actingAs($soloOrigen)
        ->get('/transferencias/'.$transferId)
        ->assertOk();

    // UNA TRANSFERENCIA DE OTRA TIENDA: entre dos almacenes que no son de su
    // ambito. Se escribe por debajo (lo que se prueba aqui es la LECTURA).
    $ajenaId = (int) DB::table('transfers')->insertGetId([
        'store_id' => $e['ajeno'],
        'destination_store_id' => $e['ajeno2'],
        'number' => 'TR-999999',
        'transfer_date' => '2026-11-05',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // NO SE VE: ni en la lista ni en la ficha (que es un 404, no un mensaje
    // de que existe).
    $this->actingAs($soloOrigen)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->has('transfers')
            ->where('transfers', fn ($transferencias): bool => collect($transferencias)->every(
                static fn (array $fila): bool => (int) $fila['id'] !== $ajenaId
            ))
            ->etc());

    $this->actingAs($soloOrigen)
        ->get('/transferencias/'.$ajenaId)
        ->assertNotFound();

    // Y NO SE PUEDE CREAR hacia un almacen al que no se tiene acceso.
    $this->actingAs($soloOrigen)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // Y NO SE HA ESCRITO NADA de ese intento.
    expect(DB::table('transfers')->count())->toBe(2);
});

/**
 * LOS PERMISOS SON PROPIOS: ver las transferencias y mover el stock son dos
 * cosas, y el permiso es el que abre la puerta (no el boton de la pantalla).
 */
test('test_quien_ve_las_transferencias_no_puede_mover_el_stock_y_quien_lo_mueve_necesita_verlas', function () {
    PermissionFixture::catalogo();

    $e = escenarioTransferencias();

    // EL QUE SOLO MIRA: tiene `transfer.read` y no `transfer.create`.
    $lector = usuarioDeAlmacenes($e, [$e['origen'], $e['destino']], [Permission::TransferRead->value]);

    // EL QUE MUEVE: tiene los dos.
    $movedor = usuarioDeAlmacenes($e, [$e['origen'], $e['destino']], [
        Permission::TransferRead->value,
        Permission::TransferCreate->value,
    ]);

    expect($lector->can('transfer.read'))->toBeTrue()
        ->and($lector->can('transfer.create'))->toBeFalse()
        ->and($movedor->can('transfer.read'))->toBeTrue()
        ->and($movedor->can('transfer.create'))->toBeTrue();

    // EL LECTOR VE la pantalla...
    $this->actingAs($lector)
        ->get('/transferencias')
        ->assertOk();

    // ...pero NO puede mover el stock: el servidor lo rechaza.
    $this->actingAs($lector)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ])
        ->assertStatus(403);

    expect(DB::table('transfers')->count())->toBe(0);
});

/**
 * SIN SESION, la pantalla de las transferencias redirige al login.
 */
test('test_sin_autenticar_la_pantalla_de_las_transferencias_redirige_al_login', function () {
    $this->get('/transferencias')->assertRedirect('/login');
});

/**
 * El ESCENARIO: la tienda de demostracion con su producto y su lote, y dos
 * almacenes mas (el destino del traslado y dos ajenos).
 *
 * @return array<string, int>
 */
function escenarioTransferencias(): array
{
    $escenario = PosFixture::escenario();

    $destino = Store::create(['name' => 'Almacen destino']);
    $ajeno = Store::create(['name' => 'Almacen ajeno']);
    $ajeno2 = Store::create(['name' => 'Almacen ajeno segundo']);

    $lotId = (int) DB::table('inventory_lots')
        ->where('product_id', $escenario['product_id'])
        ->orderBy('id')
        ->value('id');

    return [
        'origen' => (int) $escenario['store_id'],
        'destino' => (int) $destino->id,
        'ajeno' => (int) $ajeno->id,
        'ajeno2' => (int) $ajeno2->id,
        'producto' => (int) $escenario['product_id'],
        'lote' => $lotId,
    ];
}

/**
 * Una PERSONA con un rol que mueve el stock, con su ambito de tiendas.
 *
 * @param  array<string, int>  $e
 * @param  list<int>  $tiendas
 * @param  list<string>  $permisos
 */
function usuarioDeAlmacenes(array $e, array $tiendas, array $permisos = []): User
{
    static $contador = 0;

    $permisos = $permisos === [] ? [
        Permission::TransferRead->value,
        Permission::TransferCreate->value,
    ] : $permisos;

    $contador++;

    $rol = PermissionFixture::rol('almacenero-'.$contador.'-'.implode('-', $tiendas), $permisos);

    PermissionFixture::ambito($rol, $tiendas);

    return PermissionFixture::usuario($rol, $e['origen']);
}
