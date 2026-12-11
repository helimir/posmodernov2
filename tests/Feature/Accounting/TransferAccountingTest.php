<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Accounting\Enums\AccountType;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Inventory\TransferNumber;
use App\Domain\Inventory\TransferService;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-47 â€” EL STOCK EN TRANSITO CON CUENTA Y ROL: lo que viaja ya vale, y vale
 * en el libro.
 *
 * EL HUECO que esta unidad cierra: un traslado EN TRANSITO es un stock que NO
 * esta en ninguna capa (ni en el origen ni en el destino) y su valor FALTA del
 * inventario valorado. Y el LIBRO tampoco lo decia: la mercaderia que viajaba
 * no estaba en ninguna cuenta. Un traslado sin asiento es un stock que la
 * contabilidad no puede ver, y una cuenta de mercaderia en transito que no
 * existe es un saldo que nadie puede auditar.
 *
 * REGLAS que fija:
 *
 *  - EL STOCK EN TRANSITO TIENE SU ROL PROPIO: `inventory_in_transit`, un
 *    valor del enum de Postgres `account_role` (como el pasivo de las
 *    tarjetas de regalo), y exige una cuenta de ACTIVO: el stock que viaja es
 *    un activo de la tienda. Y NO es un rol obligatorio del plan ni del
 *    cobro: una tienda sin el sigue cobrando (la decision de la F2-13b);
 *
 *  - LA CUENTA es un DATO del plan de cuentas: la de la tienda, no una
 *    cuenta escrita a mano. El catalogo de demostracion trae la suya
 *    (`1310000 Inventario de mercaderia en transito`);
 *
 *  - Y EL TRASLADO SE ASIENTA EN DOS PARTES, UNA POR TIENDA: al CONFIRMAR, un
 *    asiento en el ORIGEN (DEBE la mercaderia en transito, HABER el
 *    inventario del origen); al RECIBIR, un asiento en el DESTINO (DEBE el
 *    inventario del destino, HABER la mercaderia en transito del destino). Son
 *    DOS porque el libro guarda UNA tienda por asiento
 *    (`ledger_entries.store_id`): un movimiento entre dos cuentas de dos
 *    tiendas no cabe en un asiento de una sola tienda;
 *
 *  - Y CADA ASIENTO CUADRA POR DENTRO: el DEBE y el HABER son del mismo
 *    importe, y el importe es el del LOTE DE SALIDA (su `unit_cost` por la
 *    cantidad), el mismo valor que dice el stock en camino;
 *
 *  - Y EL TRASLADO SIGUE SIN SER UNA COMPRA, UN INGRESO NI UN GASTO: su
 *    asiento es de un tipo PROPIO, y el libro no recibe ni compras ni
 *    ingresos ni gastos;
 *
 *  - Y ANULAR UN BORRADOR NO MUEVE NADA: no habia movido nada, y no deja
 *    asiento;
 *
 *  - Y SI LA TIENDA NO TIENE LAS CUENTAS, EL HECHO NO SE BLOQUEA: el stock se
 *    mueve igual y lo que se avisa es la contabilidad (el criterio de la
 *    F3-07).
 */
uses(WithoutWrappingTransaction::class);

/**
 * EL ESCENARIO: dos almacenes, un producto con UN lote de 10 unidades a
 * 7,5000, y el PLAN DE CUENTAS de las dos tiendas (el inventario y la
 * mercaderia en transito).
 *
 * @return array<string, int|string> Los ids del escenario.
 */
