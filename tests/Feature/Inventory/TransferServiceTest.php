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
 *  - Y LA CONTABILIDAD: una transferencia NO escribe en el libro. Mueve
 *    stock, no dinero: no es un ingreso, no es un gasto y no es una compra.
 *    El valor de la mercaderia viaja con el lote, y el total de la cadena no
 *    cambia.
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

    // EL PLAN DE CUENTAS: las dos tiendas con la MISMA cuenta de inventario.
    $cuentaId = (int) DB::table('accounts')->insertGetId([
        'code' => '1300000',
        'name' => 'Inventario de mercaderia',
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
    }

    $escenario['cuenta_inventario'] = $cuentaId;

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
 * mismo inventario en otro sitio. Y NO ESCRIBE EN EL LIBRO.
 */
test('test_la_transferencia_no_es_una_compra_ni_un_ingreso_y_no_escribe_en_el_libro', function () {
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

    // 3. Y NO ESCRIBE EN EL LIBRO: el plan de cuentas de las dos tiendas tiene
    //    la cuenta de inventario (`1300000`), asi que una compra SI se
    //    asientaria. Una transferencia no: mueve stock, no dinero.
    expect(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('ledger_lines')->count())->toBe(0);

    // 4. Y EL VALOR DE LA CADENA NO CAMBIA: el coste viaja con el lote.
    expect(valorDelInventario())->toBe($valorAntes);
});

/**
 * EL AVISO DE CONTABILIDAD: cuando las dos tiendas tienen cuentas de
 * inventario DISTINTAS, el traslado no se puede asentar (el libro guarda UNA
 * tienda por asiento) y eso se avisa. El hecho no se bloquea.
 */
test('test_con_cuentas_de_inventario_distintas_la_transferencia_no_se_asienta_y_se_avisa', function () {
    $e = escenarioTransferencia();

    // La tienda DESTINO tiene OTRA cuenta de inventario: el plan puede
    // declarar una cuenta distinta en cada tienda.
    $otraCuenta = (int) DB::table('accounts')->insertGetId([
        'code' => '1300001',
        'name' => 'Inventario de la otra tienda',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('store_accounts')->where('store_id', $e['destino'])->update([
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

    // EL AVISO esta (las dos cuentas son distintas) y el libro no se toca.
    expect($resultado->accountingNotice)->not->toBeNull()
        ->and(DB::table('ledger_entries')->count())->toBe(0);

    // Y CON LA MISMA cuenta en las dos tiendas, no hay aviso: el saldo de la
    // cuenta no cambia (el stock cambio de sitio, no de valor).
    DB::table('store_accounts')->where('store_id', $e['destino'])->update([
        'account_id' => $e['cuenta_inventario'],
        'updated_at' => now(),
    ]);

    $otro = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto_a'], 'source_lot_id' => $e['lote_a_viejo'], 'quantity' => '1'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    expect($otro->accountingNotice)->toBeNull();
});

/**
 * LA EVIDENCIA DE LA CONTABILIDAD: el INVENTARIO VALORADO dice que el stock
 * cambio de sitio, y el LIBRO no dice nada.
 *
 * Y ESTA PRUEBA es la que sostiene la regla (una transferencia no escribe en
 * el libro), y no una opinion:
 *
 *  - LA VERDAD DEL STOCK SON LOS LOTES, y el reporte que lo valora los lee
 *    (nunca el cache): el traslado ya se ve, POR TIENDA, sin escribir un
 *    solo asiento;
 *  - EL LIBRO es de UNA TIENDA por asiento (`ledger_entries.store_id`), y los
 *    reportes lo acotan por esa misma columna: un movimiento entre dos
 *    cuentas de dos tiendas NO CABE en un asiento de una sola tienda, y el
 *    que se escribiera dejaria mal el libro de una de las dos;
 *  - y EL CATALOGO DE CUENTAS no tiene cuenta de mercaderia en transito, ni
 *    el catalogo de roles la tiene: asentar el traslado en las dos tiendas
 *    exigiria una cuenta nueva y una decision de contabilidad que no es de
 *    esta unidad.
 *
 * Y LO QUE NO PUEDE SER: un ingreso (crearia riqueza) ni una compra (crearia
 * deuda). El valor total de la cadena no cambia: el stock cambio de sitio, no
 * de valor.
 */
test('test_el_inventario_valorado_dice_que_el_stock_cambio_de_sitio_y_el_libro_no_dice_nada', function () {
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

    // 3. Y EL LIBRO NO DICE NADA: ni un asiento, ni una linea, ni un ingreso,
    //    ni una compra, ni un gasto.
    expect(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('ledger_lines')->count())->toBe(0)
        ->and(DB::table('incomes')->count())->toBe(0)
        ->and(DB::table('expenses')->count())->toBe(0);

    // 4. Y LA CADENA NO GANA NADA: el mismo valor, en otro sitio.
    expect(valorDelInventario())->toBe($valorAntes)
        ->and($origen['totals']['value'] === $destino['totals']['value'])->toBeFalse();
});
