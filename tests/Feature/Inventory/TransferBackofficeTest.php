<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Reports\ReportScope;
use App\Domain\Reports\ValuedInventoryReport;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * LOS PERMISOS DE QUIEN MUEVE EL STOCK: leer las transferencias y moverlas.
 *
 * @var list<string>
 */
const PERMISOS_DEL_ALMACENERO = [
    Permission::TransferRead->value,
    Permission::TransferCreate->value,
];

/**
 * F3-46 â€” el BACKOFFICE de las transferencias: el stock se mueve entre
 * almacenes, y se ve.
 *
 * Reglas que fija:
 *
 *  - LA LISTA DICE TODO LO QUE HAY QUE SABER y PAGINA: los cincuenta traslados
 *    mas recientes son una PANTALLA, no la lista. Y cada fila dice su numero,
 *    sus dos almacenes, su fecha, su estado y su IMPORTE (el valor de la
 *    mercaderia, el mismo que dice el inventario valorado);
 *
 *  - LA FICHA DICE SI LLEGO: un traslado EN TRANSITO es un stock que no esta en
 *    ningun sitio (ni en el origen ni en el destino), y su valor FALTA del
 *    inventario valorado. La ficha lo dice (el stock va de camino y su valor),
 *    porque un traslado en transito sin explicar parece un stock perdido;
 *
 *  - EL COSTE DE LA LINEA SE VE EN EL SELECTOR DE LOTE: el del lote de SALIDA
 *    (nunca el precio de venta), porque un traslado sin su coste no se puede
 *    revisar;
 *
 *  - LA FICHA TIENE SU ANULAR, y SOLO desde borrador, con su motivo, y el
 *    traslado anulado NO SE BORRA (queda escrito). Con el stock ya en camino,
 *    devolver la mercaderia al origen es OTRA operacion, y no se hace de paso;
 *
 *  - Y LAS DOS PANTALLAS RESPETAN EL AMBITO DE TIENDA y los PERMISOS: leer es
 *    `transfer.read` y mover el stock es `transfer.create`.
 */
test('test_la_lista_de_las_transferencias_pagina_y_cada_fila_dice_su_numero_sus_dos_almacenes_su_fecha_su_estado_y_su_importe', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();
    $usuario = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], PERMISOS_DEL_ALMACENERO);

    // SESENTA traslados: mas que una pagina.
    $creados = traslados($e, 60);

    // LA PRIMERA PAGINA: el tope de una pagina, y la pagina dice cuantas hay
    // en total (los cincuenta mas recientes NO son la lista).
    $this->actingAs($usuario)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->has('transfers', 50)
            ->has('pagination')
            ->where('pagination.page', 1)
            ->where('pagination.per_page', 50)
            ->where('pagination.total', 60)
            ->where('pagination.last_page', 2)
            // Y CADA FILA dice lo que hay que saber: su numero, sus dos
            // almacenes, su fecha, su estado y su importe.
            ->where('transfers.0.number', $creados[59]['number'])
            ->where('transfers.0.transfer_date', '2026-12-01')
            ->where('transfers.0.status', 'draft')
            ->where('transfers.0.value', '20.0000')
            ->where('transfers.0.source.id', $e['origen'])
            ->where('transfers.0.source.name', $e['origen_nombre'])
            ->where('transfers.0.destination.id', $e['destino'])
            ->where('transfers.0.destination.name', $e['destino_nombre'])
            ->etc());

    // EL MAS VIEJO NO ESTA EN LA PRIMERA PAGINA: la lista esta PAGINADA, no
    // recortada.
    $this->actingAs($usuario)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('transfers', fn ($filas): bool => collect($filas)->every(
                static fn (array $fila): bool => $fila['number'] !== $creados[0]['number']
            ))
            ->etc());

    // Y EL MAS VIEJO ESTA EN LA SEGUNDA: la lista sigue.
    $this->actingAs($usuario)
        ->get('/transferencias?page=2')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->has('transfers', 10)
            ->where('pagination.page', 2)
            ->where('pagination.total', 60)
            ->where('pagination.last_page', 2)
            ->where('transfers', fn ($filas): bool => collect($filas)->contains(
                static fn (array $fila): bool => $fila['number'] === $creados[0]['number']
            ))
            ->etc());
});

/**
 * LA FICHA DICE SI LLEGO: el stock va de camino (y vale lo que vale), y el
 * inventario valorado NO lo cuenta (no esta en ninguna capa).
 */