function escenarioTrasladoContable(): array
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

    $producto = Product::create(['code' => 'HUMO-TRANS-LIB-001', 'name' => 'Producto que viaja']);

    // La ficha del producto en el almacen ORIGEN. El PRECIO DE VENTA es 25: si
    // el valor del traslado saliera de ahi, la prueba lo veria.
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $origen->id,
        'purchase_price' => '10',
        'sell_price' => '25',
        'quantity_in_stock' => '0',
    ]);

    $itemId = DB::table('purchase_items')->insertGetId([
        'purchase_id' => $purchaseId,
        'product_id' => $producto->id,
        'store_id' => $origen->id,
        'quantity' => '10',
        'unit_price' => '7.50',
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
        'quantity_received' => '10',
        'quantity_consumed' => '0',
        'quantity_returned' => '0',
        'unit_cost' => '7.50',
        'received_at' => '2026-01-01',
        'origin' => 'purchase',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El cache del origen, coherente con sus lotes.
    (new StockInvariant(DB::connection()))->refresh((int) $producto->id, (int) $origen->id);

    // EL PLAN DE CUENTAS: las dos tiendas con la cuenta del INVENTARIO y la
    // cuenta de la MERCADERIA EN TRANSITO.
    $inventario = (int) DB::table('accounts')->insertGetId([
        'code' => '1300000',
        'name' => 'Inventario de mercaderia',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $transito = (int) DB::table('accounts')->insertGetId([
        'code' => '1310000',
        'name' => 'Inventario de mercaderia en transito',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([(int) $origen->id, (int) $destino->id] as $tiendaId) {
        DB::table('store_accounts')->insert([
            'account_id' => $inventario,
            'store_id' => $tiendaId,
            'role' => 'inventory',
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('store_accounts')->insert([
            'account_id' => $transito,
            'store_id' => $tiendaId,
            'role' => 'inventory_in_transit',
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return [
        'origen' => (int) $origen->id,
        'destino' => (int) $destino->id,
        'producto' => (int) $producto->id,
        'lote' => (int) $lotId,
        'cuenta_inventario' => $inventario,
        'cuenta_transito' => $transito,
    ];
}

/**
 * El SERVICIO de las transferencias, con sus colaboradores.
 */
function servicioTrasladoContable(): TransferService
{
    return new TransferService(
        DB::connection(),
        new StockInvariant(DB::connection()),
        new TransferNumber(DB::connection()),
        new ChartOfAccounts(DB::connection()),
    );
}

/**
 * El SALDO de una cuenta en el libro de UNA tienda: lo que el DEBE suma y lo
 * que el HABER quita (el saldo natural de un activo).
 */
function saldoEnElLibro(int $storeId, string $cuenta): string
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
 * EL ROL del stock en transito es un valor del enum de Postgres, y exige una
 * cuenta de activo.
 */
test('test_el_stock_en_transito_tiene_su_rol_propio_en_el_conjunto_cerrado_de_los_roles', function () {
    // 1. EL ROL EXISTE, y es un valor del enum de Postgres.
    $roles = DB::select('SELECT unnest(enum_range(NULL::account_role))::text AS role');

    $valores = array_map(static fn ($fila): string => (string) $fila->role, $roles);

    expect($valores)->toContain('inventory_in_transit')
        ->and(AccountRole::tryFrom('inventory_in_transit'))->toBe(AccountRole::InventoryInTransit);

    // 2. Y EXIGE SU TIPO: el stock que viaja es un ACTIVO de la tienda.
    expect(AccountRole::InventoryInTransit->requiredType())->toBe(AccountType::Asset);

    // 3. Y NO ES OBLIGATORIO: una tienda sin el sigue cobrando (la decision
    //    de la F2-13b). Lo que no puede es asentar un traslado.
    expect(AccountRole::InventoryInTransit->esObligatorio())->toBeFalse()
        ->and(AccountRole::InventoryInTransit->esDelCobro())->toBeFalse();
});

/**
 * LA CUENTA del stock en transito es un DATO del plan de cuentas, y la
 * siembra la trae.
 */
test('test_el_plan_sembrado_declara_el_stock_en_transito_con_su_cuenta_de_activo', function () {
    // La tienda de DEMOSTRACION, con su plan sembrado.
    Store::create(['name' => 'Tienda de demostracion', 'code_name' => 'DEMO']);

    (new ChartOfAccountsSeeder)->run();

    $plan = new ChartOfAccounts(DB::connection());

    $roles = $plan->roles((int) DB::table('stores')->where('code_name', 'DEMO')->value('id'));

    expect($roles)->toHaveKey('inventory_in_transit')
        ->and($roles['inventory_in_transit'])->toBe('1310000');

    // Y la cuenta que lo cumple es de TIPO ACTIVO.
    $cuenta = DB::table('accounts')->where('code', '1310000')->first();

    expect($cuenta)->not->toBeNull()
        ->and((string) $cuenta->type)->toBe('asset');

    // Y el catalogo de CUENTAS la trae: una cuenta que solo existe en el plan
    // no se puede auditar.
    expect(DB::table('accounts')->where('code', '1310000')->count())->toBe(1);
});

/**
 * AL CONFIRMAR, EL STOCK QUE SALE SE ASIENTA EN EL ORIGEN: el DEBE es la
 * mercaderia en transito y el HABER el inventario del origen.
 */
test('test_al_confirmar_el_traslado_se_asienta_el_stock_en_transito_en_el_almacen_origen', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->confirm($alta->transferId);

    // 1. UN ASIENTO, y es del ORIGEN.
    $entradas = DB::table('ledger_entries')->get();

    expect($entradas)->toHaveCount(1)
        ->and((int) $entradas[0]->store_id)->toBe($e['origen'])
        ->and((string) $entradas[0]->reference_type)->toBe('transfer')
        ->and((int) $entradas[0]->reference_id)->toBe($alta->transferId)
        ->and((string) $entradas[0]->amount)->toBe('30.0000');

    // 2. EL DEBE ES LA MERCADERIA EN TRANSITO y el HABER el inventario.
    $lineas = DB::table('ledger_lines')->orderBy('id')->get();

    expect($lineas)->toHaveCount(2)
        ->and((string) $lineas[0]->account_code)->toBe('1310000')
        ->and((string) $lineas[0]->debit)->toBe('30.0000')
        ->and((string) $lineas[0]->credit)->toBe('0.0000')
        ->and((string) $lineas[1]->account_code)->toBe('1300000')
        ->and((string) $lineas[1]->debit)->toBe('0.0000')
        ->and((string) $lineas[1]->credit)->toBe('30.0000');

    // 3. Y EL LIBRO DEL ORIGEN CUADRA.
    $debe = '0';
    $haber = '0';

    foreach ($lineas as $linea) {
        $debe = bcadd($debe, (string) $linea->debit, 4);
        $haber = bcadd($haber, (string) $linea->credit, 4);
    }

    expect($debe)->toBe('30.0000')
        ->and($haber)->toBe('30.0000');

    // 4. Y LA CUENTA EN TRANSITO DEL ORIGIN vale el importe: la mercaderia
    //    que viaja ya esta en el libro, aunque no este en ninguna capa.
    expect(saldoEnElLibro($e['origen'], '1310000'))->toBe('30.0000');

    // 5. Y EL LIBRO DEL DESTINO NO SE HA TOCADO: el stock todavia no ha
    //    llegado, y lo que no ha llegado no se asienta.
    expect(DB::table('ledger_entries')->where('store_id', $e['destino'])->count())->toBe(0)
        ->and(DB::table('ledger_lines')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
            ->where('ledger_entries.store_id', $e['destino'])
            ->count())->toBe(0);
});

/**
 * AL RECIBIR, EL STOCK QUE LLEGA SE ASIENTA EN EL DESTINO: el DEBE es el
 * inventario del destino y el HABER la mercaderia en transito.
 */
test('test_al_recibir_el_traslado_se_asienta_el_stock_en_transito_en_el_almacen_destino', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->confirm($alta->transferId);
    $servicio->receive($alta->transferId);

    // 1. DOS ASIENTOS: uno por tienda. El del ORIGEN y el del DESTINO.
    $entradas = DB::table('ledger_entries')->orderBy('id')->get();

    expect($entradas)->toHaveCount(2)
        ->and((int) $entradas[0]->store_id)->toBe($e['origen'])
        ->and((int) $entradas[1]->store_id)->toBe($e['destino'])
        ->and((int) $entradas[1]->reference_id)->toBe($alta->transferId)
        ->and((string) $entradas[1]->amount)->toBe('30.0000');

    // 2. EL ASIENTO DEL DESTINO: el DEBE es el INVENTARIO del destino y el
    //    HABER la MERCADERIA EN TRANSITO del destino.
    $lineasDelDestino = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $e['destino'])
        ->orderBy('ledger_lines.id')
        ->get(['ledger_lines.account_code', 'ledger_lines.debit', 'ledger_lines.credit']);

    expect($lineasDelDestino)->toHaveCount(2)
        ->and((string) $lineasDelDestino[0]->account_code)->toBe('1300000')
        ->and((string) $lineasDelDestino[0]->debit)->toBe('30.0000')
        ->and((string) $lineasDelDestino[0]->credit)->toBe('0.0000')
        ->and((string) $lineasDelDestino[1]->account_code)->toBe('1310000')
        ->and((string) $lineasDelDestino[1]->debit)->toBe('0.0000')
        ->and((string) $lineasDelDestino[1]->credit)->toBe('30.0000');

    // 3. Y EL LIBRO DEL DESTINO CUADRA por dentro.
    $debe = '0';
    $haber = '0';

    foreach ($lineasDelDestino as $linea) {
        $debe = bcadd($debe, (string) $linea->debit, 4);
        $haber = bcadd($haber, (string) $linea->credit, 4);
    }

    expect($debe)->toBe('30.0000')
        ->and($haber)->toBe('30.0000');

    // 4. Y LA CUENTA EN TRANSITO SE VACIA: en el libro de la cadena, el stock
    //    que viajaba ya no vale nada (el DEBE del destino lo toma).
    expect(saldoEnElLibro($e['origen'], '1310000'))->toBe('30.0000')
        ->and(saldoEnElLibro($e['destino'], '1310000'))->toBe('-30.0000')
        ->and(bcadd(saldoEnElLibro($e['origen'], '1310000'), saldoEnElLibro($e['destino'], '1310000'), 4))->toBe('0.0000');
});

/**
 * EL VALOR que se asienta es el del LOTE DE SALIDA (su coste por la
 * cantidad), y no el precio de venta.
 */
test('test_el_valor_que_asienta_el_traslado_es_el_coste_del_lote_de_salida_por_la_cantidad', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->confirm($alta->transferId);

    // 4 unidades de un lote a 7,5000 son 30,0000. El precio de VENTA (25) no
    // aparece por ningun lado: un traslado no es una venta.
    expect((string) DB::table('ledger_entries')->value('amount'))->toBe('30.0000')
        ->and(saldoEnElLibro($e['origen'], '1310000'))->toBe('30.0000')
        ->and(saldoEnElLibro($e['origen'], '1300000'))->toBe('-30.0000');

    // Y EL VALOR que dice el stock en camino es el MISMO: el dominio no dice
    //    dos cifras.
    $transito = $servicio->transit($alta->transferId);

    expect($transito->inTransit)->toBeTrue()
        ->and($transito->value)->toBe('30.0000');
});

/**
 * UN TRASLADO NO ES UNA COMPRA, NI UN INGRESO, NI UN GASTO: su asiento es de
 * un tipo PROPIO.
 */
test('test_el_traslado_no_es_una_compra_ni_un_ingreso_ni_un_gasto_y_su_asiento_es_de_un_tipo_propio', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->confirm($alta->transferId);
    $servicio->receive($alta->transferId);

    // 1. EL TIPO DEL ASIENTO es el PROPIO del traslado, en el catalogo.
    $tipos = DB::table('ledger_entries')
        ->join('ledger_entry_types', 'ledger_entry_types.id', '=', 'ledger_entries.entry_type_id')
        ->distinct()
        ->pluck('ledger_entry_types.code')
        ->all();

    expect($tipos)->toBe(['inventory_transfer']);

    // 2. Y EL LIBRO NO RECIBE ni compras, ni ingresos, ni gastos.
    expect(DB::table('purchases')->count())->toBe(1)
        ->and(DB::table('incomes')->count())->toBe(0)
        ->and(DB::table('expenses')->count())->toBe(0);

    $tiposDelLibro = DB::table('ledger_entries')
        ->join('ledger_entry_types', 'ledger_entry_types.id', '=', 'ledger_entries.entry_type_id')
        ->distinct()
        ->pluck('ledger_entry_types.code')
        ->all();

    foreach (['purchase', 'expense', 'sale', 'sale_payment', 'bank_movement'] as $prohibido) {
        expect($tiposDelLibro)->not->toContain($prohibido);
    }
});

/**
 * ANULAR UN BORRADOR NO MUEVE NADA: no habia movido nada, y no deja asiento.
 */
test('test_un_traslado_anulado_no_deja_asiento_contable', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    $servicio->cancel($alta->transferId, 'El traslado se quedo en el almacen');

    // 1. NO HAY ASIENTO: nunca se movio nada, y lo que no se movio no se
    //    asienta.
    expect(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('ledger_lines')->count())->toBe(0);

    // 2. Y EL STOCK SIGUE EN EL ORIGEN.
    expect((string) DB::table('inventory_lots')->where('id', $e['lote'])->value('available'))->toBe('10.0000')
        ->and((string) DB::table('transfers')->where('id', $alta->transferId)->value('status'))->toBe('cancelled');
});

/**
 * SIN LAS CUENTAS, EL HECHO NO SE BLOQUEA: el stock se mueve y lo que se
 * avisa es la contabilidad (el criterio de la F3-07).
 */
test('test_sin_la_cuenta_del_stock_en_transito_el_traslado_se_mueve_pero_no_se_asienta_y_se_avisa', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    // La tienda ORIGEN se queda SIN la cuenta de la mercaderia en transito.
    DB::table('store_accounts')
        ->where('store_id', $e['origen'])
        ->where('role', 'inventory_in_transit')
        ->delete();

    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    // EL AVISO esta: la tienda no tiene donde asentar el traslado.
    expect($alta->accountingNotice)->not->toBeNull();

    $confirmacion = $servicio->confirm($alta->transferId);

    expect($confirmacion->accountingNotice)->not->toBeNull();

    // 1. EL STOCK SE MUEVE: el hecho no se bloquea.
    expect((string) DB::table('transfers')->where('id', $alta->transferId)->value('status'))->toBe('in_transit')
        ->and((string) DB::table('inventory_lots')->where('id', $e['lote'])->value('available'))->toBe('6.0000');

    // 2. PERO NO HAY ASIENTO: lo que no se puede asentar se avisa, no se
    //    inventa.
    expect(DB::table('ledger_entries')->count())->toBe(0);
});

/**
 * EL TRASLADO ENTERO: el HARNESS de la unidad.
 *
 * Se crea el traslado, se confirma (y el ORIGEN se asienta), se recibe (y el
 * DESTINO se asienta), y la cuenta de la mercaderia en transito queda VACIA en
 * el libro de la cadena.
 */
test('test_el_traslado_entero_asienta_las_dos_partes_del_libro_y_vacia_la_cuenta_de_la_mercaderia_en_transito', function () {
    $e = escenarioTrasladoContable();
    $servicio = servicioTrasladoContable();

    // 1. SE CREA el traslado (en borrador): no se mueve nada.
    $alta = $servicio->create(
        sourceStoreId: $e['origen'],
        destinationStoreId: $e['destino'],
        lines: [
            ['product_id' => $e['producto'], 'source_lot_id' => $e['lote'], 'quantity' => '4'],
        ],
        transferDate: new DateTimeImmutable('2026-11-05'),
    );

    expect(DB::table('ledger_entries')->count())->toBe(0);

    // 2. SE CONFIRMA: el stock sale del origen y el ORIGIN se asienta.
    $servicio->confirm($alta->transferId);

    expect(DB::table('ledger_entries')->count())->toBe(1)
        ->and((int) DB::table('ledger_entries')->value('store_id'))->toBe($e['origen'])
        ->and(saldoEnElLibro($e['origen'], '1310000'))->toBe('30.0000')
        ->and(saldoEnElLibro($e['origen'], '1300000'))->toBe('-30.0000')
        ->and(DB::table('ledger_entries')->where('store_id', $e['destino'])->count())->toBe(0);

    // 3. SE RECIBE: el stock llega al destino y el DESTINO se asienta.
    $servicio->receive($alta->transferId);

    expect(DB::table('ledger_entries')->count())->toBe(2)
        ->and((int) DB::table('ledger_entries')->where('store_id', $e['destino'])->count())->toBe(1)
        ->and(saldoEnElLibro($e['destino'], '1300000'))->toBe('30.0000')
        ->and(saldoEnElLibro($e['destino'], '1310000'))->toBe('-30.0000');

    // 4. LA CUENTA EN TRANSITO SE VACIA: en el libro de la cadena, el stock
    //    que viajaba ya no vale nada.
    expect(bcadd(saldoEnElLibro($e['origen'], '1310000'), saldoEnElLibro($e['destino'], '1310000'), 4))->toBe('0.0000');

    // 5. Y EL INVENTARIO VALORADO ya lo cuenta (el lote de destino).
    $loteDestino = DB::table('inventory_lots')->where('store_id', $e['destino'])->first();

    expect($loteDestino)->not->toBeNull()
        ->and((string) $loteDestino->unit_cost)->toBe('7.5000')
        ->and((string) $loteDestino->quantity_received)->toBe('4.0000')
        ->and((string) $loteDestino->available)->toBe('4.0000');
});
