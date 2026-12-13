<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Inventory\TransferNumber;
use App\Domain\Inventory\TransferService;
use App\Domain\Reports\ReportScope;
use App\Domain\Reports\TransitAccountReport;
use App\Domain\Reports\ValuedInventoryReport;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\ReportFixture;

/**
 * F3-48 — EL VALOR EN CAMINO SE INFORMA: lo que viaja ya no es invisible.
 *
 * Reglas que fija:
 *
 *  - la cifra del stock en camino sale del DOMINIO (`TransferService::transit()`),
 *    y el informe NO la recalcula ni la deduce: la ficha del traslado y el
 *    informe no pueden decir dos cifras distintas;
 *  - el INVENTARIO VALORADO enseña el valor en camino como LINEA PROPIA, y su
 *    total DICE que incluye: no se suma en silencio dentro del valor de los
 *    lotes;
 *  - hay un INFORME DE LA CUENTA EN TRANSITO: el saldo por tienda y el neto de
 *    la cadena, y cuando la cadena NO netea el informe EXPLICA por que (dos
 *    tiendas con cuenta de transito distinta, una tienda sin la cuenta, o un
 *    ambito que solo ve un lado) en vez de solo enseñarlo;
 *  - el neto cruza tiendas con el ALCANCE que ya existe (`ReportScope`): no se
 *    inventa una lectura entre tiendas ni un permiso nuevo.
 */

/**
 * Una CUENTA del catalogo contable, por su codigo (su clave natural).
 */