test('test_la_ficha_dice_si_el_stock_va_de_camino_con_su_valor_y_el_inventario_valorado_no_lo_cuenta', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();
    $usuario = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], PERMISOS_DEL_ALMACENERO);

    // EL TRASLADO: se declara y se despacha. El stock sale del origen.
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

    // 1. EL BORRADOR: el stock NO ha salido todavia.
    $this->actingAs($usuario)
        ->get('/transferencias/'.$transferId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfer')
            ->where('transfer.status', 'draft')
            ->where('transfer.in_transit', false)
            ->etc());

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/confirmar')
        ->assertOk()
        ->assertJsonPath('status', 'in_transit');

    // 2. EN TRANSITO: la ficha dice que el stock VA DE CAMINO, y cuanto vale.
    $this->actingAs($usuario)
        ->get('/transferencias/'.$transferId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfer')
            ->where('transfer.status', 'in_transit')
            ->where('transfer.in_transit', true)
            // 3 unidades a 10,0000: 30,0000 de mercaderia en el camino.
            ->where('transfer.in_transit_value', '30.0000')
            ->etc());

    // 3. Y EL INVENTARIO VALORADO NO LO CUENTA: el stock en camino no esta en
    //    NINGUNA capa (ni en el origen ni en el destino). La cadena vale
    //    100,0000 y el inventario enseÃ±a 70,0000: los 30,0000 que van de
    //    camino FALTAN.
    $reporte = new ValuedInventoryReport(DB::connection());

    $origen = $reporte->build(ReportScope::of([$e['origen']]));
    $destino = $reporte->build(ReportScope::of([$e['destino']]));

    $inventario = bcadd($origen['totals']['value'], $destino['totals']['value'], 4);

    expect($origen['totals']['value'])->toBe('70.0000')
        ->and($destino['totals']['value'])->toBe('0.0000')
        ->and($inventario)->toBe('70.0000')
        ->and($inventario)->not->toBe('100.0000');

    // 4. LA RECEPCION: el stock LLEGA, y la ficha lo dice.
    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/recibir')
        ->assertOk()
        ->assertJsonPath('status', 'received');

    $this->actingAs($usuario)
        ->get('/transferencias/'.$transferId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfer')
            ->where('transfer.status', 'received')
            ->where('transfer.in_transit', false)
            ->etc());

    // Y EL INVENTARIO VALORADO YA LO CUENTA, en el destino.
    $destino = $reporte->build(ReportScope::of([$e['destino']]));

    expect($destino['totals']['value'])->toBe('30.0000')
        ->and($destino['rows'])->toHaveCount(1)
        ->and($destino['rows'][0]['quantity'])->toBe('3.0000');
});

/**
 * EL COSTE DE LA LINEA SE VE EN EL SELECTOR DE LOTE: el del lote de SALIDA,
 * nunca el precio de venta.
 */
test('test_el_selector_de_lote_ofrece_el_coste_del_lote_de_salida_y_no_el_precio_de_venta', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();
    $usuario = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], PERMISOS_DEL_ALMACENERO);

    $this->actingAs($usuario)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->has('lots')
            // EL LOTE DE SALIDA, con su COSTE: el selector tiene que poder
            // ensenar el coste de la linea antes de escribirla.
            ->where('lots', fn ($lotes): bool => collect($lotes)->contains(
                static fn (array $lote): bool => (int) $lote['id'] === $e['lote']
                    && (string) $lote['product_id'] === (string) $e['producto']
                    && (string) $lote['store_id'] === (string) $e['origen']
                    && (string) $lote['available'] === '10.0000'
                    && (string) $lote['unit_cost'] === '10.0000'
            ))
            ->etc());

    // Y NO ES EL PRECIO DE VENTA: el producto se vende al cliente a 25,0000, y
    // el coste del lote es 10,0000. Un traslado sin su coste no se puede
    // revisar.
    expect((string) DB::table('product_stores')
        ->where('product_id', $e['producto'])
        ->where('store_id', $e['origen'])
        ->value('sell_price'))->toBe('25.0000')
        ->and((string) DB::table('inventory_lots')
            ->where('id', $e['lote'])
            ->value('unit_cost'))->toBe('10.0000');
});

/**
 * LA FICHA TIENE SU ANULAR: SOLO desde borrador, con su motivo, y el traslado
 * anulado NO SE BORRA. Y en transito NO SE PUEDE anular.
 */
