<?php

use App\Models\Customer;
use App\Models\CustomerStore;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccountCatalogue;

/**
 * F3-15-T — los saldos CERTIFICADOS LLEGAN al estado operativo.
 *
 * EL DEFECTO QUE ESTA UNIDAD CIERRA: la firma de los saldos de apertura era
 * el ACTA, no la CARGA. Las cifras se quedaban en `opening_balances` y el v2 se
 * derivaba de hechos, asi que el v2 arrancaba con los saldos CERTIFICADOS y
 * con el estado operativo EN CERO: dos verdades. Y dos families no tenian
 * NI SIQUIERA camino:
 *
 *  - el STOCK: el stock del v2 es la suma de los LOTES (`inventory_lots`), y
 *    un lote lo crea una compra o una transferencia. No habia camino que
 *    convirtiese un saldo de apertura en el lote inicial del producto;
 *  - el CREDITO A FAVOR DEL CLIENTE: el mini-libro (`customer_ledger_entries`)
 *    tiene un tipo `adjustment` que SUMA el valor ABSOLUTO, y los otros dos
 *    (`payment`, `return`) significan "cobro" y "devolucion": cosas distintas
 *    de un saldo de partida.
 *
 * Reglas que fija:
 *
 *  - la CIFRA CERTIFICADA DEL STOCK son DOS numeros: la cantidad (que sale del
 *    CONTADOR del legacy) y el VALOR (que NO lo tiene el legacy: lo
 *    certifica la direccion financiera del cliente). El `amount` de las otras
 *    tres familias es dinero, asi que el del stock pasa a ser el VALOR y el
 *    stock gana su propia columna de CANTIDAD;
 *  - el LOTE DE APERTURA nace con su ORIGEN (`opening`), que es un dato
 *    INMUTABLE de nacimiento: un lote sin origen no se puede auditar, y el
 *    origen NO es un `status` mutable (ADR-0004);
 *  - el MOVIMIENTO DE APERTURA del mini-libro lleva el importe CON signo
 *    (positivo = el cliente debe, negativo = la tienda le debe);
 *  - el ASIENTO es el MISMO camino que el saldo de apertura de la caja: un
 *    asiento por tienda y familia, con la linea neta, del tipo
 *    `opening_balance` que ya existe en el catalogo;
 *  - el comando que aplica es IDEMPOTENTE: el dia del corte se puede correr
 *    dos veces, y aplicarlos dos veces seria cargar el stock dos veces.
 */

/**
 * La ESCENA del corte: una tienda con su plan de cuentas, un producto con su
 * ficha y un cliente con la suya.
 *
 * @return array{store_id: int, product_id: int, customer_id: int, user_id: int}
 */
