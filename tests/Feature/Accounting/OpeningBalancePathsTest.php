<?php

use App\Domain\Inventory\StockInvariant;
use App\Domain\Purchasing\PurchaseService;
use App\Domain\Purchasing\SupplierService;
use App\Models\BankAccount;
use App\Models\BankAccountStore;
use App\Models\Customer;
use App\Models\CustomerStore;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierStore;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccountCatalogue;

/**
 * F3-17-T — las CUATRO familias de saldos certificados llegan al estado
 * operativo.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: de las cuatro familias certificadas, dos
 * llegaban al estado operativo (el STOCK, con su lote, y los CLIENTES, con su
 * movimiento en el mini-libro) y dos NO: el PROVEEDOR y la CUENTA BANCARIA.
 * El comando lo decia en el acta, y un saldo que se queda en el acta es un
 * saldo que el v2 no tiene.
 *
 *  - el PROVEEDOR: su saldo era DERIVADO (las compras, menos las devoluciones,
 *    menos los pagos) y no habia libro de proveedores, asi que un saldo
 *    certificado se perdia en la siguiente compra. Ahora tiene LIBRO
 *    (`supplier_ledger_entries`), con el movimiento de apertura CON SU SIGNO,
 *    y la derivacion lo SUMA: la cifra certificada sobrevive;
 *  - la CUENTA BANCARIA: el v2 le da a cada cuenta de efectivo su propia
 *    cuenta contable (`bank_account_stores.account_code`), y el dinero se
 *    mueve por ahi. El saldo certificado tiene que llegar a ESA cuenta, que es
 *    donde vive ese dinero;
 *  - y el `max(0, ...)` del proveedor SIGUE SIENDO la regla del negocio: un
 *    saldo a favor del proveedor es un ANTICIPO, no una deuda. El anticipo se
 *    REGISTRA en el libro (con su signo) y la deuda es cero.
 *
 * Reglas que fija:
 *
 *  - el movimiento de apertura del PROVEEDOR lleva el importe CON SU SIGNO
 *    (positivo = la tienda le debe; negativo = el anticipo);
 *  - la derivacion del proveedor SUMA los movimientos del libro: la cifra
 *    certificada sobrevive a la compra siguiente;
 *  - el ASIENTO de la familia de los proveedores va al PASIVO del plan
 *    (DEBE pasivo / HABER capital, y al reves con el saldo negativo), con el
 *    mismo reparto que los clientes: la cuenta lleva el total y el libro
 *    lleva el detalle;
 *  - el ASIENTO de la familia de la caja va a la cuenta donde vive ese
 *    dinero: la de la cuenta bancaria si la declara, y la de la caja del plan
 *    si no la declara;
 *  - y la APLICACION es IDEMPOTENTE en las cuatro familias: aplicarla dos
 *    veces no duplica ni un lote, ni un movimiento de libro, ni un asiento.
 */

/**
 * La ESCENA del corte: una tienda con su plan de cuentas, un producto, un
 * cliente, un proveedor y dos cuentas de efectivo (la caja, que no declara
 * cuenta contable propia, y el banco, que si la declara).
 *
 * @return array{store_id: int, product_id: int, customer_id: int, supplier_id: int, user_id: int, caja_id: int, banco_id: int}
 */
