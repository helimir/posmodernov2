<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Exceptions\DomainException;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Inventory\TransferNumber;
use App\Domain\Inventory\TransferService;
use App\Domain\Reports\ReportScope;
use App\Domain\Reports\ValuedInventoryReport;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-39 — la TRANSFERENCIA entre almacenes: el stock se mueve de un almacen a
 * otro, y se ve.
 *
 * Reglas que fija:
 *
 *  - UNA transferencia es UN MOVIMIENTO: **una sola cabecera** en `transfers` y
 *    N lineas en `transfer_items`. El legacy generaba una cabecera de compra
 *    POR CADA ARTICULO (P0 #17 del mapa funcional), y el listado de compras se
 *    multiplicaba. Aqui no hay compra: una transferencia NO es una compra, NO
 *    es un ingreso y NO es un gasto (es el mismo inventario en otro sitio);
 *
 *  - EL STOCK SALE DE UN LOTE CONCRETO: la linea nombra su lote de salida
 *    (`transfer_items.source_lot_id`), y el coste de la linea es el de ESE
 *    lote (nunca el precio de venta). La recepcion crea el lote de DESTINO
 *    con el MISMO coste, y el lote de destino sabe de que lote salio
 *    (`inventory_lots.source_lot_id`);
 *
 *  - EL STOCK SE MUEVE EN DOS TIEMPOS: `draft` -> `in_transit` -> `received`
 *    (o `cancelled`). Al CONFIRMAR el stock sale del origen (ya no esta ahi y
 *    todavia no esta en el destino: esta en el camino); al RECIBIR llega al
 *    destino. No se puede confirmar dos veces, ni recibir lo que no esta en
 *    transito, ni mover mas de lo que hay;
 *
 *  - EL CACHE del stock se REFRESCA desde los lotes: nunca se escribe a mano;
 *
 *  - Y LA CONTABILIDAD: una transferencia NO es un ingreso, no es un gasto y
 *    no es una compra. Mueve stock, no dinero: el valor de la mercaderia viaja
 *    con el lote, y el total de la cadena no cambia. Su asiento es de un tipo
 *    PROPIO (`inventory_transfer`), y son DOS: uno por tienda, porque el libro
 *    guarda una tienda por asiento (la F3-47).
 */
uses(WithoutWrappingTransaction::class);

afterEach(function () {
    DB::statement('TRUNCATE transfer_item_lot_consumptions, transfer_items, transfers,'
        .' sale_item_lot_consumptions, sale_items, sale_totals, sales, inventory_lots,'
        .' purchase_items, purchase_totals, purchases, product_stores, products,'
        .' stores RESTART IDENTITY CASCADE');
});

/**
 * El ESCENARIO: un almacen ORIGEN con un producto y DOS lotes (el mas antiguo
 * y el mas reciente), y un almacen DESTINO. Las dos tiendas comparten la
 * MISMA cuenta de inventario (el caso normal: el catalogo de cuentas es
 * global y las dos tiendas apuntan a `1300000`).
 *
 * @return array<string, int> Los ids del escenario.
 */
function escenarioTransferencia(): array
{
    $origen = Store::create(['name' => 'Almacen origen']);
    $destino = Store::create(['name' => 'Almacen destino']);

    $purchaseId = DB::table('purchases')->insertGetId([
        'store_id' => $origen->id,
        'purchase_date' => '2026-11-03',
        'status' => 'received',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $producto = Product::create(['code' => 'HUMO-TRANS-001', 'name' => 'Producto transferible']);

    // La ficha del producto en el almacen ORIGEN. El PRECIO DE VENTA es 25:
    // si el coste de la linea saliera de ahi, la prueba lo veria.
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $origen->id,
        'purchase_price' => '10',
        'sell_price' => '25',
        'quantity_in_stock' => '0',
    ]);

    $escenario = [
        'origen' => (int) $origen->id,
        'destino' => (int) $destino->id,
        'producto_a' => (int) $producto->id,
    ];

    // Lote VIEJO de 10 a 7,5000 y lote RECIENTE de 6 a 3,2500.
    foreach ([['viejo', '10', '7.50', '2026-01-01'], ['reciente', '6', '3.25', '2026-03-01']] as [$nombre, $cantidad, $coste, $recibido]) {
        $itemId = DB::table('purchase_items')->insertGetId([
            'purchase_id' => $purchaseId,
            'product_id' => $producto->id,
            'store_id' => $origen->id,
            'quantity' => $cantidad,
            'unit_price' => $coste,
            'discount' => '0',
            'tax_rate_snapshot' => '16',
            'tax_amount' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lotId = DB::table('inventory_lots')->insertGetId([
            'product_id' => $producto->id,
            'store_id' => $origen->id,
            'purchase_item_id' => $itemId,
            'quantity_received' => $cantidad,
            'quantity_consumed' => '0',
            'quantity_returned' => '0',
            'unit_cost' => $coste,
            'received_at' => $recibido,
            'origin' => 'purchase',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $escenario['lote_a_'.$nombre] = (int) $lotId;
    }

    // El cache del origen, coherente con sus lotes.
    (new StockInvariant(DB::connection()))->refresh((int) $producto->id, (int) $origen->id);

    // EL PLAN DE CUENTAS: las dos tiendas con la MISMA cuenta de inventario y
    // con la cuenta de la MERCADERIA EN TRANSITO (la F3-47: el stock que
    // viaja se asienta en dos asientos, uno por tienda).
    $cuentaId = (int) DB::table('accounts')->insertGetId([
        'code' => '1300000',
        'name' => 'Inventario de mercaderia',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cuentaTransitoId = (int) DB::table('accounts')->insertGetId([
        'code' => '1310000',
        'name' => 'Inventario de mercaderia en transito',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([(int) $origen->id, (int) $destino->id] as $tiendaId) {
        DB::table('store_accounts')->insert([
            'account_id' => $cuentaId,
            'store_id' => $tiendaId,
            'role' => 'inventory',
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('store_accounts')->insert([
            'account_id' => $cuentaTransitoId,
            'store_id' => $tiendaId,
            'role' => 'inventory_in_transit',
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $escenario['cuenta_inventario'] = $cuentaId;
    $escenario['cuenta_transito'] = $cuentaTransitoId;

    return $escenario;
}

/**
 * El SERVICIO de las transferencias, con sus colaboradores.
 */
function servicioTransferencia(): TransferService
{
    return new TransferService(
        DB::connection(),
        new StockInvariant(DB::connection()),
        new TransferNumber(DB::connection()),
        new ChartOfAccounts(DB::connection()),
    );
}

/**
 * El VALOR del inventario de la cadena: la suma de las capas vivas, valoradas
 * a su propio coste.
 */
function valorDelInventario(): string
{
    $total = '0';

    foreach (DB::table('inventory_lots')->where('available', '>', 0)->get(['available', 'unit_cost']) as $capa) {
        $total = bcadd($total, bcmul((string) $capa->available, (string) $capa->unit_cost, 4), 4);
    }

    return $total;
}

/**
 * EL TRASLADO ENTERO: se crea, se confirma, el stock sale del origen y no ha
 * llegado todavia, se recibe y el stock llega con el mismo coste.
 *
 * Y UNA SOLA CABECERA: una transferencia es un movimiento, no N.
 */
test('test_la_transferencia_mueve_el_stock_desde_el_lote_origen_y_registra_una_sola_cabecera', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();
    $invariant = new StockInvariant(DB::connection());

    // 1. EL ALTA: la cabecera nace en BORRADOR, con su numero, y con sus
    //    lineas apuntando al lote de SALIDA.
    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    // 1.1 UNA SOLA CABECERA: una transferencia es un movimiento, no N.
    expect(DB::table('transfers')->count())->toBe(1);

    $transfer = DB::table('transfers')->find($transferId);

    expect((int) $transfer->store_id)->toBe($e['origen'])
        ->and((int) $transfer->destination_store_id)->toBe($e['destino'])
        ->and((string) $transfer->status)->toBe('draft')
        ->and((string) $transfer->transfer_date)->toBe('2026-11-05');

    // 1.2 La linea apunta al LOTE DE SALIDA y su coste es el del LOTE (7,5000),
    //     no el precio de venta del producto (25).
    $items = DB::table('transfer_items')->where('transfer_id', $transferId)->orderBy('id')->get();

    expect($items)->toHaveCount(1)
        ->and((int) $items[0]->product_id)->toBe($e['producto_a'])
        ->and((int) $items[0]->source_lot_id)->toBe($e['lote_a_viejo'])
        ->and((string) $items[0]->quantity)->toBe('4.0000')
        ->and((string) $items[0]->unit_cost)->toBe('7.5000');

    // 1.3 Y EN BORRADOR NO SE MUEVE NADA: el stock sigue entero en el origen,
    //     y el destino no tiene ni la ficha del producto (la nace la
    //     recepcion).
    expect((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('10.0000')
        ->and($invariant->cachedStock($e['producto_a'], $e['origen']))->toBe('16.0000')
        ->and($invariant->cachedStock($e['producto_a'], $e['destino']))->toBe('0');

    // 2. LA CONFIRMACION: el stock SALE del origen y queda EN TRANSITO (ya no
    //    esta en el origen y todavia no esta en el destino).
    $servicio->confirm($transferId);

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('6.0000')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_reciente'])->value('available'))->toBe('6.0000')
        ->and($invariant->cachedStock($e['producto_a'], $e['origen']))->toBe('12.0000')
        ->and($invariant->cachedStock($e['producto_a'], $e['destino']))->toBe('0');

    // 2.1 Y LA TRAZA dice de que lote salio (una transferencia no es una
    //     venta: no puede usar la traza de las ventas).
    $traza = DB::table('transfer_item_lot_consumptions')->orderBy('id')->get();

    expect($traza)->toHaveCount(1)
        ->and((int) $traza[0]->transfer_item_id)->toBe((int) $items[0]->id)
        ->and((int) $traza[0]->lot_id)->toBe($e['lote_a_viejo'])
        ->and((int) $traza[0]->product_id)->toBe($e['producto_a'])
        ->and((int) $traza[0]->store_id)->toBe($e['origen'])
        ->and((string) $traza[0]->quantity)->toBe('4.0000')
        ->and((string) $traza[0]->unit_cost)->toBe('7.5000');

    // 3. LA RECEPCION: el stock LLEGA al destino y nace el lote de destino.
    $servicio->receive($transferId);

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('received');

    $lotesDestino = DB::table('inventory_lots')->where('store_id', $e['destino'])->orderBy('id')->get();

    expect($lotesDestino)->toHaveCount(1)
        ->and((int) $lotesDestino[0]->product_id)->toBe($e['producto_a'])
        ->and((int) $lotesDestino[0]->source_lot_id)->toBe($e['lote_a_viejo'])
        ->and($lotesDestino[0]->purchase_item_id)->toBeNull()
        ->and((string) $lotesDestino[0]->quantity_received)->toBe('4.0000')
        ->and((string) $lotesDestino[0]->quantity_consumed)->toBe('0.0000')
        ->and((string) $lotesDestino[0]->available)->toBe('4.0000')
        // EL MISMO COSTE: la riqueza de la tienda no cambia con el traslado.
        ->and((string) $lotesDestino[0]->unit_cost)->toBe('7.5000')
        ->and((string) $lotesDestino[0]->origin)->toBe('transfer');

    // 3.1 Y los caches de las DOS tiendas cuadran con la suma de sus lotes.
    expect($invariant->holds($e['producto_a'], $e['origen']))->toBeTrue()
        ->and($invariant->holds($e['producto_a'], $e['destino']))->toBeTrue()
        ->and($invariant->cachedStock($e['producto_a'], $e['origen']))->toBe('12.0000')
        ->and($invariant->cachedStock($e['producto_a'], $e['destino']))->toBe('4.0000');
});

/**
 * LOS ESTADOS: se confirma UNA vez y solo se recibe lo que esta en transito.
 */
test('test_la_transferencia_confirma_una_sola_vez_y_solo_se_recibe_cuando_esta_en_transito', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '2'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    // RECIBIR UN BORRADOR no se puede: el stock ni siquiera ha salido.
    expect(fn () => $servicio->receive($transferId))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_estado_no_valido');

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('draft');

    // CONFIRMAR: el stock sale y la cabecera queda en transito.
    $servicio->confirm($transferId);

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit');

    // CONFIRMAR DOS VECES no se puede: el stock no sale dos veces.
    expect(fn () => $servicio->confirm($transferId))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_estado_no_valido');

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('8.0000')
        ->and(DB::table('transfer_item_lot_consumptions')->count())->toBe(1);

    // RECIBIR: el stock llega.
    $servicio->receive($transferId);

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('received');

    // Y RECIBIR OTRA VEZ tampoco: el lote de destino no se duplica.
    expect(fn () => $servicio->receive($transferId))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_estado_no_valido');

    expect(DB::table('inventory_lots')->where('store_id', $e['destino'])->count())->toBe(1);
});

/**
 * NO SE MUEVE MAS DE LO QUE HAY: ni en el alta ni en la confirmacion, y lo
 * que no se puede mover NO se escribe.
 */
test('test_no_se_mueve_mas_stock_del_que_hay_en_el_lote_de_salida_y_no_queda_nada_escrito', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    // EN EL ALTA: el lote no tiene tanto stock.
    expect(fn () => $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '999'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    ))->toThrow(DomainException::class, 'domain.inventory.transferencia_lote_sin_stock');

    expect(DB::table('transfers')->count())->toBe(0)
        ->and(DB::table('transfer_items')->count())->toBe(0);

    // EN LA CONFIRMACION: el stock se fue entre el alta y la confirmacion (otra
    // operacion lo consumio), y la confirmacion NO lo puede mover de mas.
    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->update([
        'quantity_consumed' => '8.0000',
        'updated_at' => now(),
    ]);

    expect(fn () => $servicio->confirm($transferId))
        ->toThrow(DomainException::class, 'domain.inventory.stock_insuficiente');

    // Y NO QUEDA NADA ESCRITO: la cabecera sigue en borrador, sin consumo y
    // sin cambio de cache.
    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('draft')
        ->and(DB::table('transfer_item_lot_consumptions')->count())->toBe(0)
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('2.0000');
});

/**
 * UNA TRANSFERENCIA NO PUEDE IRSE A SI MISMA: no hay traslado.
 */
test('test_una_transferencia_no_puede_irse_a_si_misma', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    expect(fn () => $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['origen'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    ))->toThrow(DomainException::class, 'domain.inventory.transferencia_misma_tienda');

    expect(DB::table('transfers')->count())->toBe(0);
});

/**
 * EL NUMERO: es del v2 y NO SE REPITE.
 */
test('test_el_numero_de_la_transferencia_es_del_v2_y_no_se_repite', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $primero = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $segundo = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $numeros = DB::table('transfers')->orderBy('id')->pluck('number')->all();

    expect($numeros)->toHaveCount(2)
        ->and($numeros[0])->toMatch('/^TR-\d{6}$/')
        ->and($numeros[1])->toMatch('/^TR-\d{6}$/')
        ->and($numeros[0])->not->toBe($numeros[1])
        ->and($primero->number)->toBe($numeros[0])
        ->and($segundo->number)->toBe($numeros[1]);
});

/**
 * UNA TRANSFERENCIA NO ES UNA COMPRA, NI UN INGRESO, NI UN GASTO: es el
 * mismo inventario en otro sitio. Y SU ASIENTO ES DE UN TIPO PROPIO.
 */
test('test_la_transferencia_no_es_una_compra_ni_un_ingreso_ni_un_gasto_y_su_asiento_es_de_un_tipo_propio', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $valorAntes = valorDelInventario();

    // Lo que hay ANTES: la compra que abre los lotes del escenario (NO es de
    // la transferencia) y ningun asiento.
    $comprasAntes = DB::table('purchases')->count();
    $lineasDeCompraAntes = DB::table('purchase_items')->count();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    $servicio->confirm($transferId);
    $servicio->receive($transferId);

    // 1. NO HAY COMPRA: el legacy multiplicaba una compra por cada articulo
    //    (P0 #17 del mapa funcional). La compra que hay es la que abre los
    //    lotes del escenario, y no ha cambiado.
    expect(DB::table('purchases')->count())->toBe($comprasAntes)
        ->and(DB::table('purchase_items')->count())->toBe($lineasDeCompraAntes)
        ->and(DB::table('purchase_totals')->count())->toBe(0);

    // 2. NI UN INGRESO, NI UN GASTO.
    expect(DB::table('incomes')->count())->toBe(0)
        ->and(DB::table('expenses')->count())->toBe(0);

    // 3. Y SU ASIENTO ES DE UN TIPO PROPIO, en el catalogo, y son DOS: uno por
    //    tienda (el libro guarda una tienda por asiento).
    $tipos = DB::table('ledger_entries')
        ->join('ledger_entry_types', 'ledger_entry_types.id', '=', 'ledger_entries.entry_type_id')
        ->distinct()
        ->pluck('ledger_entry_types.code')
        ->all();

    expect($tipos)->toBe(['inventory_transfer'])
        ->and(DB::table('ledger_entries')->count())->toBe(2)
        ->and(DB::table('ledger_entries')->where('store_id', $e['origen'])->count())->toBe(1)
        ->and(DB::table('ledger_entries')->where('store_id', $e['destino'])->count())->toBe(1);

    // 4. Y EL VALOR DE LA CADENA NO CAMBIA: el coste viaja con el lote.
    expect(valorDelInventario())->toBe($valorAntes);
});

/**
 * CADA TIENDA ASIENTA SU PARTE DEL TRASLADO, con SUS PROPIAS CUENTAS: el
 * libro guarda una tienda por asiento, y lo que no falta no se avisa.
 */
test('test_cada_tienda_asienta_su_parte_del_traslado_con_sus_propias_cuentas_y_el_aviso_es_por_cuentas_que_faltan', function () {
    $e = escenarioTransferencia();

    // La tienda DESTINO tiene OTRA cuenta de inventario: el plan puede
    // declarar una cuenta distinta en cada tienda, y cada una asienta su
    // parte con la suya.
    $otraCuenta = (int) DB::table('accounts')->insertGetId([
        'code' => '1300001',
        'name' => 'Inventario de la otra tienda',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('store_accounts')->where('store_id', $e['destino'])->where('role', 'inventory')->update([
        'account_id' => $otraCuenta,
        'updated_at' => now(),
    ]);

    $servicio = servicioTransferencia();

    $resultado = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    // Y NO HAY AVISO: las dos tiendas tienen lo que necesitan para asentar su
    // parte (el aviso es por CUENTAS QUE FALTAN, no por cuentas distintas).
    expect($resultado->accountingNotice)->toBeNull();

    $servicio->confirm($resultado->transferId);
    $servicio->receive($resultado->transferId);

    // El ORIGEN asienta con SU inventario, y el DESTINO con el suyo.
    $cuentasDelDestino = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $e['destino'])
        ->pluck('ledger_lines.account_code')
        ->all();

    expect($cuentasDelDestino)->toContain('1300001')
        ->and($cuentasDelDestino)->toContain('1310000');

    // Y CUANDO A UNA TIENDA LE FALTA LA CUENTA, EL AVISO ESTA: el traslado se
    // mueve igual, pero su parte no se asienta (el criterio de la F3-07).
    DB::table('store_accounts')
        ->where('store_id', $e['origen'])
        ->where('role', 'inventory_in_transit')
        ->delete();

    $otra = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    expect($otra->accountingNotice)->not->toBeNull();
});

/**
 * F3-49 — LA DEVOLUCION DE LA MERCADERIA EN CAMINO AL ORIGEN: el traslado
 * salio y volvio.
 *
 * EL HUECO que cierra: un traslado SOLO se anulaba desde BORRADOR. Con el
 * stock ya en camino no habia forma de revertirlo, y la mercaderia se quedaba
 * en ningun sitio para siempre.
 *
 * REGLAS que fija:
 *
 *  - EL ESTADO ES NUEVO (`returned`) y NO es `cancelled`: el traslado SALIO y
 *    VOLVIO. Anular es "nunca salio"; devolver es "salio y regreso";
 *  - EL STOCK VUELVE AL LOTE EXACTO del que salio (su TRAZA), no al mas
 *    antiguo disponible ni a un lote nuevo;
 *  - LA CONTABILIDAD NO SE REESCRIBE: el asiento del origen se revierte con un
 *    ASIENTO NUEVO (un hecho no se reescribe), y el destino no recibio, asi
 *    que no hay asiento suyo que revertir. La cuenta `1310000` del origen
 *    vuelve a CERO;
 *  - ES UNA SOLA TRANSACCION: stock, libro, estado y traza, o nada;
 *  - EL MOTIVO ES OBLIGATORIO, como en la anulacion;
 *  - Y UN TRASLADO RECIBIDO NO SE DEVUELVE: la operacion solo aplica en
 *    transito.
 */
test('test_la_mercaderia_en_camino_vuelve_al_lote_exacto_del_que_salio_y_el_traslado_queda_devuelto', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();
    $invariant = new StockInvariant(DB::connection());

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    $servicio->confirm($transferId);

    // EL STOCK SALIO DEL LOTE VIEJO: quedan 6 de 10, y el reciente no se toco.
    expect((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('6.0000')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_reciente'])->value('available'))->toBe('6.0000');

    $resultado = $servicio->returnToOrigin($transferId, 'El camion no pudo cruzar');

    // 1. EL ESTADO ES `returned`, Y NO ES `cancelled`: el traslado salio y
    //    volvio. Anular es "nunca salio"; devolver es "salio y regreso".
    expect($resultado->status)->toBe('returned')
        ->and((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('returned')
        ->and((string) DB::table('transfers')->where('id', $transferId)->value('notes'))
        ->toBe('El camion no pudo cruzar');

    // 2. EL STOCK VUELVE AL LOTE EXACTO del que salio (su traza): el viejo
    //    vuelve a 10, y el RECIENTE sigue en 6. Si el stock se repusiera en
    //    "el mas antiguo disponible" o en un lote nuevo, esta prueba caeria.
    $viejo = DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->first();
    $reciente = DB::table('inventory_lots')->where('id', $e['lote_a_reciente'])->first();

    expect((string) $viejo->available)->toBe('10.0000')
        ->and((string) $viejo->quantity_consumed)->toBe('4.0000')
        ->and((string) $viejo->quantity_returned)->toBe('4.0000')
        ->and((string) $reciente->available)->toBe('6.0000')
        ->and((string) $reciente->quantity_returned)->toBe('0.0000');

    // 3. Y NO NACE NINGUN LOTE NUEVO: el stock vuelve, no se reinventa.
    expect(DB::table('inventory_lots')->count())->toBe(2)
        ->and(DB::table('inventory_lots')->where('store_id', $e['destino'])->count())->toBe(0);

    // 4. LA TRAZA SIGUE ESCRITA: el hecho de que salio no se borra, se
    //    devuelve el stock.
    expect(DB::table('transfer_item_lot_consumptions')->count())->toBe(1);

    // 5. Y EL CACHE del origen cuadra con la suma de sus lotes.
    expect($invariant->holds($e['producto_a'], $e['origen']))->toBeTrue()
        ->and($invariant->cachedStock($e['producto_a'], $e['origen']))->toBe('16.0000')
        ->and($invariant->cachedStock($e['producto_a'], $e['destino']))->toBe('0');

    // 6. Y YA NO HAY NADA EN CAMINO: la ficha, el informe del transito y el
    //    inventario valorado leen la MISMA cifra del dominio.
    expect($servicio->transit($transferId)->inTransit)->toBeFalse()
        ->and($servicio->transit($transferId)->value)->toBe('0.0000')
        ->and($servicio->transitOf()->value)->toBe('0.0000')
        ->and($servicio->transitOf()->inTransit)->toBeFalse();
});

/**
 * LA DEVOLUCION EXIGE MOTIVO Y SOLO SE DEVUELVE LO QUE ESTA EN TRANSITO: un
 * borrador no ha movido nada, un traslado recibido ya llego, y un traslado ya
 * devuelto no se devuelve dos veces.
 */
test('test_la_devolucion_exige_motivo_y_solo_se_devuelve_lo_que_esta_en_transito', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '2'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    // 1. UN BORRADOR NO SE DEVUELVE: el stock ni siquiera ha salido (eso es
    //    ANULAR, que es otra operacion).
    expect(fn () => $servicio->returnToOrigin($transferId, 'Me he equivocado'))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_estado_no_valido');

    $servicio->confirm($transferId);

    // 2. SIN MOTIVO NO SE DEVUELVE: una devolucion sin motivo es una
    //    devolucion que nadie sabe por que se toco.
    expect(fn () => $servicio->returnToOrigin($transferId, '   '))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_devolucion_sin_motivo');

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('8.0000');

    // 3. CON MOTIVO: se devuelve, y el stock vuelve a su lote.
    $servicio->returnToOrigin($transferId, 'El camion no pudo cruzar');

    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('returned')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('10.0000');

    // 4. Y NO SE DEVUELVE DOS VECES: el stock no vuelve dos veces.
    expect(fn () => $servicio->returnToOrigin($transferId, 'Otra vez'))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_estado_no_valido');

    expect((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('10.0000');

    // 5. Y UN TRASLADO RECIBIDO NO SE DEVUELVE: la operacion solo aplica en
    //    transito. Lo que ya llego se devuelve con la operacion del destino.
    $otro = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->confirm($otro->transferId);
    $servicio->receive($otro->transferId);

    expect(fn () => $servicio->returnToOrigin($otro->transferId, 'Ya llego, pero lo quiero de vuelta'))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_estado_no_valido');

    expect((string) DB::table('transfers')->where('id', $otro->transferId)->value('status'))->toBe('received')
        ->and(DB::table('inventory_lots')->where('store_id', $e['destino'])->count())->toBe(1);
});

/**
 * LA CONTABILIDAD NO SE REESCRIBE: el asiento del origen se REVIERTE con un
 * ASIENTO NUEVO, el destino no tiene asiento que revertir (no recibio), y la
 * cuenta de la mercaderia en transito del origen vuelve a CERO.
 */
test('test_la_devolucion_no_reescribe_el_asiento_del_origen_lo_revierte_con_un_asiento_nuevo_y_la_cuenta_en_transito_vuelve_a_cero', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    $servicio->confirm($transferId);

    // 1. AL CONFIRMAR: UN asiento en el ORIGEN (DEBE transito / HABER
    //    inventario), y el libro del DESTINO no se ha tocado.
    $asientoDeLaSalida = DB::table('ledger_entries')->orderBy('id')->first();

    expect(DB::table('ledger_entries')->count())->toBe(1)
        ->and((int) $asientoDeLaSalida->store_id)->toBe($e['origen'])
        ->and((string) $asientoDeLaSalida->amount)->toBe('30.0000');

    $servicio->returnToOrigin($transferId, 'El camion no pudo cruzar');

    // 2. EL ASIENTO DE LA SALIDA NO SE HA TOCADO: un hecho no se reescribe.
    $asientos = DB::table('ledger_entries')->orderBy('id')->get();

    expect($asientos)->toHaveCount(2)
        ->and((int) $asientos[0]->id)->toBe((int) $asientoDeLaSalida->id)
        ->and((string) $asientos[0]->amount)->toBe('30.0000')
        // Y EL NUEVO es OTRO asiento, del mismo hecho (la transferencia), del
        // mismo tipo y por el mismo importe.
        ->and((int) $asientos[1]->store_id)->toBe($e['origen'])
        ->and((string) $asientos[1]->reference_type)->toBe('transfer')
        ->and((int) $asientos[1]->reference_id)->toBe($transferId)
        ->and((string) $asientos[1]->amount)->toBe('30.0000');

    // 3. Y EL ASIENTO NUEVO ES EL REVERSO: el DEBE es el INVENTARIO del
    //    origen y el HABER la MERCADERIA EN TRANSITO.
    $lineasNuevas = DB::table('ledger_lines')
        ->where('ledger_entry_id', (int) $asientos[1]->id)
        ->orderBy('id')
        ->get();

    expect($lineasNuevas)->toHaveCount(2)
        ->and((string) $lineasNuevas[0]->account_code)->toBe('1300000')
        ->and((string) $lineasNuevas[0]->debit)->toBe('30.0000')
        ->and((string) $lineasNuevas[0]->credit)->toBe('0.0000')
        ->and((string) $lineasNuevas[1]->account_code)->toBe('1310000')
        ->and((string) $lineasNuevas[1]->debit)->toBe('0.0000')
        ->and((string) $lineasNuevas[1]->credit)->toBe('30.0000');

    // 4. LA CUENTA EN TRANSITO DEL ORIGEN VUELVE A CERO, y la del inventario
    //    tambien: el stock esta otra vez en el almacen.
    expect(saldoDeLaCuenta($e['origen'], '1310000'))->toBe('0.0000')
        ->and(saldoDeLaCuenta($e['origen'], '1300000'))->toBe('0.0000');

    // 5. Y EL DESTINO NO TIENE NINGUN ASIENTO: no recibio, asi que no hay
    //    nada suyo que revertir.
    expect(DB::table('ledger_entries')->where('store_id', $e['destino'])->count())->toBe(0);

    // 6. Y EL TIPO DEL ASIENTO NUEVO ES EL PROPIO DEL TRASLADO: la
    //    devolucion no es una compra, ni un ingreso, ni un gasto.
    $tipos = DB::table('ledger_entries')
        ->join('ledger_entry_types', 'ledger_entry_types.id', '=', 'ledger_entries.entry_type_id')
        ->distinct()
        ->pluck('ledger_entry_types.code')
        ->all();

    expect($tipos)->toBe(['inventory_transfer'])
        ->and(DB::table('incomes')->count())->toBe(0)
        ->and(DB::table('expenses')->count())->toBe(0);
});

/**
 * LA DEVOLUCION ES UNA SOLA TRANSACCION: stock, libro, estado y traza, o
 * NADA. Si una linea no tiene traza de la que reponer, no se devuelve ninguna.
 */
test('test_la_devolucion_es_una_sola_transaccion_y_si_una_linea_no_tiene_traza_no_vuelve_ni_el_stock_ni_el_libro_ni_el_estado', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_reciente'], 'quantity' => '2'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $transferId = $alta->transferId;

    $servicio->confirm($transferId);

    expect(DB::table('transfer_item_lot_consumptions')->count())->toBe(2)
        ->and(DB::table('ledger_entries')->count())->toBe(1);

    // LA SEGUNDA LINEA se queda SIN traza: no hay a que lote reponerla.
    $lineas = DB::table('transfer_items')->where('transfer_id', $transferId)->orderBy('id')->get();

    DB::table('transfer_item_lot_consumptions')->where('transfer_item_id', (int) $lineas[1]->id)->delete();

    expect(fn () => $servicio->returnToOrigin($transferId, 'El camion no pudo cruzar'))
        ->toThrow(DomainException::class, 'domain.inventory.transferencia_linea_sin_traza');

    // Y NO QUEDA NADA ESCRITO: ni el stock de la PRIMERA linea (que ya se
    // habia repuesto dentro de la transaccion), ni el libro, ni el estado.
    expect((string) DB::table('transfers')->where('id', $transferId)->value('status'))->toBe('in_transit')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('available'))->toBe('6.0000')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_viejo'])->value('quantity_returned'))->toBe('0.0000')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote_a_reciente'])->value('available'))->toBe('4.0000')
        ->and(DB::table('ledger_entries')->count())->toBe(1)
        ->and($servicio->transit($transferId)->inTransit)->toBeTrue();
});

/**
 * El SALDO de una cuenta en el libro de UNA tienda: lo que el DEBE suma y lo
 * que el HABER quita.
 */
function saldoDeLaCuenta(int $storeId, string $cuenta): string
{
    $saldo = '0';

    $lineas = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $storeId)
        ->where('ledger_lines.account_code', $cuenta)
        ->get(['ledger_lines.debit', 'ledger_lines.credit']);

    foreach ($lineas as $linea) {
        $saldo = bcadd($saldo, (string) $linea->debit, 4);
        $saldo = bcsub($saldo, (string) $linea->credit, 4);
    }

    return $saldo;
}

/**
 * LA EVIDENCIA DE LA CONTABILIDAD: el INVENTARIO VALORADO dice que el stock
 * cambio de sitio, y el LIBRO dice las DOS PARTES del traslado.
 *
 * Y ESTA PRUEBA es la que sostiene la regla (un traslado se asienta en dos
 * asientos, uno por tienda, y no es una compra), y no una opinion:
 *
 *  - LA VERDAD DEL STOCK SON LOS LOTES, y el reporte que lo valora los lee
 *    (nunca el cache): el traslado ya se ve, POR TIENDA, sin escribir un
 *    solo asiento;
 *  - EL LIBRO es de UNA TIENDA por asiento (`ledger_entries.store_id`), y los
 *    reportes lo acotan por esa misma columna: un movimiento entre dos
 *    cuentas de dos tiendas NO CABE en un asiento de una sola tienda, y por
 *    eso son DOS;
 *  - y LA CUENTA DE LA MERCADERIA EN TRANSITO es la que dice el valor de lo
 *    que viaja: sin ella, el stock en camino no estaria en ninguna cuenta.
 *
 * Y LO QUE NO PUEDE SER: un ingreso (crearia riqueza) ni una compra (crearia
 * deuda). El valor total de la cadena no cambia: el stock cambio de sitio, no
 * de valor.
 */
test('test_el_inventario_valorado_dice_que_el_stock_cambio_de_sitio_y_el_libro_dice_las_dos_partes_del_traslado', function () {
    $e = escenarioTransferencia();
    $servicio = servicioTransferencia();

    $valorAntes = valorDelInventario();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->confirm($alta->transferId);
    $servicio->receive($alta->transferId);

    $reporte = new ValuedInventoryReport(DB::connection());

    // 1. EL ORIGEN: el stock que se fue ya no esta. Quedan 6 del lote viejo
    //    (7,5000) y 6 del reciente (3,2500): 12 unidades y 64,5000.
    $origen = $reporte->build(ReportScope::of([$e['origen']]));

    expect($origen['rows'])->toHaveCount(1)
        ->and($origen['rows'][0]['quantity'])->toBe('12.0000')
        ->and($origen['rows'][0]['value'])->toBe('64.5000')
        ->and($origen['totals']['value'])->toBe('64.5000');

    // 2. EL DESTINO: el stock que llego esta aqui, y vale lo mismo que valia
    //    en el origen: 4 unidades a 7,5000.
    $destino = $reporte->build(ReportScope::of([$e['destino']]));

    expect($destino['rows'])->toHaveCount(1)
        ->and($destino['rows'][0]['quantity'])->toBe('4.0000')
        ->and($destino['rows'][0]['value'])->toBe('30.0000')
        ->and($destino['totals']['value'])->toBe('30.0000');

    // 3. Y EL LIBRO DICE LAS DOS PARTES DEL TRASLADO: el DEBE de la mercaderia
    //    en transito en el ORIGEN, y el HABER de la mercaderia en transito en
    //    el DESTINO (con lo que la cuenta se vacia).
    $asientos = DB::table('ledger_entries')->orderBy('id')->get();

    expect($asientos)->toHaveCount(2)
        ->and((int) $asientos[0]->store_id)->toBe($e['origen'])
        ->and((int) $asientos[1]->store_id)->toBe($e['destino']);

    $lineas = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $e['origen'])
        ->orderBy('ledger_lines.id')
        ->get(['ledger_lines.account_code', 'ledger_lines.debit', 'ledger_lines.credit']);

    expect((string) $lineas[0]->account_code)->toBe('1310000')
        ->and((string) $lineas[0]->debit)->toBe('30.0000')
        ->and((string) $lineas[1]->account_code)->toBe('1300000')
        ->and((string) $lineas[1]->credit)->toBe('30.0000');

    // 4. Y NI UN INGRESO, NI UNA COMPRA, NI UN GASTO.
    expect(DB::table('incomes')->count())->toBe(0)
        ->and(DB::table('expenses')->count())->toBe(0);

    // 5. Y LA CADENA NO GANA NADA: el mismo valor, en otro sitio.
    expect(valorDelInventario())->toBe($valorAntes)
        ->and($origen['totals']['value'] === $destino['totals']['value'])->toBeFalse();
});