function escena_del_corte(): array
{
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    // Quien FIRMA: la certificacion es un hecho humano, y `certified_by` es
    // una clave foranea a `users`.
    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    $cuentas = [
        'cash' => ['1100000', 'Efectivo y caja', 'asset'],
        'receivable' => ['1200000', 'Cuentas por cobrar', 'asset'],
        'revenue' => ['4010000', 'Ventas', 'income'],
        'tax_payable' => ['2110000', 'Impuesto por pagar', 'liability'],
        'liability' => ['2100000', 'Cuentas por pagar', 'liability'],
        'equity' => ['3100000', 'Capital social', 'equity'],
        'inventory' => ['1300000', 'Inventario de mercaderia', 'asset'],
    ];

    foreach ($cuentas as $rol => [$codigo, $nombre, $tipo]) {
        // La CUENTA es del catalogo (y su codigo es su clave natural): si
        // otra prueba ya la dejo sembrada, se REUTILIZA. Lo que es de esta
        // escena es su PLAN, el vinculo con la tienda.
        $accountId = AccountCatalogue::ensure($codigo, $nombre, $tipo);

        DB::table('store_accounts')->insert([
            'account_id' => $accountId,
            'store_id' => $tienda->id,
            'role' => $rol,
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    $cliente = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-001']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    return [
        'store_id' => (int) $tienda->id,
        'product_id' => (int) $producto->id,
        'customer_id' => (int) $cliente->id,
        'user_id' => (int) $firma->id,
    ];
}

/**
 * Un SALDO DE APERTURA CERTIFICADO.
 *
 * @param  array<string, mixed>  $atributos
 */
function saldo_certificado(array $atributos): OpeningBalance
{
    $firma = (int) (User::query()->value('id') ?? 0);

    return OpeningBalance::create(array_merge([
        'store_id' => null,
        'kind' => 'stock',
        'amount' => '0.0000',
        'as_of' => '2026-12-01',
        'certified_at' => '2026-12-01 06:17:00',
        'certified_by' => $firma,
    ], $atributos));
}

/**
 * El ASIENTO de apertura de una familia de una tienda.
 */
function asiento_de_apertura(int $storeId, string $referenceType): ?object
{
    return DB::table('ledger_entries')
        ->where('store_id', $storeId)
        ->where('reference_type', $referenceType)
        ->orderBy('id')
        ->first();
}

/**
 * El LOTE de apertura de un producto en una tienda.
 */
function lote_de_apertura(int $storeId, int $productId): ?object
{
    return DB::table('inventory_lots')
        ->where('store_id', $storeId)
        ->where('product_id', $productId)
        ->where('origin', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * EL LOTE DE APERTURA: el stock certificado llega a los lotes, con su
 * cantidad, su valor y su ORIGEN.
 */
test('test_el_lote_de_apertura_nace_con_el_origen_y_la_cantidad_y_el_valor_certificados', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $lote = lote_de_apertura($escena['store_id'], $escena['product_id']);

    expect($lote)->not->toBeNull('El saldo certificado de stock no llego a ningun lote.')
        // El ORIGEN: un lote sin origen no se puede auditar.
        ->and((string) $lote->origin)->toBe('opening')
        // La CANTIDAD certificada es la que entra.
        ->and((string) $lote->quantity_received)->toBe('12.0000')
        // Y el COSTE UNITARIO sale del VALOR certificado dividido entre la
        // cantidad (30 / 12 = 2.5).
        ->and((string) $lote->unit_cost)->toBe('2.5000')
        // Y la FECHA del lote es la de la cifra certificada.
        ->and(substr((string) $lote->received_at, 0, 10))->toBe('2026-12-01')
        // El lote de apertura NO viene de una compra: no tiene linea de compra.
        ->and($lote->purchase_item_id)->toBeNull();
});

/**
 * EL MOVIMIENTO DE APERTURA: el saldo con signo del cliente entra en el
 * mini-libro, con el signo que lo define.
 */
test('test_el_movimiento_de_apertura_del_cliente_lleva_el_importe_con_signo', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '-150.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $movimiento = DB::table('customer_ledger_entries')
        ->where('store_id', $escena['store_id'])
        ->where('customer_id', $escena['customer_id'])
        ->where('type', 'opening')
        ->first();

    expect($movimiento)->not->toBeNull('El saldo certificado del cliente no llego al mini-libro.')
        // El signo va en el importe: NEGATIVO es credito A FAVOR del cliente.
        ->and((string) $movimiento->amount)->toBe('-150.0000')
        // Y el cache del cliente se refresca desde el saldo derivado.
        ->and((string) DB::table('customer_stores')
            ->where('customer_id', $escena['customer_id'])
            ->where('store_id', $escena['store_id'])
            ->value('balance'))->toBe('-150.0000')
        ->and((string) DB::table('customer_stores')
            ->where('customer_id', $escena['customer_id'])
            ->where('store_id', $escena['store_id'])
            ->value('due'))->toBe('0.0000');
});

/**
 * EL ASIENTO DEL STOCK: el mismo camino que el saldo de apertura de la caja,
 * con la linea NETA de la familia.
 */
test('test_el_asiento_de_apertura_de_el_stock_debe_el_inventario_y_abona_el_capital', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $asiento = asiento_de_apertura($escena['store_id'], 'opening_stock');

    expect($asiento)->not->toBeNull('El stock certificado no dejo asiento.')
        // El TIPO es el del catalogo que ya existe.
        ->and((int) $asiento->entry_type_id)->toBe((int) DB::table('ledger_entry_types')
        ->where('code', 'opening_balance')
        ->value('id'))
        // Y el IMPORTE es el valor certificado.
        ->and((string) $asiento->amount)->toBe('30.0000');

    $lineas = DB::table('ledger_lines')
        ->where('ledger_entry_id', $asiento->id)
        ->orderBy('id')
        ->get();

    expect($lineas)->toHaveCount(2);

    $inventario = $lineas->firstWhere('account_code', '1300000');
    $capital = $lineas->firstWhere('account_code', '3100000');

    expect($inventario)->not->toBeNull()
        ->and((string) $inventario->debit)->toBe('30.0000')
        ->and((string) $inventario->credit)->toBe('0.0000')
        ->and($capital)->not->toBeNull()
        ->and((string) $capital->credit)->toBe('30.0000')
        ->and((string) $capital->debit)->toBe('0.0000');
});

/**
 * EL ASIENTO DE LOS CLIENTES: la linea neta de la familia, con el `receivable`
 * segun el SIGNO. Un saldo neto NEGATIVO (credito a favor) es un HABER de la
 * cartera, no un DEBE.
 */
test('test_el_asiento_de_apertura_de_los_clientes_va_al_receivable_segun_el_signo', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '-150.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $asiento = asiento_de_apertura($escena['store_id'], 'opening_customer_balance');

    expect($asiento)->not->toBeNull('El saldo certificado de cliente no dejo asiento.')
        ->and((string) $asiento->amount)->toBe('150.0000');

    $lineas = DB::table('ledger_lines')
        ->where('ledger_entry_id', $asiento->id)
        ->orderBy('id')
        ->get();

    $cartera = $lineas->firstWhere('account_code', '1200000');
    $capital = $lineas->firstWhere('account_code', '3100000');

    // El credito A FAVOR del cliente es un HABER de la cartera: lo que la
    // tienda le debe.
    expect($cartera)->not->toBeNull()
        ->and((string) $cartera->credit)->toBe('150.0000')
        ->and((string) $cartera->debit)->toBe('0.0000')
        ->and($capital)->not->toBeNull()
        ->and((string) $capital->debit)->toBe('150.0000')
        ->and((string) $capital->credit)->toBe('0.0000');
});