function escena_de_los_caminos(): array
{
    $tienda = Store::create(['name' => 'Sucursal del corte']);

    // Quien FIRMA: la certificacion es un hecho humano.
    $firma = User::create([
        'name' => 'Raul Acosta',
        'email' => 'raul.acosta@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    $cuentas = [
        '1100000' => ['Efectivo y caja', 'asset'],
        '1110000' => ['Banco principal', 'asset'],
        '1200000' => ['Cuentas por cobrar', 'asset'],
        '1300000' => ['Inventario de mercaderia', 'asset'],
        '2100000' => ['Cuentas por pagar', 'liability'],
        '2110000' => ['Impuesto por pagar', 'liability'],
        '3100000' => ['Capital social', 'equity'],
        '4010000' => ['Ventas', 'income'],
    ];

    foreach ($cuentas as $codigo => [$nombre, $tipo]) {
        // La CUENTA es del catalogo (y su codigo es su clave natural): si
        // otra prueba ya la dejo sembrada, se REUTILIZA. Lo que es de esta
        // escena es su PLAN, el vinculo con la tienda.
        $accountId = AccountCatalogue::ensure($codigo, $nombre, $tipo);

        // El BANCO tiene su cuenta contable propia, pero NO es un rol del
        // plan: la cuenta de una cuenta bancaria la declara su vinculo con la
        // tienda.
        if ((int) $codigo === 1110000) {
            continue;
        }

        DB::table('store_accounts')->insert([
            'account_id' => $accountId,
            'store_id' => $tienda->id,
            'role' => [
                '1100000' => 'cash',
                '1200000' => 'receivable',
                '1300000' => 'inventory',
                '2100000' => 'liability',
                '2110000' => 'tax_payable',
                '3100000' => 'equity',
                '4010000' => 'revenue',
            ][$codigo],
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $producto = Product::create(['code' => 'CAFE-017', 'name' => 'Cafe molido 500 g']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    $cliente = Customer::create(['name' => 'Luisa Marin', 'tax_id' => 'VEN-017']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    $proveedor = Supplier::create(['name' => 'Molinos del Sur', 'tax_id' => 'VEN-017-P']);
    SupplierStore::create([
        'supplier_id' => $proveedor->id,
        'store_id' => $tienda->id,
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    // La CAJA: una cuenta de efectivo que NO declara cuenta contable propia.
    // Su dinero es el de la caja del plan.
    $caja = BankAccount::create(['name' => 'Caja de la sucursal']);
    BankAccountStore::create([
        'bank_account_id' => $caja->id,
        'store_id' => $tienda->id,
        'status' => 'active',
        'sort_order' => 0,
        'opening_balance' => '0.0000',
    ]);

    // El BANCO: una cuenta de efectivo que SI declara su cuenta contable.
    $banco = BankAccount::create(['name' => 'Banco del corte']);
    BankAccountStore::create([
        'bank_account_id' => $banco->id,
        'store_id' => $tienda->id,
        'status' => 'active',
        'sort_order' => 1,
        'opening_balance' => '0.0000',
        'account_code' => '1110000',
    ]);

    return [
        'store_id' => (int) $tienda->id,
        'product_id' => (int) $producto->id,
        'customer_id' => (int) $cliente->id,
        'supplier_id' => (int) $proveedor->id,
        'user_id' => (int) $firma->id,
        'caja_id' => (int) $caja->id,
        'banco_id' => (int) $banco->id,
    ];
}

/**
 * Un SALDO DE APERTURA CERTIFICADO de la familia que se le pida.
 *
 * @param  array<string, mixed>  $atributos
 */
function saldo_certificado_de_camino(array $atributos): OpeningBalance
{
    $firma = (int) (User::query()->value('id') ?? 0);

    return OpeningBalance::create(array_merge([
        'store_id' => null,
        'kind' => 'stock',
        'amount' => '0.0000',
        'as_of' => '2026-12-02',
        'certified_at' => '2026-12-02 06:17:00',
        'certified_by' => $firma,
    ], $atributos));
}

/**
 * El MOVIMIENTO de apertura del LIBRO DEL PROVEEDOR.
 */
function movimiento_de_apertura_del_proveedor(int $storeId, int $supplierId): ?object
{
    return DB::table('supplier_ledger_entries')
        ->where('store_id', $storeId)
        ->where('supplier_id', $supplierId)
        ->where('type', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * El ASIENTO de apertura de una familia de una tienda.
 */
function asiento_de_apertura_de_camino(int $storeId, string $referenceType): ?object
{
    return DB::table('ledger_entries')
        ->where('store_id', $storeId)
        ->where('reference_type', $referenceType)
        ->orderBy('id')
        ->first();
}

/**
 * Las LINEAS de un asiento, por codigo de cuenta.
 *
 * @return array<string, object>
 */
function lineas_de_apertura(int $entryId): array
{
    $lineas = [];

    foreach (DB::table('ledger_lines')->where('ledger_entry_id', $entryId)->orderBy('id')->get() as $linea) {
        $lineas[(string) $linea->account_code] = $linea;
    }

    return $lineas;
}

/**
 * EL MOVIMIENTO DE APERTURA DEL PROVEEDOR: el saldo certificado llega al
 * libro, CON SU SIGNO.
 *
 * REGLA que fija este test: *un saldo certificado del proveedor es un HECHO del
 * libro, con su signo*. Positivo es lo que la tienda le debe; negativo es el
 * anticipo (lo que el proveedor le debe a la tienda), y un anticipo no es un
 * error: es un saldo a favor.
 */
test('test_el_saldo_certificado_del_proveedor_llega_al_libro_con_su_signo', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $movimiento = movimiento_de_apertura_del_proveedor($escena['store_id'], $escena['supplier_id']);

    expect($movimiento)->not->toBeNull('El saldo certificado del proveedor no llego al libro.')
        // El importe CON SU SIGNO.
        ->and((string) $movimiento->amount)->toBe('120.0000')
        // Y el saldo DESPUES del movimiento.
        ->and((string) $movimiento->balance_after)->toBe('120.0000')
        // Y la traza del movimiento.
        ->and((string) $movimiento->reference_no)->toContain('APERTURA');

    // Y el CACHE del bridge se refresca DESDE LA VERDAD: el saldo con su
    // signo y la deuda (el max(0, ...)).
    expect((string) DB::table('supplier_stores')
        ->where('supplier_id', $escena['supplier_id'])
        ->where('store_id', $escena['store_id'])
        ->value('balance'))->toBe('120.0000')
        ->and((string) DB::table('supplier_stores')
            ->where('supplier_id', $escena['supplier_id'])
            ->where('store_id', $escena['store_id'])
            ->value('due'))->toBe('120.0000');
});

/**
 * LA CIFRA CERTIFICADA SOBREVIVE A LA COMPRA SIGUIENTE.
 *
 * REGLA que fija este test: *un saldo certificado que no esta en el libro se
 * pierde en la siguiente compra*. El saldo del proveedor es DERIVADO, asi que
 * la compra lo sumaba a una derivacion que no sabia nada del saldo
 * certificado. Con el movimiento en el libro, la derivacion lo mira y la cifra
 * sigue viva.
 */
test('test_el_saldo_certificado_del_proveedor_sobrevive_a_la_compra_siguiente', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Y AHORA la compra siguiente: 50.
    (new PurchaseService(DB::connection(), new SupplierService(DB::connection()), new StockInvariant(DB::connection())))
        ->register(
            storeId: $escena['store_id'],
            supplierId: $escena['supplier_id'],
            invoiceNo: 'FAC-017',
            referenceNo: null,
            businessDate: new DateTimeImmutable('2026-12-02'),
            occurredAt: new DateTimeImmutable('2026-12-02'),
            lineas: [
                ['product_id' => $escena['product_id'], 'quantity' => '5', 'unit_price' => '10'],
            ],
        );

    // La deuda es la CERTIFICADA mas la compra: 120 + 50 = 170.
    expect((new SupplierService(DB::connection()))->balance($escena['supplier_id'], $escena['store_id']))
        ->toBe('170.0000')
        ->and((string) DB::table('supplier_stores')
            ->where('supplier_id', $escena['supplier_id'])
            ->where('store_id', $escena['store_id'])
            ->value('balance'))->toBe('170.0000');
});

/**
 * EL ANTICIPO CERTIFICADO QUEDA REGISTRADO, Y LA DEUDA SIGUE SIENDO CERO.
 *
 * REGLA que fija este test: *el `max(0, ...)` del proveedor es la regla del
 * negocio y no un error del dato*. Un saldo a favor del proveedor (lo que la
 * tienda le pago de mas) es un ANTICIPO: se REGISTRA en el libro con su
 * signo, y la deuda es cero.
 */
test('test_el_anticipo_certificado_queda_registrado_en_el_libro_y_la_deuda_sigue_siendo_cero', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '-80.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    // El ANTICIPO esta en el libro, con su signo.
    $movimiento = movimiento_de_apertura_del_proveedor($escena['store_id'], $escena['supplier_id']);

    expect($movimiento)->not->toBeNull('El anticipo certificado no llego al libro.')
        ->and((string) $movimiento->amount)->toBe('-80.0000');

    $proveedores = new SupplierService(DB::connection());

    // El SALDO es el anticipo (con su signo) y la DEUDA es cero: un saldo a
    // favor no es una deuda.
    expect($proveedores->balance($escena['supplier_id'], $escena['store_id']))->toBe('-80.0000')
        ->and($proveedores->due($escena['supplier_id'], $escena['store_id']))->toBe('0.0000')
        ->and((string) DB::table('supplier_stores')
            ->where('supplier_id', $escena['supplier_id'])
            ->where('store_id', $escena['store_id'])
            ->value('balance'))->toBe('-80.0000')
        ->and((string) DB::table('supplier_stores')
            ->where('supplier_id', $escena['supplier_id'])
            ->where('store_id', $escena['store_id'])
            ->value('due'))->toBe('0.0000');
});

/**
 * EL ASIENTO DE LOS PROVEEDORES: el PASIVO del plan recibe el agregado de las
 * deudas certificadas (DEBE pasivo / HABER capital).
 *
 * REGLA que fija este test: *la cuenta lleva el total y el libro lleva el
 * detalle*, el MISMO reparto que los clientes. El saldo del proveedor es un
 * pasivo: lo que la tienda DEBE es una deuda, y una deuda se carga al pasivo.
 */
test('test_el_asiento_de_apertura_de_los_proveedores_debe_el_pasivo_y_abona_el_capital', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $asiento = asiento_de_apertura_de_camino($escena['store_id'], 'opening_supplier_balance');

    expect($asiento)->not->toBeNull('El saldo certificado del proveedor no dejo asiento.')
        ->and((string) $asiento->amount)->toBe('120.0000');

    $lineas = lineas_de_apertura((int) $asiento->id);

    expect($lineas)->toHaveKey('2100000')
        ->and((string) $lineas['2100000']->debit)->toBe('120.0000')
        ->and((string) $lineas['2100000']->credit)->toBe('0.0000')
        ->and($lineas)->toHaveKey('3100000')
        ->and((string) $lineas['3100000']->credit)->toBe('120.0000')
        ->and((string) $lineas['3100000']->debit)->toBe('0.0000');
});

/**
 * EL ASIENTO DE LOS PROVEEDORES CON SALDO NEGATIVO: un ANTICIPO es un HABER
 * del pasivo (lo que la tienda ha pagado de mas), y no un DEBE.
 */
test('test_el_asiento_de_apertura_de_los_proveedores_con_anticipo_abona_el_pasivo', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '-80.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $asiento = asiento_de_apertura_de_camino($escena['store_id'], 'opening_supplier_balance');

    expect($asiento)->not->toBeNull('El anticipo certificado no dejo asiento.')
        ->and((string) $asiento->amount)->toBe('80.0000');

    $lineas = lineas_de_apertura((int) $asiento->id);

    expect((string) $lineas['2100000']->credit)->toBe('80.0000')
        ->and((string) $lineas['2100000']->debit)->toBe('0.0000')
        ->and((string) $lineas['3100000']->debit)->toBe('80.0000')
        ->and((string) $lineas['3100000']->credit)->toBe('0.0000');
});

/**
 * EL SALDO CERTIFICADO DE LA CUENTA BANCARIA llega a SU CUENTA CONTABLE.
 *
 * REGLA que fija este test: *el saldo certificado de una cuenta de efectivo
 * llega a la cuenta donde vive ese dinero*. El v2 le da a cada cuenta de
 * efectivo su propia cuenta contable (`bank_account_stores.account_code`), y
 * el dinero se mueve por ahi: si el saldo certificado se asientara en otra
 * cuenta, el libro contable y el saldo certificado serian DOS VERDADES.
 */
test('test_el_saldo_certificado_de_la_cuenta_bancaria_llega_a_su_cuenta_contable', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'cash',
        'bank_account_id' => $escena['banco_id'],
        'amount' => '500.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $asiento = asiento_de_apertura_de_camino($escena['store_id'], 'opening_cash');

    expect($asiento)->not->toBeNull('El saldo certificado de la cuenta bancaria no dejo asiento.')
        ->and((string) $asiento->amount)->toBe('500.0000');

    $lineas = lineas_de_apertura((int) $asiento->id);

    // La cuenta DEL BANCO (no la de la caja del plan).
    expect($lineas)->toHaveKey('1110000')
        ->and((string) $lineas['1110000']->debit)->toBe('500.0000')
        ->and((string) $lineas['1110000']->credit)->toBe('0.0000')
        ->and($lineas)->toHaveKey('3100000')
        ->and((string) $lineas['3100000']->credit)->toBe('500.0000');
});

/**
 * LA CUENTA DE EFECTIVO QUE NO DECLARA CUENTA CONTABLE PROPIA: su dinero es el
 * de la caja del plan.
 *
 * REGLA que fija este test: *una cuenta de efectivo sin cuenta contable propia
 * tiene su dinero en la caja del plan*. Y la caja del plan es la misma donde
 * se asienta la partida del cajon: un solo sitio para el efectivo.
 */
test('test_el_saldo_certificado_de_la_cuenta_de_efectivo_sin_cuenta_propia_llega_a_la_caja_del_plan', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'cash',
        'bank_account_id' => $escena['caja_id'],
        'amount' => '75.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $asiento = asiento_de_apertura_de_camino($escena['store_id'], 'opening_cash');

    expect($asiento)->not->toBeNull('El saldo certificado de la caja no dejo asiento.')
        ->and((string) $asiento->amount)->toBe('75.0000');

    $lineas = lineas_de_apertura((int) $asiento->id);

    expect($lineas)->toHaveKey('1100000')
        ->and((string) $lineas['1100000']->debit)->toBe('75.0000')
        ->and($lineas)->toHaveKey('3100000')
        ->and((string) $lineas['3100000']->credit)->toBe('75.0000');
});

/**
 * IDEMPOTENTE: aplicar dos veces no duplica ni un movimiento de libro, ni un
 * asiento.
 *
 * REGLA que fija este test: *el dia del corte se puede correr dos veces*. Un
 * lote, un movimiento de libro y un asiento duplicados son tres cifras
 * contadas dos veces.
 */
test('test_aplicar_dos_veces_no_duplica_el_movimiento_del_proveedor_ni_el_asiento', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
    ]);

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'cash',
        'bank_account_id' => $escena['banco_id'],
        'amount' => '500.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect(DB::table('supplier_ledger_entries')
        ->where('store_id', $escena['store_id'])
        ->where('type', 'opening')
        ->count())->toBe(1)
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_supplier_balance')
            ->count())->toBe(1)
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_cash')
            ->count())->toBe(1);
});

