<?php

use App\Domain\Inventory\LotConsumer;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Purchasing\SupplierService;
use App\Domain\Reports\ReportScope;
use App\Domain\Reports\ValuedInventoryReport;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;
use Tests\Support\AccountCatalogue;

/**
 * F3-42-T — EL VALOR DEL STOCK Y LOS AJUSTES QUE FALTAN (proveedor y banco).
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: la firma deja las cifras en
 * `opening_balances` (el ACTA) y el estado OPERATIVO del v2 se deriva de
 * HECHOS. Y hay dos hechos que NO llegaban:
 *
 *  - el STOCK: el lote de apertura no se puede REBAJAR (su `origin` es un dato
 *    inmutable de nacimiento, ADR-0004, y `available >= 0` prohibe lo
 *    negativo), asi que una certificacion corregida a la baja se corrige
 *    CONSUMIENDO (del FIFO, con su traza), no bajando el lote;
 *  - el PROVEEDOR: su libro (`supplier_ledger_entries`) tiene el movimiento de
 *    apertura, pero no tiene el de AJUSTE: el mismo tratamiento que el
 *    cliente (el delta con su signo, en la misma transaccion que el asiento,
 *    auditado, e idempotente por el delta).
 *
 * Reglas que fija:
 *
 *  - EL LOTE DE APERTURA LLEVA EL VALOR: el coste unitario es el valor
 *    certificado entre la cantidad certificada, y el inventario valorado dice
 *    lo que vale el almacen (sin valor, el inventario valorado miente).
 *  - CORREGIR EL STOCK ES UN CONSUMO, NO UN REBAJO: la certificacion
 *    corregida a la baja se consume del FIFO, con su traza, y el lote que ya
 *    existe NO se toca.
 *  - EL DELTA ES LA IDEMPOTENCIA: si es cero, no se escribe nada, y la
 *    correccion se puede correr dos veces.
 *  - EL AJUSTE Y EL ASIENTO DE CORRECCION ENTRAN EN LA MISMA TRANSACCION: o
 *    entra el estado operativo y el libro, o no entra ninguno.
 *  - EL PROVEEDOR Y EL BANCO TIENEN SU AJUSTE: el proveedor, con el delta en
 *    su libro; y la cuenta bancaria, que NO tiene mini-libro (su estado
 *    operativo ES el libro) y se corrige con el asiento del delta.
 *  - EL ANTICIPO DEL PROVEEDOR NO SE TRASLADA, Y SE DICE: el saldo del
 *    proveedor es una deuda, y una deuda no es negativa; lo que el legacy
 *    pago de mas no existe en el v2, y eso se dice con su cifra.
 *  - EL REDONDEO DEL COSTE UNITARIO NO ES UN DESFASE: el valor certificado es
 *    la verdad, el lote lleva el coste unitario, y al multiplicar puede
 *    aparecer una fraccion por producto: el desfase se mide por la CANTIDAD.
 */