/**
 * IDEMPOTENTE: el dia del corte se puede correr dos veces, y aplicarlos dos
 * veces seria cargar el stock dos veces.
 */
test('test_aplicar_dos_veces_no_carga_el_stock_dos_veces', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '150.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect(DB::table('inventory_lots')
        ->where('store_id', $escena['store_id'])
        ->where('origin', 'opening')
        ->count())->toBe(1)
        ->and(DB::table('customer_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening')
            ->count())->toBe(1)
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_stock')
            ->count())->toBe(1)
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_customer_balance')
            ->count())->toBe(1);
});

/**
 * EL SEGUNDO PASO DICE QUE YA ESTA APLICADA: el comando lo dice, y no
 * duplica nada.
 */
test('test_el_comando_dice_que_la_tienda_ya_esta_aplicada', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $salida = Artisan::output();

    expect($salida)->toContain('ya esta aplicada');
});

/**
 * SOLO SE APLICAN LOS SALDOS CERTIFICADOS: un saldo sin firma es un saldo que
 * la direccion financiera todavia no ha firmado, y no se aplica.
 */
test('test_solo_se_aplican_los_saldos_certificados', function () {
    $escena = escena_del_corte();

    OpeningBalance::create([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
        'as_of' => '2026-12-01',
        // SIN FIRMA: la firma es de una persona.
        'certified_at' => null,
        'certified_by' => null,
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect(lote_de_apertura($escena['store_id'], $escena['product_id']))->toBeNull();
});

/**
 * EL LOTE DE APERTURA ES EL MAS ANTIGUO: el FIFO lo gasta primero, porque es
 * el mas viejo de la tienda.
 */
test('test_el_lote_de_apertura_es_el_mas_antiguo_del_fifo', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $lote = lote_de_apertura($escena['store_id'], $escena['product_id']);

    expect($lote)->not->toBeNull()
        ->and(substr((string) $lote->received_at, 0, 10))->toBe('2026-12-01')
        // Y el cache del stock coincide con la suma de los lotes.
        ->and((string) DB::table('product_stores')
            ->where('product_id', $escena['product_id'])
            ->where('store_id', $escena['store_id'])
            ->value('quantity_in_stock'))->toBe('12.0000');
});

/**
 * UN SALDO DE STOCK SIN UNIDADES no tiene lote: el estado operativo ya es el
 * certificado (cero unidades), y el valor del inventario se reparte entre las
 * unidades.
 */
test('test_un_saldo_de_stock_sin_unidades_no_llega_a_ser_un_lote', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '0.0000',
        'amount' => '0.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0)
        ->and(lote_de_apertura($escena['store_id'], $escena['product_id']))->toBeNull()
        // Y el stock en cache sigue en cero: cero unidades certificadas.
        ->and((string) DB::table('product_stores')
            ->where('product_id', $escena['product_id'])
            ->where('store_id', $escena['store_id'])
            ->value('quantity_in_stock'))->toBe('0.0000');
});