test('test_la_ficha_anula_el_borrador_con_su_motivo_y_no_lo_borra_y_un_traslado_en_transito_no_se_puede_anular', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();
    $usuario = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], PERMISOS_DEL_ALMACENERO);

    $alta = $this->actingAs($usuario)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ]);

    $alta->assertCreated();

    $transferId = (int) $alta->json('id');

    // SIN MOTIVO NO SE ANULA: una anulacion sin motivo es una anulacion que
    // nadie sabe por que se toco.
    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/anular', ['reason' => '   '])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('draft');

    // CON MOTIVO: se anula, y NO SE BORRA (queda escrito).
    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/anular', [
            'reason' => 'El almacen destino no tiene espacio',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'cancelled');

    expect(DB::table('transfers')->where('id', $transferId)->count())->toBe(1)
        ->and((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('cancelled')
        ->and((string) DB::table('transfers')->where('id', $transferId)->value('notes'))
        ->toBe('El almacen destino no tiene espacio');

    // Y LA FICHA LO DICE: el traslado anulado se sigue viendo, con su estado.
    $this->actingAs($usuario)
        ->get('/transferencias/'.$transferId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfer')
            ->where('transfer.status', 'cancelled')
            ->where('transfer.notes', 'El almacen destino no tiene espacio')
            ->etc());

    // Y EN TRANSITO NO SE PUEDE ANULAR: devolver la mercaderia al origen es
    // OTRA operacion, y no se hace de paso.
    $otro = $this->actingAs($usuario)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ]);

    $otro->assertCreated();

    $otroId = (int) $otro->json('id');

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$otroId.'/confirmar')
        ->assertOk()
        ->assertJsonPath('status', 'in_transit');

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$otroId.'/anular', ['reason' => 'Me he equivocado'])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // Y EL TRASLADO SIGUE EN TRANSITO: la anulacion no cambio nada.
    expect((string) DB::table('transfers')->where('id', $otroId)->value('status'))->toBe('in_transit');
});

/**
 * F3-49 — LA FICHA DEVUELVE LA MERCADERIA EN CAMINO AL ORIGEN: con su motivo,
 * solo en transito, y con el mismo permiso que la anulacion.
 */
test('test_la_ficha_devuelve_la_mercaderia_en_camino_con_su_motivo_y_no_la_ofrece_en_otro_estado', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();
    $usuario = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], PERMISOS_DEL_ALMACENERO);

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

    // 1. UN BORRADOR NO SE DEVUELVE: el stock no ha salido (eso es ANULAR).
    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/devolver', ['reason' => 'Me he equivocado'])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/confirmar')
        ->assertOk()
        ->assertJsonPath('status', 'in_transit');

    // 2. SIN MOTIVO NO SE DEVUELVE.
    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/devolver', ['reason' => '   '])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit');

    // 3. CON MOTIVO: se devuelve, y la ficha lo DICE (donde esta el stock).
    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$transferId.'/devolver', [
            'reason' => 'El camion no pudo cruzar',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'returned');

    $this->actingAs($usuario)
        ->get('/transferencias/'.$transferId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfer')
            ->where('transfer.status', 'returned')
            ->where('transfer.in_transit', false)
            ->where('transfer.in_transit_value', '0.0000')
            ->where('transfer.notes', 'El camion no pudo cruzar')
            ->etc());

    // 4. EL STOCK VUELVE AL LOTE EXACTO del que salio, y el traslado NO SE
    //    BORRA.
    expect((string) DB::table('inventory_lots')->where('id', $e['lote'])->value('available'))->toBe('10.0000')
        ->and(DB::table('transfers')->where('id', $transferId)->count())->toBe(1);

    // 5. Y UN TRASLADO RECIBIDO NO SE DEVUELVE: la operacion solo aplica en
    //    transito.
    $otro = $this->actingAs($usuario)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ]);

    $otro->assertCreated();

    $otroId = (int) $otro->json('id');

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$otroId.'/recibir')
        ->assertStatus(422);

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$otroId.'/confirmar')
        ->assertOk();

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$otroId.'/recibir')
        ->assertOk()
        ->assertJsonPath('status', 'received');

    $this->actingAs($usuario)
        ->postJson('/api/transferencias/'.$otroId.'/devolver', ['reason' => 'Ya llego, pero lo quiero de vuelta'])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('transfers')->where('id', $otroId)->value('status'))->toBe('received');
});

/**
 * EL PERMISO DE LA DEVOLUCION ES EL DE LA ANULACION: no se inventa uno nuevo.
 * Quien solo LEE no devuelve.
 */
test('test_quien_solo_lee_no_devuelve_la_mercaderia_en_camino', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();

    $almacenero = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], PERMISOS_DEL_ALMACENERO);
    $lector = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], [
        Permission::TransferRead->value,
    ]);

    $alta = $this->actingAs($almacenero)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '2'],
            ],
        ]);

    $alta->assertCreated();

    $transferId = (int) $alta->json('id');

    $this->actingAs($almacenero)
        ->postJson('/api/transferencias/'.$transferId.'/confirmar')
        ->assertOk();

    // EL QUE SOLO LEE NO DEVUELVE: el permiso es el que abre la puerta, no el
    // boton de la pantalla.
    $this->actingAs($lector)
        ->postJson('/api/transferencias/'.$transferId.'/devolver', ['reason' => 'El camion no pudo cruzar'])
        ->assertForbidden();

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote'])->value('available'))->toBe('8.0000');
});

/**
 * LAS DOS PANTALLAS RESPETAN EL AMBITO DE TIENDA Y LOS PERMISOS.
 */