function escena_del_valor_del_stock(): array
{
    $tienda = Store::create(['name' => 'Sucursal del valor']);

    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina.valor@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    foreach ([
        'cash' => ['1100000', 'Efectivo y caja', 'asset'],
        'receivable' => ['1200000', 'Cuentas por cobrar', 'asset'],
        'liability' => ['2100000', 'Cuentas por pagar', 'liability'],
        'equity' => ['3100000', 'Capital social', 'equity'],
        'inventory' => ['1300000', 'Inventario de mercaderia', 'asset'],
    ] as $rol => [$codigo, $nombre, $tipo]) {
        DB::table('store_accounts')->insert([
            'account_id' => AccountCatalogue::ensure($codigo, $nombre, $tipo),
            'store_id' => $tienda->id,
            'role' => $rol,
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $producto = Product::create(['code' => 'CAFE-V01', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    $proveedorId = (int) DB::table('suppliers')->insertGetId([
        'name' => 'Distribuidora del Sur',
        'tax_id' => 'PRO-V01',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('supplier_stores')->insert([
        'supplier_id' => $proveedorId,
        'store_id' => $tienda->id,
        'status' => 'active',
        'sort_order' => 0,
        'balance' => '0.0000',
        'due' => '0.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    AccountCatalogue::ensure('1110000', 'Banco de la tienda', 'asset');

    $bancoId = (int) DB::table('bank_accounts')->insertGetId([
        'name' => 'Banco de la tienda',
        'number' => 'V01-0001',
        'is_active' => true,
        'opening_balance' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('bank_account_stores')->insert([
        'bank_account_id' => $bancoId,
        'store_id' => $tienda->id,
        'status' => 'active',
        'sort_order' => 0,
        'opening_balance' => 0,
        'account_code' => '1110000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [
        'store_id' => (int) $tienda->id,
        'product_id' => (int) $producto->id,
        'proveedor_id' => $proveedorId,
        'banco_id' => $bancoId,
        'user_id' => (int) $firma->id,
    ];
}

/**
 * Un SALDO DE APERTURA CERTIFICADO.
 *
 * @param  array<string, mixed>  $atributos
 */
function certificacion_del_valor(array $atributos): OpeningBalance
{
    return OpeningBalance::create(array_merge([
        'store_id' => null,
        'kind' => 'stock',
        'amount' => '0.0000',
        'as_of' => '2026-12-01',
        'certified_at' => '2026-12-01 06:17:00',
        'certified_by' => (int) (User::query()->value('id') ?? 0),
    ], $atributos));
}

/**
 * LA CARGA SE CORRIGE: la certificacion vuelve a firmarse con OTRAS cifras.
 *
 * @param  array<string, string>  $cifras
 */
function corregir_la_carga_del_valor(OpeningBalance $certificacion, array $cifras): void
{
    DB::table('opening_balances')
        ->where('id', $certificacion->id)
        ->update($cifras + ['updated_at' => now()]);
}

/**
 * El LOTE de apertura de un producto.
 */
function lote_de_apertura_del_valor(int $storeId, int $productId): ?object
{
    return DB::table('inventory_lots')
        ->where('store_id', $storeId)
        ->where('product_id', $productId)
        ->where('origin', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * El INVENTARIO VALORADO de una tienda: lo que hay y lo que vale.
 *
 * @return array{rows: list<array<string, mixed>>, totals: array{quantity: string, value: string}}
 */
function inventario_valorado_del_valor(int $storeId): array
{
    return (new ValuedInventoryReport(DB::connection()))->build(ReportScope::of([$storeId]));
}

/**
 * Los MOVIMIENTOS del libro de un proveedor.
 *
 * @return list<object>
 */
function movimientos_del_proveedor_del_valor(int $storeId, int $supplierId): array
{
    return DB::table('supplier_ledger_entries')
        ->where('store_id', $storeId)
        ->where('supplier_id', $supplierId)
        ->orderBy('id')
        ->get()
        ->all();
}

/**
 * El NETO de una cuenta en el LIBRO: lo que tiene DEBE menos HABER.
 */
function neto_de_la_cuenta_en_el_libro(int $storeId, string $cuenta): string
{
    $debe = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $storeId)
        ->where('ledger_lines.account_code', $cuenta)
        ->sum('ledger_lines.debit');

    $haber = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $storeId)
        ->where('ledger_lines.account_code', $cuenta)
        ->sum('ledger_lines.credit');

    return (string) BigDecimal::of((string) ($debe ?? '0'))
        ->minus(BigDecimal::of((string) ($haber ?? '0')))
        ->toScale(4, RoundingMode::HALF_UP);
}

/**
 * Una VENTA que se lleva unidades del almacen: el caso en el que el stock que
 * queda NO da para la correccion.
 */
function vender_unidades_del_valor(int $storeId, int $productId, string $quantity): void
{
    $saleId = DB::table('sales')->insertGetId([
        'store_id' => $storeId,
        'sale_date' => '2026-12-02',
        'status' => 'confirmed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $saleItemId = DB::table('sale_items')->insertGetId([
        'sale_id' => $saleId,
        'product_id' => $productId,
        'store_id' => $storeId,
        'quantity' => $quantity,
        'unit_price' => '25.0000',
        'discount' => 0,
        'tax_rate_snapshot' => 16,
        'tax_amount' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    (new LotConsumer(DB::connection(), new StockInvariant(DB::connection())))
        ->consume($productId, $storeId, $saleItemId, $quantity);
}

/**
 * EL LOTE DE APERTURA LLEVA EL VALOR CERTIFICADO.
 *
 * REGLA que fija este test: *el lote dice lo que vale el almacen*. El coste
 * unitario sale del valor certificado entre la cantidad certificada, y el
 * inventario valorado (que se deriva de los lotes) dice la misma cifra. Sin
 * valor, el inventario valorado miente.
 */
test('test_el_lote_de_apertura_lleva_el_valor_certificado_y_el_inventario_valorado_lo_dice', function () {
    $escena = escena_del_valor_del_stock();

    certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '250.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura_del_valor($escena['store_id'], $escena['product_id']);
    $informe = inventario_valorado_del_valor($escena['store_id']);

    expect($codigo)->toBe(0)
        // El COSTE UNITARIO es el valor certificado entre la cantidad.
        ->and((string) $lote->unit_cost)->toBe('25.0000')
        // Y EL INVENTARIO VALORADO dice lo que vale el almacen.
        ->and($informe['totals']['quantity'])->toBe('10.0000')
        ->and($informe['totals']['value'])->toBe('250.0000');
});

/**
 * CORREGIR EL STOCK ES UN CONSUMO, NO UN REBAJO.
 *
 * REGLA que fija este test: *un lote no se reBAJA: se CONSUME*. La
 * certificacion corregida a la baja (8 unidades por 200.0000, en vez de 10 por
 * 250.0000) deja el almacen con 8 unidades por 200.0000, y el lote que ya
 * existe NO se toca: lo que entro en el almacen sigue siendo 10, y lo que se
 * llevo la correccion es un CONSUMO con su traza.
 */
test('test_la_certificacion_corregida_a_la_baja_consume_el_fifo_y_no_rebaja_el_lote', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '250.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Y AHORA la carga se corrige: la certificacion vuelve a firmarse con 8
    // unidades por 200.0000.
    corregir_la_carga_del_valor($certificacion, ['quantity' => '8.0000', 'amount' => '200.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio el valor del stock del corte.',
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura_del_valor($escena['store_id'], $escena['product_id']);
    $informe = inventario_valorado_del_valor($escena['store_id']);

    $traza = DB::table('opening_balance_lot_consumptions')
        ->where('store_id', $escena['store_id'])
        ->get();

    expect($codigo)->toBe(0)
        // El LOTE NO SE REBAJA: lo que entro en el almacen sigue siendo 10.
        ->and((string) $lote->quantity_received)->toBe('10.0000')
        // Y lo que se llevo la correccion es un CONSUMO.
        ->and((string) $lote->quantity_consumed)->toBe('2.0000')
        ->and((string) $lote->available)->toBe('8.0000')
        // Y EL ESTADO OPERATIVO dice lo que dice el acta.
        ->and($informe['totals']['quantity'])->toBe('8.0000')
        ->and($informe['totals']['value'])->toBe('200.0000')
        // Y EL CACHE del stock va con los lotes.
        ->and((new StockInvariant(DB::connection()))->cachedStock($escena['product_id'], $escena['store_id']))->toBe('8.0000')
        // Y LA TRAZA del consumo: que certificacion, que lote, cuanto y a que
        // coste.
        ->and($traza)->toHaveCount(1)
        ->and((int) $traza->first()->opening_balance_id)->toBe((int) $certificacion->id)
        ->and((int) $traza->first()->lot_id)->toBe((int) $lote->id)
        ->and((string) $traza->first()->quantity)->toBe('2.0000')
        ->and((string) $traza->first()->unit_cost)->toBe('25.0000');
});

/**
 * EL AJUSTE DEL STOCK ES IDEMPOTENTE: EL DELTA LO ES.
 *
 * REGLA que fija este test: *la correccion se puede correr dos veces sin
 * duplicar*. La segunda vez el delta ya es cero (los hechos dicen lo que dice
 * el acta), y no se escribe nada: ni un consumo mas, ni otra traza.
 */
test('test_el_ajuste_del_stock_es_idempotente_por_el_delta', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '250.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_valor($certificacion, ['quantity' => '8.0000', 'amount' => '200.0000']);

    $primera = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio el valor del stock del corte.',
        '--confirm' => true,
    ]);

    $segunda = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio el valor del stock del corte.',
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura_del_valor($escena['store_id'], $escena['product_id']);

    expect($primera)->toBe(0)
        ->and($segunda)->toBe(0)
        ->and((string) $lote->quantity_consumed)->toBe('2.0000')
        ->and(DB::table('opening_balance_lot_consumptions')
            ->where('store_id', $escena['store_id'])
            ->count())->toBe(1)
        // Y EL LIBRO: el asiento de correccion es UNO.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'ledger_entry')
            ->count())->toBe(1);
});

/**
 * EL CONSUMO DEL STOCK Y EL ASIENTO DE CORRECCION ENTRAN EN LA MISMA
 * TRANSACCION.
 *
 * REGLA que fija este test: *o entra el estado operativo y el libro, o no
 * entra ninguno*. Si el almacen NO tiene las unidades que la correccion pide
 * (porque ya se vendieron), la correccion NO se puede hacer, y entonces no
 * se escribe ni el consumo ni el asiento: un estado operativo corregido con
 * un libro sin corregir es LA MITAD DE LA VERDAD.
 */
test('test_el_consumo_del_stock_y_el_asiento_de_correccion_entran_en_la_misma_transaccion', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '250.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Y SE VENDEN 9 de las 10: del almacen solo queda 1.
    vender_unidades_del_valor($escena['store_id'], $escena['product_id'], '9.0000');

    // Y la certificacion se corrige a la baja: 8 unidades. El consumo de 2 no
    // cabe en el almacen que queda.
    corregir_la_carga_del_valor($certificacion, ['quantity' => '8.0000', 'amount' => '200.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio el valor del stock del corte.',
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura_del_valor($escena['store_id'], $escena['product_id']);

    expect($codigo)->toBe(1)
        // EL CONSUMO NO entra: la transaccion entera se ha revertido.
        ->and(DB::table('opening_balance_lot_consumptions')
            ->where('store_id', $escena['store_id'])
            ->count())->toBe(0)
        // Y EL LIBRO tampoco: no hay ni un asiento de correccion.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'ledger_entry')
            ->count())->toBe(0)
        // Y EL LOTE sigue como estaba (9 vendidos, 0 consumidos por la
        // correccion).
        ->and((string) $lote->quantity_consumed)->toBe('9.0000');
});

/**
 * EL AJUSTE DEL STOCK QUEDA AUDITADO.
 *
 * REGLA que fija este test: *el ajuste del estado operativo queda escrito
 * donde se busca*: en la auditoria de negocio, que es la que se consulta
 * cuando alguien pregunta por que el almacen tiene menos unidades que el
 * acta.
 */
test('test_el_ajuste_del_stock_queda_auditado', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '250.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_valor($certificacion, ['quantity' => '8.0000', 'amount' => '200.0000']);

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio el valor del stock del corte.',
        '--confirm' => true,
    ]);

    $auditoria = DB::table('audit_logs')
        ->where('action', 'opening_balance.adjusted')
        ->orderBy('id')
        ->get();

    expect($auditoria)->toHaveCount(1, 'El ajuste no quedo auditado.')
        ->and((string) $auditoria->first()->entity_type)->toBe('opening_balance')
        ->and((int) $auditoria->first()->entity_id)->toBe((int) $certificacion->id)
        ->and((int) $auditoria->first()->store_id)->toBe($escena['store_id'])
        ->and((string) $auditoria->first()->context)->toContain('-2.0000')
        ->and((string) $auditoria->first()->context)->toContain('La direccion financiera corrigio el valor del stock del corte.');
});

/**
 * EL PROVEEDOR TIENE SU AJUSTE: EL DELTA CON SU SIGNO, EN SU LIBRO.
 *
 * REGLA que fija este test: *el proveedor recibe el mismo tratamiento que el
 * cliente*. Su libro admite un delta como un movimiento mas, con su signo, y
 * el saldo DERIVADO (la suma con signo de sus movimientos) pasa a ser el que
 * dice el acta.
 */
test('test_el_saldo_corregido_del_proveedor_llega_a_su_libro_con_el_delta', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['proveedor_id'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect(app(SupplierService::class)->balance($escena['proveedor_id'], $escena['store_id']))->toBe('100.0000');

    // Y AHORA la carga se corrige: el proveedor debe 150.
    corregir_la_carga_del_valor($certificacion, ['amount' => '150.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del proveedor.',
        '--confirm' => true,
    ]);

    $movimientos = movimientos_del_proveedor_del_valor($escena['store_id'], $escena['proveedor_id']);
    $servicio = app(SupplierService::class);

    expect($codigo)->toBe(0)
        ->and($movimientos)->toHaveCount(2)
        // El primero es la apertura, con SU importe.
        ->and((string) $movimientos[0]->amount)->toBe('100.0000')
        ->and((string) $movimientos[0]->type)->toBe('opening')
        // Y el segundo es el AJUSTE: el DELTA, con su signo.
        ->and((string) $movimientos[1]->amount)->toBe('50.0000')
        ->and((string) $movimientos[1]->type)->toBe('opening_adjustment')
        // Y el ajuste dice de que certificacion viene.
        ->and((int) $movimientos[1]->opening_balance_id)->toBe((int) $certificacion->id)
        // Y EL SALDO es el que dice el acta, y la DEUDA tambien.
        ->and($servicio->balance($escena['proveedor_id'], $escena['store_id']))->toBe('150.0000')
        ->and($servicio->due($escena['proveedor_id'], $escena['store_id']))->toBe('150.0000')
        // Y EL CACHE del bridge va con el saldo derivado.
        ->and((string) DB::table('supplier_stores')
            ->where('supplier_id', $escena['proveedor_id'])
            ->where('store_id', $escena['store_id'])
            ->value('balance'))->toBe('150.0000');
});

/**
 * UN AJUSTE A LA BAJA DEL PROVEEDOR RESTA: EL DELTA LLEGA CON SU SIGNO.
 *
 * REGLA que fija este test: *un movimiento nunca se guarda por su magnitud*.
 * Si la carga se corrige a la baja, el ajuste RESTA: el saldo del proveedor es
 * la suma con signo de sus movimientos.
 */
test('test_un_ajuste_a_la_baja_resta_el_saldo_del_proveedor', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['proveedor_id'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_valor($certificacion, ['amount' => '40.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del proveedor.',
        '--confirm' => true,
    ]);

    $movimientos = movimientos_del_proveedor_del_valor($escena['store_id'], $escena['proveedor_id']);

    expect($codigo)->toBe(0)
        ->and($movimientos)->toHaveCount(2)
        ->and((string) $movimientos[1]->amount)->toBe('-60.0000')
        ->and(app(SupplierService::class)->balance($escena['proveedor_id'], $escena['store_id']))->toBe('40.0000');
});

/**
 * EL AJUSTE DEL PROVEEDOR ES IDEMPOTENTE POR EL DELTA.
 *
 * REGLA que fija este test: *la correccion se puede correr dos veces sin
 * duplicar*. La segunda vez el delta ya es cero, y no se escribe nada.
 */
test('test_el_ajuste_del_proveedor_es_idempotente_por_el_delta', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['proveedor_id'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_valor($certificacion, ['amount' => '150.0000']);

    $primera = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del proveedor.',
        '--confirm' => true,
    ]);

    $segunda = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del proveedor.',
        '--confirm' => true,
    ]);

    expect($primera)->toBe(0)
        ->and($segunda)->toBe(0)
        ->and(DB::table('supplier_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening_adjustment')
            ->count())->toBe(1)
        ->and(app(SupplierService::class)->balance($escena['proveedor_id'], $escena['store_id']))->toBe('150.0000');
});

/**
 * EL AJUSTE DEL PROVEEDOR Y EL ASIENTO DE CORRECCION ENTRAN EN LA MISMA
 * TRANSACCION.
 *
 * REGLA que fija este test: *o entra el estado operativo y el libro, o no
 * entra ninguno*. Un proveedor sin FICHA en la tienda no tiene donde dejar su
 * movimiento, y la correccion falla DENTRO de la transaccion.
 */
test('test_el_ajuste_del_proveedor_y_el_asiento_de_correccion_entran_en_la_misma_transaccion', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['proveedor_id'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_valor($certificacion, ['amount' => '150.0000']);

    // Y el proveedor PIERDE la ficha en la tienda: su movimiento no tiene donde
    // dejar el cache del saldo, y la correccion falla DENTRO de la
    // transaccion.
    DB::table('supplier_stores')
        ->where('supplier_id', $escena['proveedor_id'])
        ->where('store_id', $escena['store_id'])
        ->delete();

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del proveedor.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(1)
        // EL AJUSTE NO entra: la transaccion entera se ha revertido.
        ->and(DB::table('supplier_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening_adjustment')
            ->count())->toBe(0)
        // Y EL LIBRO tampoco: no hay ni un asiento de correccion.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'ledger_entry')
            ->count())->toBe(0);
});

/**
 * LA CUENTA BANCARIA SE CORRIGE CON SU DELTA, EN EL LIBRO.
 *
 * REGLA que fija este test: *la cuenta bancaria NO tiene mini-libro*: su
 * estado operativo ES el libro (su dinero vive en su cuenta contable), y por
 * eso su ajuste es el ASIENTO con el delta. No hay dos verdades que cuadrar:
 * hay una.
 */
test('test_la_cuenta_bancaria_se_corrige_con_su_delta_en_el_libro', function () {
    $escena = escena_del_valor_del_stock();

    $certificacion = certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'cash',
        'bank_account_id' => $escena['banco_id'],
        'amount' => '500.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect(neto_de_la_cuenta_en_el_libro($escena['store_id'], '1110000'))->toBe('500.0000');

    corregir_la_carga_del_valor($certificacion, ['amount' => '400.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo de la cuenta bancaria.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0)
        // EL LIBRO dice lo que dice el acta.
        ->and(neto_de_la_cuenta_en_el_libro($escena['store_id'], '1110000'))->toBe('400.0000')
        // Y NO HAY un mini-libro de la cuenta bancaria: su verdad es el libro.
        ->and(DB::table('customer_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->count())->toBe(0);
});

/**
 * EL ANTICIPO DEL PROVEEDOR NO SE TRASLADA, Y SE DICE CON SU CIFRA.
 *
 * REGLA que fija este test: *el saldo del proveedor es una deuda, y una deuda
 * no es negativa*. Lo que el legacy pago de mas (un anticipo) NO se traslada al
 * v2, y eso se dice EN VOZ ALTA, con la cifra: el operador tiene que saber
 * que hay un anticipo que se ha dejado fuera.
 */
test('test_el_anticipo_del_proveedor_no_se_traslada_y_el_comando_lo_dice_con_su_cifra', function () {
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $csv = sys_get_temp_dir().'/anticipo-'.bin2hex(random_bytes(6)).'.csv';

    $codigo = Artisan::call('ops:extract-legacy-balances', [
        '--store' => 1,
        '--out' => $csv,
        '--as-of' => '2026-12-01',
    ]);

    $salida = Artisan::output();
    $lineas = array_map('trim', file($csv, FILE_IGNORE_NEW_LINES) ?: []);

    expect($codigo)->toBe(1) // FALTAN los valores del stock: el fichero no se puede cargar.
        // Y SE DICE, con su cifra.
        ->and($salida)->toContain('ANTICIPOS')
        ->and($salida)->toContain('25.0000')
        ->and($salida)->toContain('Proveedor 1')
        // Y LO QUE EL LEGACY PAGO DE MAS NO SE TRASLALA: se carga con cero.
        ->and($lineas)->toContain('supplier_balance,1,,0.0000,2026-12-01');

    @unlink($csv);
});

/**
 * EL REDONDEO DEL COSTE UNITARIO NO ES UN DESFASE.
 *
 * REGLA que fija este test: *el valor certificado es la verdad, y el desfase
 * se mide por la CANTIDAD*. El coste unitario sale de dividir el valor
 * certificado entre la cantidad, y al redondear a escala 4 puede aparecer una
 * fraccion (0.0001) por producto: eso NO es un desfase.
 */
test('test_el_redondeo_del_coste_unitario_no_es_un_desfase', function () {
    $escena = escena_del_valor_del_stock();

    certificacion_del_valor([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '3.0000',
        'amount' => '10.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $salida = Artisan::output();
    $lote = lote_de_apertura_del_valor($escena['store_id'], $escena['product_id']);
    $informe = inventario_valorado_del_valor($escena['store_id']);

    expect($codigo)->toBe(0)
        // El coste unitario es el valor certificado entre la cantidad, redondeado.
        ->and((string) $lote->unit_cost)->toBe('3.3333')
        // Y el inventario valorado dice lo que vale lo que queda: 9.9999.
        ->and($informe['totals']['value'])->toBe('9.9999')
        // Y ESO NO ES UN DESFASE: el comando no dice que el estado operativo
        // quedo desfasado.
        ->and($salida)->not->toContain('DESFIASADO');
});

/**
 * EL ARNES: el valor y los ajustes, de punta a punta.
 *
 * Y NO ES UN "SMOKE TEST": es el recorrido del dominio de verdad, con las
 * cifras del contrato.
 */
test('test_el_valor_del_stock_y_los_ajustes_de_punta_a_punta', function () {
    $escena = escena_del_valor_del_stock();
    $tienda = $escena['store_id'];

    // 1. Un STOCK de 10 unidades por 250.0000 y un PROVEEDOR que debe 100.
    $certificacionDelStock = certificacion_del_valor([
        'store_id' => $tienda,
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '250.0000',
    ]);

    $certificacionDelProveedor = certificacion_del_valor([
        'store_id' => $tienda,
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['proveedor_id'],
        'amount' => '100.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $tienda,
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura_del_valor($tienda, $escena['product_id']);
    $informe = inventario_valorado_del_valor($tienda);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES 1: LA APLICACION ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, 'lote: '.($lote->quantity_received ?? 'NO HAY').' unidades a '.($lote->unit_cost ?? '-').' | disponible: '.($lote->available ?? '-').PHP_EOL);
    fwrite(STDOUT, 'inventario valorado: '.($informe['totals']['quantity'] ?? '-').' unidades por '.($informe['totals']['value'] ?? '-').PHP_EOL);
    fwrite(STDOUT, 'saldo del proveedor: '.app(SupplierService::class)->balance($escena['proveedor_id'], $tienda).PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(0)
        ->and((string) $lote->unit_cost)->toBe('25.0000')
        ->and($informe['totals']['value'])->toBe('250.0000')
        ->and(app(SupplierService::class)->balance($escena['proveedor_id'], $tienda))->toBe('100.0000');

    // 2. SE RECERTIFICA: 8 unidades por 200.0000, y el proveedor debe 150.
    corregir_la_carga_del_valor($certificacionDelStock, ['quantity' => '8.0000', 'amount' => '200.0000']);
    corregir_la_carga_del_valor($certificacionDelProveedor, ['amount' => '150.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $tienda,
        '--reason' => 'La direccion financiera corrigio la carga del corte.',
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura_del_valor($tienda, $escena['product_id']);
    $informe = inventario_valorado_del_valor($tienda);
    $movimientos = movimientos_del_proveedor_del_valor($tienda, $escena['proveedor_id']);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES 2: LA CORRECCION ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, 'lote: '.($lote->quantity_received ?? '-').' recibidas | '.($lote->quantity_consumed ?? '-').' consumidas | '.($lote->available ?? '-').' disponibles'.PHP_EOL);
    fwrite(STDOUT, 'inventario valorado: '.($informe['totals']['quantity'] ?? '-').' unidades por '.($informe['totals']['value'] ?? '-').PHP_EOL);
    fwrite(STDOUT, 'libro del proveedor: '.implode(' | ', array_map(
        static fn (object $movimiento): string => (string) $movimiento->type.': '.(string) $movimiento->amount,
        $movimientos,
    )).PHP_EOL);
    fwrite(STDOUT, 'saldo del proveedor: '.app(SupplierService::class)->balance($escena['proveedor_id'], $tienda).PHP_EOL);
    fwrite(STDOUT, 'traza del consumo: '.DB::table('opening_balance_lot_consumptions')
        ->where('store_id', $tienda)
        ->count().' consumo(s)'.PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(0)
        // EL ESTADO OPERATIVO dice lo que dice el acta: 8 y 200.0000.
        ->and($informe['totals']['quantity'])->toBe('8.0000')
        ->and($informe['totals']['value'])->toBe('200.0000')
        // Y EL LIBRO cuadra: el pasivo del proveedor suma la linea neta.
        ->and(neto_de_la_cuenta_en_el_libro($tienda, '2100000'))->toBe('150.0000')
        // Y el proveedor: el delta llego a su libro.
        ->and(app(SupplierService::class)->balance($escena['proveedor_id'], $tienda))->toBe('150.0000');

    // 3. Y SE CORRIGE OTRA VEZ: no se escribe nada nuevo.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $tienda,
        '--reason' => 'La direccion financiera corrigio la carga del corte.',
        '--confirm' => true,
    ]);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES 3: LA IDEMPOTENCIA ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(0)
        ->and(DB::table('opening_balance_lot_consumptions')->where('store_id', $tienda)->count())->toBe(1)
        ->and(DB::table('supplier_ledger_entries')
            ->where('store_id', $tienda)
            ->where('type', 'opening_adjustment')
            ->count())->toBe(1)
        ->and(DB::table('ledger_entries')
            ->where('store_id', $tienda)
            ->where('reference_type', 'ledger_entry')
            ->count())->toBe(2);
});