/**
 * EL ASIENTO DE APERTURA DESFIASADO SE DICE, Y NO SE REESCRIBE.
 *
 * REGLA que fija este test: *un asiento es un HECHO y no se reescribe*. Pero si
 * DESPUES se certifica otro saldo, la linea neta de la familia deja de
 * cuadrar con el asiento, y eso son DOS VERDADES: el comando las dice y sale
 * con codigo 1.
 */
test('test_el_asiento_de_apertura_desfasado_del_proveedor_se_dice_y_no_se_reescribe', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Y AHORA se certifica un SEGUNDO proveedor: la linea neta pasa de 120 a
    // 170.
    $otro = Supplier::create(['name' => 'Distribuidora del Norte', 'tax_id' => 'VEN-017-N']);
    SupplierStore::create([
        'supplier_id' => $otro->id,
        'store_id' => $escena['store_id'],
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $otro->id,
        'amount' => '50.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('DESFIASADO')
        // Y dice las DOS cifras: la del asiento y la linea neta de ahora.
        ->and($salida)->toContain('120.0000')
        ->and($salida)->toContain('170.0000')
        // Y el asiento NO se reescribe.
        ->and((string) asiento_de_apertura_de_camino($escena['store_id'], 'opening_supplier_balance')->amount)
        ->toBe('120.0000')
        // Y SIGUE HABIENDO UN SOLO asiento de la familia.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_supplier_balance')
            ->count())->toBe(1)
        // Y el estado operativo SI tiene la cifra nueva: el movimiento del
        // segundo proveedor existe.
        ->and(movimiento_de_apertura_del_proveedor($escena['store_id'], (int) $otro->id))->not->toBeNull();
});

