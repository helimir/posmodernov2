<?php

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
 * F3-22-T — el SALDO TARDIO tambien llega al ESTADO OPERATIVO.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: hay DOS desplazamientos distintos y solo se
 * cerraba uno. La F3-20 arreglo el del LIBRO CONTABLE (un asiento de correccion
 * con el delta); este cierra el del ESTADO OPERATIVO (el lote de apertura y el
 * movimiento del mini-libro).
 *
 * Y EL HECHO ES UN HECHO: un lote es lo que el FIFO consume, y el valor de un
 * lote ya consumido no se toca. Asi que un saldo certificado TARDE no modifica
 * el lote que ya existe: produce SU propio hecho, con su propia cantidad y su
 * propio valor.
 *
 * Reglas que fija:
 *
 *  - CADA HECHO DICE DE QUE CERTIFICACION VIENE: el lote y los movimientos
 *    llevan la referencia a la fila de `opening_balances` que los origina. Sin
 *    eso el aplicador no sabe QUE ha aplicado, y la idempotencia se cae.
 *  - LA IDEMPOTENCIA ES POR (TIENDA, ENTIDAD, CERTIFICACION): aplicar dos
 *    veces no duplica ni un lote, ni un movimiento, ni un asiento.
 *  - LA CORRECCION ES ATOMICA ENTRE EL ESTADO OPERATIVO Y EL LIBRO: el lote o
 *    el movimiento Y el asiento de correccion entran en la MISMA transaccion, o
 *    no entra ninguno. Un estado operativo corregido con un libro sin corregir
 *    es LA MITAD DE LA VERDAD.
 *  - EL AVISO DISTINGUE LOS DOS DESPLAZAMIENTOS: el del libro, el del estado
 *    operativo, o los dos, y dice como se corrige cada uno.
 *  - Y LO QUE NO SE TOCA: el comprobante fiscal, el agente LAN, y el hecho de
 *    que una CERTIFICACION sea un ACTO humano (el codigo no certifica nada).
 */

/**
 * La ESCENA del saldo tardio: una tienda con su plan de cuentas, un producto,
 * un cliente y un proveedor, y la persona que firma.
 *
 * @return array{store_id: int, product_id: int, customer_id: int, supplier_id: int, user_id: int}
 */