function transito_cuenta(string $codigo, string $nombre, string $tipo): int
{
    $id = DB::table('accounts')->where('code', $codigo)->value('id');

    if ($id !== null) {
        return (int) $id;
    }

    return (int) DB::table('accounts')->insertGetId([
        'code' => $codigo,
        'name' => $nombre,
        'type' => $tipo,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * El VINCULO de una cuenta con el plan de una tienda: el rol que cumple.
 */
function transito_vincula(int $storeId, int $accountId, string $rol): void
{
    DB::table('store_accounts')->insert([
        'account_id' => $accountId,
        'store_id' => $storeId,
        'role' => $rol,
        'status' => 'active',
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * El ESCENARIO: dos almacenes, un producto con un lote de 10 a 7,5000 en el
 * origen, y las dos tiendas con la MISMA cuenta de inventario y la MISMA
 * cuenta de mercaderia en transito.
 *
 * @return array{origen: int, destino: int, producto: int, lote: int}
 */
function transito_escenario(): array
{
    $origen = ReportFixture::store('Almacen origen');
    $destino = ReportFixture::store('Almacen destino');
    $producto = ReportFixture::producto('TR-001');
    $lote = ReportFixture::lote($producto, $origen, '10.0000', '7.5000');

    // La ficha del producto en el origen: el stock necesita donde vivir.
    DB::table('product_stores')->insert([
        'product_id' => $producto,
        'store_id' => $origen,
        'purchase_price' => '7.5000',
        'sell_price' => '25.0000',
        'quantity_in_stock' => '10.0000',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $inventario = transito_cuenta('1300000', 'Inventario de mercaderia', 'asset');
    $transito = transito_cuenta('1310000', 'Mercaderia en transito', 'asset');

    foreach ([$origen, $destino] as $tienda) {
        transito_vincula($tienda, $inventario, 'inventory');
        transito_vincula($tienda, $transito, 'inventory_in_transit');
    }

    return ['origen' => $origen, 'destino' => $destino, 'producto' => $producto, 'lote' => $lote];
}

/**
 * El SERVICIO de las transferencias, con sus colaboradores.
 */
function transito_servicio(): TransferService
{
    return new TransferService(
        DB::connection(),
        new StockInvariant(DB::connection()),
        new TransferNumber(DB::connection()),
        new ChartOfAccounts(DB::connection()),
    );
}

/**
 * Un traslado de 4 unidades a 7,5000: 30,0000 de mercaderia. Y si se RECIBE,
 * la cadena entera (el origen la cargo al confirmar y el destino la abona al
 * recibir).
 *
 * @param  array{origen: int, destino: int, producto: int, lote: int}  $e
 */
function transito_traslado(array $e, bool $recibir = true): int
{
    $alta = transito_servicio()->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4']],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    transito_servicio()->confirm($alta->transferId);

    if ($recibir) {
        transito_servicio()->receive($alta->transferId);
    }

    return $alta->transferId;
}

/**
 * El INVENTARIO VALORADO declara el valor en camino como linea propia, y su
 * total DICE que incluye: no lo suma en silencio dentro del valor de los lotes.
 */
test('test_el_inventario_valorado_declara_el_valor_en_camino_y_su_total_dice_que_lo_incluye', function () {
    $e = transito_escenario();
    $transferId = transito_traslado($e, recibir: false);

    $reporte = (new ValuedInventoryReport(DB::connection()))->build(ReportScope::of([$e['origen']]));

    expect($reporte['totals']['value'])->toBe('45.0000')
        // Y el valor en camino es una LINEA PROPIA.
        ->and($reporte['transit']['in_transit'])->toBeTrue()
        ->and($reporte['transit']['value'])->toBe('30.0000')
        // Y el total que lo incluye DICE que lo incluye.
        ->and($reporte['totals']['value_with_transit'])->toBe('75.0000')
        // Y LA CIFRA ES LA DEL DOMINIO: la misma que dice la ficha del traslado.
        ->and($reporte['transit']['value'])->toBe(transito_servicio()->transit($transferId)->value);
});

/**
 * El informe de la cuenta en transito da el saldo POR TIENDA y el neto de la
 * cadena: +30 en el origen, -30 en el destino, y la suma es cero.
 */
test('test_el_informe_del_transito_da_el_saldo_por_tienda_y_la_cadena_neta_a_cero', function () {
    $e = transito_escenario();
    transito_traslado($e);

    $reporte = (new TransitAccountReport(DB::connection()))->build(ReportScope::of(null));

    expect($reporte['rows'])->toHaveCount(2)
        ->and($reporte['rows'][0]['store_id'])->toBe($e['origen'])
        ->and($reporte['rows'][0]['balance'])->toBe('30.0000')
        ->and($reporte['rows'][1]['store_id'])->toBe($e['destino'])
        ->and($reporte['rows'][1]['balance'])->toBe('-30.0000')
        ->and($reporte['chain']['net'])->toBe('0.0000')
        ->and($reporte['chain']['netted'])->toBeTrue()
        ->and($reporte['chain']['reasons'])->toBe([]);
});

/**
 * Mientras la mercaderia VIAJA la cuenta esta abierta a proposito, y el informe
 * lo DICE con la cifra del dominio: no es un descuadre, es el stock en camino.
 */
test('test_el_informe_del_transito_dice_que_la_cuenta_esta_abierta_por_la_mercaderia_en_camino', function () {
    $e = transito_escenario();
    transito_traslado($e, recibir: false);

    $reporte = (new TransitAccountReport(DB::connection()))->build(ReportScope::of(null));

    expect($reporte['rows'])->toHaveCount(2)
        // El destino todavia NO ha asentado su parte: la abona al recibir.
        ->and($reporte['rows'][1]['balance'])->toBe('0.0000')
        ->and($reporte['chain']['net'])->toBe('30.0000')
        ->and($reporte['chain']['transit_value'])->toBe('30.0000')
        ->and($reporte['chain']['netted'])->toBeFalse()
        ->and($reporte['chain']['reasons'][0]['code'])->toBe('stock_on_the_road')
        ->and($reporte['chain']['reasons'][0]['value'])->toBe('30.0000');
});

/**
 * Dos tiendas con cuentas de transito DISTINTAS no netean la cadena: el
 * informe lo EXPLICA (nombra las dos cuentas) en vez de solo enseñarlo.
 */
test('test_el_informe_del_transito_explica_por_que_la_cadena_no_netea_con_cuentas_distintas', function () {
    $e = transito_escenario();

    // El destino tiene OTRA cuenta de transito: el "en camino" de la cadena
    // queda partido entre dos cuentas, y ninguna de las dos cierra.
    $otra = transito_cuenta('1310001', 'Mercaderia en transito de la otra tienda', 'asset');

    DB::table('store_accounts')
        ->where('store_id', $e['destino'])
        ->where('role', 'inventory_in_transit')
        ->update(['account_id' => $otra, 'updated_at' => now()]);

    transito_traslado($e);

    $reporte = (new TransitAccountReport(DB::connection()))->build(ReportScope::of(null));

    expect($reporte['chain']['netted'])->toBeFalse()
        ->and($reporte['chain']['accounts'])->toHaveCount(2)
        ->and($reporte['chain']['reasons'])->toHaveCount(1)
        ->and($reporte['chain']['reasons'][0]['code'])->toBe('different_accounts')
        ->and($reporte['chain']['reasons'][0]['accounts'])->toBe(['1310000', '1310001']);
});

/**
 * El neto de la cadena cruza tiendas con el alcance que YA existe: un ambito
 * que no llega al otro lado enseña SOLO su lado, y lo DICE.
 */
test('test_el_informe_del_transito_solo_enseña_el_lado_del_ambito_y_lo_dice', function () {
    $e = transito_escenario();
    transito_traslado($e);

    $reporte = (new TransitAccountReport(DB::connection()))->build(ReportScope::of([$e['origen']]));

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['store_id'])->toBe($e['origen'])
        ->and($reporte['rows'][0]['balance'])->toBe('30.0000')
        ->and($reporte['chain']['netted'])->toBeFalse()
        ->and($reporte['chain']['reasons'])->toHaveCount(1)
        ->and($reporte['chain']['reasons'][0]['code'])->toBe('partial_scope');
});

/**
 * Una tienda SIN cuenta de transito no asienta su parte: el informe lo dice
 * con su nombre, y la cadena no netea.
 */
test('test_el_informe_del_transito_avisa_de_la_tienda_sin_cuenta_de_transito', function () {
    $e = transito_escenario();

    DB::table('store_accounts')
        ->where('store_id', $e['destino'])
        ->where('role', 'inventory_in_transit')
        ->delete();

    transito_traslado($e);

    $reporte = (new TransitAccountReport(DB::connection()))->build(ReportScope::of(null));

    expect($reporte['rows'])->toHaveCount(1)
        ->and($reporte['rows'][0]['store_id'])->toBe($e['origen'])
        ->and($reporte['chain']['netted'])->toBeFalse()
        ->and($reporte['chain']['reasons'][0]['code'])->toBe('store_without_account')
        ->and($reporte['chain']['reasons'][0]['stores'])->toBe(['Almacen destino']);
});

/**
 * La PANTALLA del transito responde con su contrato, y su permiso la abre y
 * la cierra.
 */
test('test_la_pantalla_del_transito_responde_con_su_contrato_y_su_permiso', function () {
    $e = transito_escenario();
    transito_traslado($e);

    PermissionFixture::catalogo();

    $usuario = PermissionFixture::usuario(
        PermissionFixture::rol('contador-transito', ['report.read']),
        $e['origen'],
    );

    $this->actingAs($usuario)
        ->get('/reportes/transito')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('reports/in-transit')
            ->has('rows')
            ->has('chain')
            ->etc());

    // Y SIN el permiso no se ve: la puerta es la del servidor.
    $sinPermiso = PermissionFixture::usuario(
        PermissionFixture::rol('sin-reportes-transito', []),
        $e['origen'],
    );

    $this->actingAs($sinPermiso)
        ->get('/reportes/transito')
        ->assertForbidden();
});