/**
 * LAS CUATRO FAMILIAS LLEGAN, Y NO QUEDA NINGUNA SIN CAMINO.
 *
 * REGLA que fija este test: *las cuatro familias de saldos certificados tienen
 * camino al estado operativo*. El comando lo dice una vez y una sola, y no
 * existe el hueco de las familias "sin camino".
 */
test('test_el_comando_dice_las_cuatro_familias_y_ninguna_queda_sin_camino', function () {
    $escena = escena_de_los_caminos();

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '150.0000',
    ]);

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
    ]);

    saldo_certificado_de_camino([
        'store_id' => $escena['store_id'],
        'kind' => 'cash',
        'bank_account_id' => $escena['banco_id'],
        'amount' => '500.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        // El comando NOMBRA las cuatro familias.
        ->and($salida)->toContain('stock')
        ->and($salida)->toContain('customer_balance')
        ->and($salida)->toContain('supplier_balance')
        ->and($salida)->toContain('cash')
        // Y NO hay ninguna familia sin camino.
        ->and($salida)->not->toContain('SIN CAMINO');

    // Y las cuatro familias llegaron al estado operativo: un lote, un
    // movimiento del mini-libro del cliente, un movimiento del libro del
    // proveedor y dos asientos de familia.
    expect(DB::table('inventory_lots')
        ->where('store_id', $escena['store_id'])
        ->where('origin', 'opening')
        ->count())->toBe(1)
        ->and(DB::table('customer_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening')
            ->count())->toBe(1)
        ->and(DB::table('supplier_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening')
            ->count())->toBe(1)
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->whereIn('reference_type', ['opening_stock', 'opening_customer_balance', 'opening_supplier_balance', 'opening_cash'])
            ->count())->toBe(4);
});