/**
 * Y UN VALOR SIN UNIDADES NO ES UNA CIFRA: el valor del inventario se reparte
 * entre las unidades, y no hay unidades. La cifra se rechaza entera.
 */
test('test_un_saldo_de_stock_sin_unidades_y_con_valor_se_rechaza', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '0.0000',
        'amount' => '30.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('CERO unidades')
        // Y NADA se aplica: la cifra se rechaza entera.
        ->and(lote_de_apertura($escena['store_id'], $escena['product_id']))->toBeNull();
});

/**
 * EL ASIENTO DE APERTURA NO SE REESCRIBE, PERO SU DESFASE SE DICE: un asiento
 * ya escrito es un HECHO, y un hecho no se reescribe. Pero si DESPUES se
 * certifica un saldo mas, la linea neta de la familia ya no cuadra con el
 * asiento, mientras que el estado operativo (los lotes y el mini-libro) ya
 * tiene la cifra nueva: eso son DOS VERDADES, y el comando las DICE en vez de
 * callarlas.
 */
test('test_el_asiento_de_apertura_desfasado_se_dice_y_no_se_reescribe', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Y AHORA se certifica un SEGUNDO saldo de stock: la linea neta de la
    // familia pasa de 30 a 37.
    $segundo = Product::create(['code' => 'CAFE-002', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('DESFIASADO')
        // Y dice las DOS cifras: la del asiento y la linea neta de ahora.
        ->and($salida)->toContain('30.0000')
        ->and($salida)->toContain('37.0000')
        // Y el asiento NO se reescribe: un hecho no se reescribe.
        ->and((string) asiento_de_apertura($escena['store_id'], 'opening_stock')->amount)->toBe('30.0000')
        // Y SIGUE HABIENDO UN SOLO asiento de la familia: la idempotencia no
        // se pierde por avisar del desfase.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_stock')
            ->count())->toBe(1)
        // Y el estado operativo SI tiene la cifra nueva: el lote del segundo
        // producto existe.
        ->and(lote_de_apertura($escena['store_id'], $segundo->id))->not->toBeNull();
});

/**
 * SIN `--confirm` NO SE ESCRIBE NADA: el comando dice QUE va a aplicar.
 */
test('test_el_comando_no_escribe_nada_sin_confirm', function () {
    $escena = escena_del_corte();

    saldo_certificado([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('SIN --confirm')
        ->and(lote_de_apertura($escena['store_id'], $escena['product_id']))->toBeNull();
});