function escena_del_saldo_tardio(): array
{
    $tienda = Store::create(['name' => 'Sucursal del saldo tardio']);

    // Quien FIRMA: la certificacion es un hecho humano, y `certified_by` es
    // una clave foranea a `users`.
    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina.tardio@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    $cuentas = [
        'cash' => ['1100000', 'Efectivo y caja', 'asset'],
        'receivable' => ['1200000', 'Cuentas por cobrar', 'asset'],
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

    $producto = Product::create(['code' => 'CAFE-T01', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    $cliente = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-T01']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    $proveedor = Supplier::create(['name' => 'Molinos del Sur', 'tax_id' => 'VEN-T02']);
    SupplierStore::create([
        'supplier_id' => $proveedor->id,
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
        'supplier_id' => (int) $proveedor->id,
        'user_id' => (int) $firma->id,
    ];
}

/**
 * Un SALDO DE APERTURA CERTIFICADO (o sin firma, si se le pide).
 *
 * @param  array<string, mixed>  $atributos
 */
function saldo_del_saldo_tardio(array $atributos): OpeningBalance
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
 * El LOTE DE APERTURA de un producto en una tienda.
 */
function lote_del_saldo_tardio(int $storeId, int $productId): ?object
{
    return DB::table('inventory_lots')
        ->where('store_id', $storeId)
        ->where('product_id', $productId)
        ->where('origin', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * El MOVIMIENTO DE APERTURA de un cliente en una tienda.
 */
function movimiento_del_cliente_del_saldo_tardio(int $storeId, int $customerId): ?object
{
    return DB::table('customer_ledger_entries')
        ->where('store_id', $storeId)
        ->where('customer_id', $customerId)
        ->where('type', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * El MOVIMIENTO DE APERTURA de un proveedor en una tienda.
 */
function movimiento_del_proveedor_del_saldo_tardio(int $storeId, int $supplierId): ?object
{
    return DB::table('supplier_ledger_entries')
        ->where('store_id', $storeId)
        ->where('supplier_id', $supplierId)
        ->where('type', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * EL LOTE DE APERTURA LLEVA LA CERTIFICACION QUE LO CREO.
 *
 * REGLA que fija este test: *cada hecho dice de que certificacion viene*. Sin
 * la referencia, el aplicador no sabe que ha aplicado, y dos corridas
 * aplicarian dos veces la misma certificacion.
 */
test('test_el_lote_de_apertura_lleva_la_certificacion_que_lo_creo', function () {
    $escena = escena_del_saldo_tardio();

    $certificacion = saldo_del_saldo_tardio([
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

    $lote = lote_del_saldo_tardio($escena['store_id'], $escena['product_id']);

    expect($lote)->not->toBeNull('El saldo certificado no dejo lote de apertura.')
        ->and((int) $lote->opening_balance_id)->toBe((int) $certificacion->id);
});

/**
 * EL MOVIMIENTO DE APERTURA DEL MINI-LIBRO LLEVA LA CERTIFICACION QUE LO CREO.
 *
 * REGLA que fija este test: *la certificacion tambien se dice en el
 * mini-libro*, y no solo en el lote: el cliente y el proveedor son las mismas
 * reglas que el stock.
 */
test('test_el_movimiento_de_apertura_del_cliente_lleva_la_certificacion_que_lo_creo', function () {
    $escena = escena_del_saldo_tardio();

    $certificacion = saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '150.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $movimiento = movimiento_del_cliente_del_saldo_tardio($escena['store_id'], $escena['customer_id']);

    expect($movimiento)->not->toBeNull('El saldo certificado no dejo movimiento de apertura.')
        ->and((int) $movimiento->opening_balance_id)->toBe((int) $certificacion->id);
});

/**
 * EL MOVIMIENTO DE APERTURA DEL LIBRO DEL PROVEEDOR LLEVA LA CERTIFICACION.
 *
 * REGLA que fija este test: *el libro del proveedor es el mismo camino que el
 * del cliente*, y su movimiento de apertura tambien dice de que certificacion
 * viene.
 */
test('test_el_movimiento_de_apertura_del_proveedor_lleva_la_certificacion_que_lo_creo', function () {
    $escena = escena_del_saldo_tardio();

    $certificacion = saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '-80.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $movimiento = movimiento_del_proveedor_del_saldo_tardio($escena['store_id'], $escena['supplier_id']);

    expect($movimiento)->not->toBeNull('El saldo certificado no dejo movimiento de apertura.')
        ->and((int) $movimiento->opening_balance_id)->toBe((int) $certificacion->id);
});

/**
 * APLICAR DOS VECES NO DUPLICA NADA.
 *
 * REGLA que fija este test: *la idempotencia es por (tienda, entidad,
 * certificacion)*. El dia del corte se puede correr dos veces, y aplicarlos
 * dos veces no puede cargar el stock dos veces.
 */
test('test_aplicar_dos_veces_no_duplica_el_lote_ni_el_movimiento_ni_el_asiento', function () {
    $escena = escena_del_saldo_tardio();

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    saldo_del_saldo_tardio([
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
            ->count())->toBe(1);
});

/**
 * EL SALDO TARDIO LLEGA AL ESTADO OPERATIVO COMO UN HECHO MAS.
 *
 * REGLA que fija este test: *un saldo certificado tarde produce un lote de
 * apertura MAS, con su propia cantidad y su propio valor, y NO modifica el
 * lote que ya existe*. Un lote es un HECHO: el FIFO lo consume, y el valor de
 * un lote consumido no se toca.
 */
test('test_el_saldo_tardio_llega_al_estado_operativo_como_un_hecho_mas', function () {
    $escena = escena_del_saldo_tardio();

    saldo_del_saldo_tardio([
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

    $primero = lote_del_saldo_tardio($escena['store_id'], $escena['product_id']);

    // Y AHORA se certifica un saldo TARDE: una entidad que aun no tiene su
    // hecho.
    $segundo = Product::create(['code' => 'CAFE-T02', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    // EL COMANDO DE COMPROBACION dice que hay desplazamiento y sale con
    // codigo 1.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    expect($codigo)->toBe(1);

    // Y LA CORRECCION: el lote del saldo tardio entra en el estado
    // operativo.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $tardio = lote_del_saldo_tardio($escena['store_id'], (int) $segundo->id);

    expect($tardio)->not->toBeNull('El saldo tardio no llego al estado operativo.')
        // SU PROPIA CANTIDAD y SU PROPIO VALOR.
        ->and((string) $tardio->quantity_received)->toBe('5.0000')
        ->and((string) $tardio->unit_cost)->toBe('1.4000')
        // Y el lote que ya existia NO SE TOCA: un hecho no se reescribe.
        ->and((string) $primero->quantity_received)->toBe('12.0000')
        ->and((string) $primero->unit_cost)->toBe('2.5000')
        ->and((int) $primero->id)->not->toBe((int) $tardio->id);
});

/**
 * EL AVISO DISTINGUE LOS DOS DESPLAZAMIENTOS.
 *
 * REGLA que fija este test: *el aviso dice cual de los dos hay*. Un aviso que
 * solo dice "hay un desfase" deja al mantenedor sin saber si lo que falta es
 * el estado operativo o el libro, y cada uno se corrige de su manera.
 */
test('test_el_aviso_distingue_el_desfase_del_libro_del_desfase_del_estado_operativo', function () {
    $escena = escena_del_saldo_tardio();

    saldo_del_saldo_tardio([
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

    $segundo = Product::create(['code' => 'CAFE-T03', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    $salida = Artisan::output();

    // Los DOS desplazamientos: el del estado operativo (el lote que no existe)
    // y el del libro (la linea neta que ya no cuadra).
    expect($codigo)->toBe(1)
        ->and($salida)->toContain('ESTADO OPERATIVO')
        ->and($salida)->toContain('LIBRO')
        ->and($salida)->toContain('7.0000')
        ->and($salida)->toContain('ops:correct-opening-balances')
        ->and($salida)->toContain('--reason');

    // Y DESPUES de corregir, el aviso NO esta: los dos desfases son cero.
    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->not->toContain('ESTADO OPERATIVO')
        ->and($salida)->not->toContain('LIBRO');
});

/**
 * LA CORRECCION ES ATOMICA ENTRE EL ESTADO OPERATIVO Y EL LIBRO.
 *
 * REGLA que fija este test: *el lote o el movimiento Y el asiento de
 * correccion entran en la MISMA transaccion*. Si el segundo falla, el primero
 * tampoco: un estado operativo corregido con un libro sin corregir es LA
 * MITAD DE LA VERDAD.
 */
test('test_la_correccion_escribe_el_hecho_y_el_asiento_en_la_misma_transaccion', function () {
    $escena = escena_del_saldo_tardio();

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '150.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Un SEGUNDO producto, con su saldo certificado TARDE.
    $segundo = Product::create(['code' => 'CAFE-T04', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    // Y un cliente SIN FICHA en la tienda: su movimiento de apertura no
    // tiene donde dejar el cache del saldo, y la correccion falla DENTRO de
    // la transaccion, DESPUES de haber escrito el lote del producto.
    $sinFicha = Customer::create(['name' => 'Cliente sin ficha', 'tax_id' => 'VEN-T03']);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $sinFicha->id,
        'amount' => '20.0000',
    ]);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera certifico saldos mas.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(1)
        // El LOTE del saldo tardio NO entra: la transaccion entera se ha
        // revertedido.
        ->and(lote_del_saldo_tardio($escena['store_id'], (int) $segundo->id))->toBeNull()
        // Y el LIBRO tampoco: no hay ni un asiento de correccion.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'ledger_entry')
            ->count())->toBe(0);
});

/**
 * EL SALDO DE UNA ENTIDAD QUE YA TIENE SU HECHO SE DICE Y NO SE TOCA.
 *
 * REGLA que fija este test: *si la cantidad o el valor de una entidad ya
 * certificada cambian, eso no es una certificacion nueva: es una correccion de
 * la carga, y la carga no sobrescribe*. El codigo no lo aplica en silencio: lo
 * DICE, porque un lote es un hecho y su valor no se toca.
 */
test('test_el_saldo_de_una_entidad_que_ya_tiene_hecho_se_dice_y_no_se_toca', function () {
    $escena = escena_del_saldo_tardio();

    $certificacion = saldo_del_saldo_tardio([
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

    // Y AHORA alguien cambia las cifras de la certificacion: eso NO es una
    // certificacion nueva (una certificacion no se re-certifica), es una
    // correccion de la carga.
    DB::table('opening_balances')
        ->where('id', $certificacion->id)
        ->update([
            'quantity' => '15.0000',
            'amount' => '40.0000',
            'updated_at' => now(),
        ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('certificacion')
        // Y el lote NO se toca: un hecho no se reescribe.
        ->and((string) lote_del_saldo_tardio($escena['store_id'], $escena['product_id'])->quantity_received)
        ->toBe('12.0000')
        ->and(DB::table('inventory_lots')
            ->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')
            ->count())->toBe(1);
});

/**
 * EL CICLO COMPLETO: aplicar, certificar un saldo TARDE, comprobar, corregir.
 *
 * REGLA que fija este test: *las TRES cosas cuadran*: el LOTE (la cantidad y
 * el valor certificados), el MINI-LIBRO (el saldo del cliente) y el LIBRO (la
 * linea neta de la familia).
 */
test('test_el_ciclo_completo_cuadra_el_lote_el_mini_libro_y_el_libro', function () {
    $escena = escena_del_saldo_tardio();

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '12.0000',
        'amount' => '30.0000',
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '150.0000',
    ]);

    // 1. APLICAR.
    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // 2. CERTIFICAR UN SALDO TARDE: un producto y un cliente que aun no
    // tienen su hecho.
    $segundo = Product::create(['code' => 'CAFE-T05', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    $otro = Customer::create(['name' => 'Luis Prado', 'tax_id' => 'VEN-T04']);
    CustomerStore::create([
        'customer_id' => $otro->id,
        'store_id' => $escena['store_id'],
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    saldo_del_saldo_tardio([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $otro->id,
        'amount' => '70.0000',
    ]);

    // 3. EL COMANDO DE COMPROBACION dice que hay desplazamiento y sale con
    // codigo 1.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    expect($codigo)->toBe(1);

    // 4. CORREGIR.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera certifico un saldo de stock y uno de cliente mas.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    // 5. Y LAS TRES COSAS CUADRAN.
    $lote = lote_del_saldo_tardio($escena['store_id'], (int) $segundo->id);
    $movimiento = movimiento_del_cliente_del_saldo_tardio($escena['store_id'], (int) $otro->id);

    expect($lote)->not->toBeNull()
        ->and((string) $lote->quantity_received)->toBe('5.0000')
        ->and((string) $lote->unit_cost)->toBe('1.4000')
        ->and($movimiento)->not->toBeNull()
        ->and((string) $movimiento->amount)->toBe('70.0000')
        ->and((string) $movimiento->balance_after)->toBe('70.0000')
        // Y EL LIBRO: la linea neta de la familia del stock son 30 + 7.
        ->and((string) DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_stock')
            ->value('amount'))->toBe('30.0000')
        ->and((string) DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'ledger_entry')
            ->where('description', 'like', '%stock%')
            ->value('amount'))->toBe('7.0000');

    // Y EL COMANDO DE COMPROBACION sale con codigo 0: los dos desfases son
    // cero.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    expect($codigo)->toBe(0);
});