test('test_la_lista_y_la_ficha_respetan_el_ambito_de_tienda_y_el_permiso_de_lectura', function () {
    PermissionFixture::catalogo();

    $e = escenarioBackoffice();

    // UNA TRANSFERENCIA DE OTRAS TIENDAS: entre dos almacenes que no son de
    // ningun ambito de este fichero.
    $ajeno = Store::create(['name' => 'Almacen ajeno']);
    $ajeno2 = Store::create(['name' => 'Almacen ajeno segundo']);

    $ajenaId = (int) DB::table('transfers')->insertGetId([
        'store_id' => $ajeno->id,
        'destination_store_id' => $ajeno2->id,
        'number' => 'TR-F46-AJENA',
        'transfer_date' => '2026-12-01',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // QUIEN NO TIENE `transfer.read` NO VE NI LA LISTA NI LA FICHA.
    $sinPermiso = almaceneroDelBackoffice($e, [$e['origen']], []);

    expect($sinPermiso->can('transfer.read'))->toBeFalse();

    $this->actingAs($sinPermiso)->get('/transferencias')->assertForbidden();
    $this->actingAs($sinPermiso)->get('/transferencias/'.$ajenaId)->assertForbidden();

    // Y QUIEN SOLO LEE VE LAS PANTALLAS DE SUS TIENDAS, pero no las de las
    // demas.
    $lector = almaceneroDelBackoffice($e, [$e['origen'], $e['destino']], [
        Permission::TransferRead->value,
    ]);

    $this->actingAs($lector)
        ->get('/transferencias')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('inventory/transfers')
            ->where('transfers', fn ($filas): bool => collect($filas)->every(
                static fn (array $fila): bool => (int) $fila['id'] !== $ajenaId
            ))
            ->etc());

    $this->actingAs($lector)->get('/transferencias/'.$ajenaId)->assertNotFound();

    // Y EL QUE SOLO LEE NO ANULA: el permiso es el que abre la puerta, no el
    // boton de la pantalla.
    $alta = $this->actingAs($lector)
        ->postJson('/api/transferencias', [
            'source_store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'lines' => [
                ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '1'],
            ],
        ]);

    // El ALTA tampoco: `transfer.create` mueve el stock, y el que solo lee no
    // lo mueve.
    $alta->assertForbidden();

    expect(DB::table('transfers')->count())->toBe(1);
});

/**
 * El ESCENARIO: la tienda de demostracion con su producto y su lote, y el
 * almacen destino del traslado.
 *
 * @return array<string, int|string>
 */
function escenarioBackoffice(): array
{
    $escenario = PosFixture::escenario();

    $destino = Store::create(['name' => 'Almacen destino']);

    $lotId = (int) DB::table('inventory_lots')
        ->where('product_id', $escenario['product_id'])
        ->orderBy('id')
        ->value('id');

    return [
        'origen' => (int) $escenario['store_id'],
        'origen_nombre' => (string) Store::find($escenario['store_id'])->name,
        'destino' => (int) $destino->id,
        'destino_nombre' => (string) $destino->name,
        'producto' => (int) $escenario['product_id'],
        'lote' => $lotId,
    ];
}

/**
 * Una PERSONA con un rol que tiene EXACTAMENTE estos permisos, con su ambito
 * de tiendas.
 *
 * @param  array<string, int|string>  $e
 * @param  list<int>  $tiendas
 * @param  list<string>  $permisos
 */
function almaceneroDelBackoffice(array $e, array $tiendas, array $permisos): User
{
    static $contador = 0;

    $contador++;

    $rol = PermissionFixture::rol('almacenero-f46-'.$contador, $permisos);

    PermissionFixture::ambito($rol, $tiendas);

    return PermissionFixture::usuario($rol, (int) $e['origen']);
}

/**
 * N TRASLADOS DECLARADOS, con su linea y su valor.
 *
 * Se escriben por debajo porque lo que se prueba aqui es la LISTA (que
 * pagina y que dice), no el alta (que la prueba la F3-39).
 *
 * @param  array<string, int|string>  $e
 * @return list<array{id: int, number: string}>
 */
function traslados(array $e, int $cuantos): array
{
    $creados = [];

    for ($i = 0; $i < $cuantos; $i++) {
        $numero = 'TR-F46-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);

        $id = (int) DB::table('transfers')->insertGetId([
            'store_id' => $e['origen'],
            'destination_store_id' => $e['destino'],
            'number' => $numero,
            'transfer_date' => '2026-12-01',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('transfer_items')->insert([
            'transfer_id' => $id,
            'product_id' => $e['producto'],
            'source_lot_id' => $e['lote'],
            'quantity' => '2.0000',
            'unit_cost' => '10.0000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $creados[] = ['id' => $id, 'number' => $numero];
    }

    return $creados;
}
