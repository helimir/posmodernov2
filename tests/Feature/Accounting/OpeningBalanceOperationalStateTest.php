<?php

use App\Domain\Credit\CustomerBalanceService;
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
 * F3-41-T — el ESTADO OPERATIVO DE LOS SALDOS: la firma es el acta, no la
 * carga.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: la firma deja las cifras en
 * `opening_balances` (el ACTA), pero el estado operativo del v2 (el stock, que
 * son los LOTES, y la deuda del cliente, que es su MINI-LIBRO) se deriva de
 * HECHOS. Y hay dos hechos que no llegan:
 *
 *  - el CREDITO A FAVOR del cliente: el saldo del cliente es la SUMA CON SIGNO
 *    de sus movimientos, y un movimiento NUNCA se guarda por su magnitud (el
 *    `abs()` que suma el valor absoluto es lo que rompe la regla);
 *  - los SALDOS TARDIOS: una certificacion que se vuelve a firmar con OTRAS
 *    cifras (la carga se corrige) dice "ya aplicado" y no se toca: el libro se
 *    corrige con un asiento nuevo, pero el lote y el mini-libro se quedan con
 *    la cifra vieja. Son DOS VERDADES, y el que mide tiene que mirar los
 *    LOTES, no solo los asientos.
 *
 * Reglas que fija:
 *
 *  - EL SALDO ES LA SUMA CON SIGNO de los movimientos del cliente: un credito a
 *    favor (la tienda le debe) es un saldo NEGATIVO, y el movimiento que lo
 *    dice es un hecho CON SU SIGNO.
 *  - UN SALDO TARDIO LLEGA AL ESTADO OPERATIVO: el ajuste es un HECHO NUEVO
 *    (el DELTA, con su signo), nunca la reescritura del hecho que ya existe,
 *    y la apertura sigue siendo UNA por par (tienda, entidad).
 *  - EL AJUSTE Y EL ASIENTO DE CORRECCION entran en la MISMA transaccion: o
 *    entran los dos, o no entra ninguno.
 *  - Y LO QUE NO LLEGA SE DICE: el comando que aplica dice que el estado
 *    operativo quedo desfasado, y por que (una cifra que esta en el acta y no
 *    en los lotes es una cifra que no se puede vender).
 */

/**
 * La ESCENA del estado operativo: una tienda con su plan de cuentas, un
 * producto, un cliente que debe, un cliente a quien la tienda le debe, y la
 * persona que firma.
 *
 * @return array{store_id: int, product_id: int, deudor: int, acreedor: int, user_id: int}
 */
function escena_del_estado_operativo(): array
{
    $tienda = Store::create(['name' => 'Sucursal del estado operativo']);

    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina.operativo@ejemplo.test',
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

    $producto = Product::create(['code' => 'CAFE-E01', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    $deudor = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-E01']);
    $acreedor = Customer::create(['name' => 'Luis Prado', 'tax_id' => 'VEN-E02']);

    foreach ([$deudor, $acreedor] as $cliente) {
        CustomerStore::create([
            'customer_id' => $cliente->id,
            'store_id' => $tienda->id,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    return [
        'store_id' => (int) $tienda->id,
        'product_id' => (int) $producto->id,
        'deudor' => (int) $deudor->id,
        'acreedor' => (int) $acreedor->id,
        'user_id' => (int) $firma->id,
    ];
}

/**
 * Un SALDO DE APERTURA CERTIFICADO.
 *
 * @param  array<string, mixed>  $atributos
 */
function saldo_certificado_del_estado_operativo(array $atributos): OpeningBalance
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
 * LA CARGA SE CORRIGE: la certificacion vuelve a firmarse con OTRAS cifras.
 *
 * REGLA que fija este ayudante: *una certificacion no se re-certifica, y la
 * carga no sobrescribe una cifra ya cargada*. Lo que cambia aqui son las
 * cifras de la CARGA (el fichero que entro al v2), y eso es lo que el codigo
 * tiene que detectar y decir.
 *
 * @param  array<string, string>  $cifras
 */
function corregir_la_carga_del_estado_operativo(OpeningBalance $certificacion, array $cifras): void
{
    DB::table('opening_balances')
        ->where('id', $certificacion->id)
        ->update($cifras + ['updated_at' => now()]);
}

/**
 * El SALDO del cliente, derivado de su mini-libro.
 */
function saldo_del_cliente_del_estado_operativo(int $storeId, int $customerId): string
{
    return app(CustomerBalanceService::class)->balance($customerId, $storeId);
}

/**
 * Los MOVIMIENTOS del mini-libro de un cliente.
 *
 * @return list<object>
 */
function movimientos_del_cliente_del_estado_operativo(int $storeId, int $customerId): array
{
    return DB::table('customer_ledger_entries')
        ->where('store_id', $storeId)
        ->where('customer_id', $customerId)
        ->orderBy('id')
        ->get()
        ->all();
}

/**
 * El LOTE de apertura de un producto.
 */
function lote_de_apertura_del_estado_operativo(int $storeId, int $productId): ?object
{
    return DB::table('inventory_lots')
        ->where('store_id', $storeId)
        ->where('product_id', $productId)
        ->where('origin', 'opening')
        ->orderBy('id')
        ->first();
}

/**
 * EL CREDITO A FAVOR DEL CLIENTE LLEGA AL MINI-LIBRO CON SU SIGNO.
 *
 * REGLA que fija este test: *el saldo del cliente es la SUMA CON SIGNO de sus
 * movimientos*. Un cliente a quien la TIENDA le debe tiene un saldo NEGATIVO
 * (le deben), y el movimiento que lo dice es un hecho CON SU SIGNO: no un
 * `adjustment`, que suma el valor ABSOLUTO y por eso no puede representar un
 * credito a favor.
 */
test('test_el_credito_a_favor_del_cliente_llega_al_mini_libro_con_su_signo', function () {
    $escena = escena_del_estado_operativo();

    saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['acreedor'],
        'amount' => '-40.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $movimientos = movimientos_del_cliente_del_estado_operativo($escena['store_id'], $escena['acreedor']);

    expect($codigo)->toBe(0)
        ->and($movimientos)->toHaveCount(1)
        // El movimiento lleva SU SIGNO: la tienda le debe 40.
        ->and((string) $movimientos[0]->amount)->toBe('-40.0000')
        // Y el saldo es NEGATIVO: le deben.
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['acreedor']))->toBe('-40.0000')
        // Y NO es 40: un credito a favor que SUMA es un cliente que debe.
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['acreedor']))->not->toBe('40.0000')
        // Y la DEUDA es cero: no se debe nada, y la deuda no es un numero
        // negativo.
        ->and(app(CustomerBalanceService::class)->due($escena['acreedor'], $escena['store_id']))->toBe('0.0000');
});

/**
 * UN SALDO TARDIO LLEGA AL ESTADO OPERATIVO: EL MINI-LIBRO SE AJUSTA.
 *
 * REGLA que fija este test: *una certificacion que se vuelve a firmar con
 * otras cifras NO se queda con la cifra vieja en el mini-libro*. El ajuste es
 * un HECHO NUEVO con el DELTA (y con su signo), y el saldo del cliente pasa a
 * ser el que dice el ACTA.
 */
test('test_el_saldo_tardio_de_un_cliente_ya_aplicado_ajusta_el_mini_libro_con_el_delta', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']))->toBe('100.0000');

    // Y AHORA la carga se corrige: la certificacion vuelve a firmarse con
    // 150.
    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    // El comando que aplica DICE el desfase y sale con codigo 1.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(1);

    // Y LA CORRECCION: el mini-libro se ajusta con el DELTA.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0)
        // El saldo del cliente es el que dice el ACTA.
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']))->toBe('150.0000');

    $movimientos = movimientos_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']);

    expect($movimientos)->toHaveCount(2)
        // El primero es la apertura, con SU importe.
        ->and((string) $movimientos[0]->amount)->toBe('100.0000')
        // Y el segundo es el AJUSTE: el DELTA, con su signo.
        ->and((string) $movimientos[1]->amount)->toBe('50.0000')
        ->and((string) $movimientos[1]->type)->toBe('opening_adjustment')
        // Y el ajuste dice de que certificacion viene.
        ->and((int) $movimientos[1]->opening_balance_id)->toBe((int) $certificacion->id);
});

/**
 * EL AJUSTE ES UN HECHO NUEVO, Y EL HECHO QUE YA EXISTE NO SE REESCRIBE.
 *
 * REGLA que fija este test: *un hecho es un hecho*. El movimiento de apertura
 * sigue en el mini-libro con su importe, y el ajuste es OTRO movimiento: la
 * apertura es UNA por par (tienda, entidad), y el ajuste posterior es otro
 * hecho.
 */
test('test_el_ajuste_es_un_hecho_nuevo_y_no_reescribe_el_movimiento_de_apertura', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
        '--confirm' => true,
    ]);

    $movimientos = movimientos_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']);

    // El movimiento de APERTURA no se toca: un hecho no se reescribe.
    expect((string) $movimientos[0]->amount)->toBe('100.0000')
        ->and((string) $movimientos[0]->type)->toBe('opening')
        // Y la apertura es UNA por par (tienda, entidad): el ajuste es otro
        // tipo, no otra apertura.
        ->and(DB::table('customer_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('customer_id', $escena['deudor'])
            ->where('type', 'opening')
            ->count())->toBe(1);
});

/**
 * UN AJUSTE A LA BAJA RESTA: EL DELTA LLEGA CON SU SIGNO.
 *
 * REGLA que fija este test: *un movimiento nunca se guarda por su magnitud*.
 * Si la carga se corrige a la baja, el ajuste RESTA: el saldo del cliente es
 * la suma con signo de sus movimientos, y un ajuste que sumara el valor
 * absoluto dejaria al cliente debiendo mas de lo que debe.
 */
test('test_un_ajuste_a_la_baja_resta_el_saldo_del_cliente', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '40.0000']);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
        '--confirm' => true,
    ]);

    $movimientos = movimientos_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']);

    expect($codigo)->toBe(0)
        ->and($movimientos)->toHaveCount(2)
        ->and((string) $movimientos[1]->amount)->toBe('-60.0000')
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']))->toBe('40.0000');
});

/**
 * EL AJUSTE Y EL ASIENTO DE CORRECCION ENTRAN EN LA MISMA TRANSACCION.
 *
 * REGLA que fija este test: *o entra el estado operativo y el libro, o no
 * entra ninguno*. Un mini-libro ajustado con un libro sin corregir es LA MITAD
 * DE LA VERDAD, que es justo lo que esta unidad existe para matar.
 */
test('test_el_ajuste_del_mini_libro_y_el_asiento_de_correccion_entran_en_la_misma_transaccion', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    // Y un cliente SIN FICHA en la tienda: su movimiento no tiene donde dejar
    // el cache del saldo, y la correccion falla DENTRO de la transaccion.
    $sinFicha = Customer::create(['name' => 'Cliente sin ficha', 'tax_id' => 'VEN-E09']);

    $certificacionSinFicha = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $sinFicha->id,
        'amount' => '20.0000',
    ]);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(1)
        // El AJUSTE NO entra: la transaccion entera se ha revertido.
        ->and(DB::table('customer_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening_adjustment')
            ->count())->toBe(0)
        // Y el LIBRO tampoco: no hay ni un asiento de correccion.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('reference_type', 'ledger_entry')
            ->count())->toBe(0)
        // Y el saldo del cliente sigue como estaba.
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']))->toBe('100.0000');
});

/**
 * EL AJUSTE ES IDEMPOTENTE.
 *
 * REGLA que fija este test: *la correccion se puede correr dos veces sin
 * duplicar*. La segunda vez el delta ya es cero, y no se escribe nada.
 */
test('test_el_ajuste_es_idempotente_y_no_duplica_movimientos', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    $primera = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
        '--confirm' => true,
    ]);

    $segunda = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
        '--confirm' => true,
    ]);

    expect($primera)->toBe(0)
        ->and($segunda)->toBe(0)
        ->and(DB::table('customer_ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->where('type', 'opening_adjustment')
            ->count())->toBe(1)
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']))->toBe('150.0000');
});

/**
 * EL COMANDO QUE APLICA DICE QUE EL ESTADO OPERATIVO QUEDO DESFASADO, Y POR
 * QUE.
 *
 * REGLA que fija este test: *el aviso dice cual de los dos desplazamientos hay
 * y por que importa*. Una cifra que esta en el acta y no en los lotes es una
 * cifra que no se puede vender; una cifra que esta en el acta y no en el
 * mini-libro es una deuda que no se puede cobrar. El aviso lo dice.
 */
test('test_el_comando_que_aplica_dice_que_el_estado_operativo_esta_desfasado', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
    ]);

    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('ESTADO OPERATIVO')
        // Y POR QUE: la cifra del acta no es la del mini-libro.
        ->and($salida)->toContain('100.0000')
        ->and($salida)->toContain('150.0000')
        // Y el camino: el comando de correccion, con su motivo.
        ->and($salida)->toContain('ops:correct-opening-balances')
        ->and($salida)->toContain('--reason');
});

/**
 * EL CASO NORMAL SIGUE EN VERDE.
 *
 * REGLA que fija este test: *una sola certificacion, aplicada una vez, no
 * desfase nada*. El desfase (la certificacion contra lo escrito) es CERO, y el
 * comando sale con codigo 0.
 */
test('test_el_caso_normal_no_se_desfasa', function () {
    $escena = escena_del_estado_operativo();

    saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '25.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->not->toContain('DESFIASADO')
        ->and($salida)->not->toContain('ESTADO OPERATIVO')
        // Y el saldo del cliente es el certificado.
        ->and(saldo_del_cliente_del_estado_operativo($escena['store_id'], $escena['deudor']))->toBe('100.0000');
});

/**
 * EL TIPO DICE EL SENTIDO, Y EL SALDO ES LA SUMA CON SIGNO.
 *
 * REGLA que fija este test: *cada tipo de movimiento tiene UN sentido* (la
 * venta suma, el cobro resta, el reintegro resta, el ajuste suma), y el saldo
 * del cliente es la SUMA CON SIGNO de sus movimientos. Y LA EXCEPCION es el
 * saldo de apertura (y su ajuste), que puede ir en los DOS sentidos: por eso
 * tienen su propio tipo, y por eso su importe va con su signo.
 *
 * Y LO QUE ESTA FUERA DE ALCANCE (deuda con nombre): un cliente con credito a
 * favor NO puede cobrar ese credito (el cobro resta, y el credito tambien
 * resta): compensar un credito a favor es otro tipo de movimiento, y ese tipo
 * todavia no existe. La venta si funciona con credito a favor (la venta suma y
 * el cobro resta, y el credito sobrevive).
 */
test('test_el_tipo_dice_el_sentido_y_el_saldo_es_la_suma_con_signo', function () {
    $escena = escena_del_estado_operativo();

    saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['acreedor'],
        'amount' => '-40.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    $servicio = app(CustomerBalanceService::class);

    // El DEUDOR: una venta suma y un cobro resta.
    $servicio->registerSale(
        customerId: $escena['deudor'],
        storeId: $escena['store_id'],
        amount: '40.0000',
        referenceNo: 'VENTA-1',
        entryDate: new DateTimeImmutable('2026-12-02'),
    );

    expect($servicio->balance($escena['deudor'], $escena['store_id']))->toBe('140.0000');

    $servicio->registerPayment(
        customerId: $escena['deudor'],
        storeId: $escena['store_id'],
        amount: '40.0000',
        referenceNo: 'COBRO-1',
        entryDate: new DateTimeImmutable('2026-12-02'),
    );

    expect($servicio->balance($escena['deudor'], $escena['store_id']))->toBe('100.0000');

    // Y el ACREEDOR: su credito a favor es NEGATIVO, y una venta con efectivo
    // lo deja igual (la venta suma y el cobro resta).
    $servicio->registerSale(
        customerId: $escena['acreedor'],
        storeId: $escena['store_id'],
        amount: '25.0000',
        referenceNo: 'VENTA-2',
        entryDate: new DateTimeImmutable('2026-12-02'),
    );

    $servicio->registerPayment(
        customerId: $escena['acreedor'],
        storeId: $escena['store_id'],
        amount: '25.0000',
        referenceNo: 'COBRO-2',
        entryDate: new DateTimeImmutable('2026-12-02'),
    );

    expect($servicio->balance($escena['acreedor'], $escena['store_id']))->toBe('-40.0000')
        ->and($servicio->due($escena['acreedor'], $escena['store_id']))->toBe('0.0000');
});

/**
 * EL AJUSTE QUEDA AUDITADO.
 *
 * REGLA que fija este test: *el ajuste del estado operativo queda escrito
 * donde se busca*: en la auditoria de negocio, que es la que se consulta
 * cuando alguien pregunta por que el mini-libro del cliente tiene dos
 * movimientos de apertura.
 */
test('test_el_ajuste_del_estado_operativo_queda_auditado', function () {
    $escena = escena_del_estado_operativo();

    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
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
        ->and((string) $auditoria->first()->context)->toContain('50.0000')
        ->and((string) $auditoria->first()->context)->toContain('La direccion financiera corrigio la carga del saldo del cliente.');
});

/**
 * EL ARNES: el hueco, de punta a punta.
 *
 * Y NO ES UN "SMOKE TEST": es el recorrido del dominio de verdad, con las
 * cifras del contrato.
 */
test('test_el_hueco_de_punta_a_punta_del_estado_operativo', function () {
    $escena = escena_del_estado_operativo();
    $tienda = $escena['store_id'];

    // 1. Un cliente que DEBE 100.
    $certificacion = saldo_certificado_del_estado_operativo([
        'store_id' => $tienda,
        'kind' => 'customer_balance',
        'customer_id' => $escena['deudor'],
        'amount' => '100.0000',
    ]);

    // 2. Un cliente a quien la TIENDA LE DEBE 40 (credito a favor).
    saldo_certificado_del_estado_operativo([
        'store_id' => $tienda,
        'kind' => 'customer_balance',
        'customer_id' => $escena['acreedor'],
        'amount' => '-40.0000',
    ]);

    // 3. Un STOCK de 10 unidades.
    saldo_certificado_del_estado_operativo([
        'store_id' => $tienda,
        'kind' => 'stock',
        'product_id' => $escena['product_id'],
        'quantity' => '10.0000',
        'amount' => '25.0000',
    ]);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $tienda,
        '--confirm' => true,
    ]);

    $movimientoDelDeudor = movimientos_del_cliente_del_estado_operativo($tienda, $escena['deudor'])[0] ?? null;
    $movimientoDelAcreedor = movimientos_del_cliente_del_estado_operativo($tienda, $escena['acreedor'])[0] ?? null;
    $lote = lote_de_apertura_del_estado_operativo($tienda, $escena['product_id']);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES: la aplicacion ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, 'movimiento del deudor: '.($movimientoDelDeudor->amount ?? 'NO HAY').PHP_EOL);
    fwrite(STDOUT, 'saldo del deudor: '.saldo_del_cliente_del_estado_operativo($tienda, $escena['deudor']).PHP_EOL);
    fwrite(STDOUT, 'movimiento del acreedor: '.($movimientoDelAcreedor->amount ?? 'NO HAY').PHP_EOL);
    fwrite(STDOUT, 'saldo del acreedor: '.saldo_del_cliente_del_estado_operativo($tienda, $escena['acreedor']).PHP_EOL);
    fwrite(STDOUT, 'lote: '.($lote->quantity_received ?? 'NO HAY').' unidades'.PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(0)
        ->and($movimientoDelDeudor)->not->toBeNull()
        ->and((string) $movimientoDelDeudor->amount)->toBe('100.0000')
        ->and(saldo_del_cliente_del_estado_operativo($tienda, $escena['deudor']))->toBe('100.0000')
        ->and($movimientoDelAcreedor)->not->toBeNull()
        ->and((string) $movimientoDelAcreedor->amount)->toBe('-40.0000')
        ->and(saldo_del_cliente_del_estado_operativo($tienda, $escena['acreedor']))->toBe('-40.0000')
        ->and($lote)->not->toBeNull()
        ->and((string) $lote->quantity_received)->toBe('10.0000');

    // 4. Un saldo TARDIO: la carga se corrige y el cliente pasa a deber 150.
    corregir_la_carga_del_estado_operativo($certificacion, ['amount' => '150.0000']);

    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $tienda,
        '--confirm' => true,
    ]);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES: el saldo tardio ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, 'saldo del deudor: '.saldo_del_cliente_del_estado_operativo($tienda, $escena['deudor']).PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(1);

    // 5. LA CORRECCION: el libro contable y el mini-libro, los dos ajustados.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $tienda,
        '--reason' => 'La direccion financiera corrigio la carga del saldo del cliente.',
        '--confirm' => true,
    ]);

    $movimientos = movimientos_del_cliente_del_estado_operativo($tienda, $escena['deudor']);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES: la correccion ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, 'movimientos del deudor: '.implode(' | ', array_map(
        static fn (object $movimiento): string => (string) $movimiento->type.': '.(string) $movimiento->amount,
        $movimientos,
    )).PHP_EOL);
    fwrite(STDOUT, 'saldo del deudor: '.saldo_del_cliente_del_estado_operativo($tienda, $escena['deudor']).PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(0)
        ->and(saldo_del_cliente_del_estado_operativo($tienda, $escena['deudor']))->toBe('150.0000');

    // 6. Y EL DESFASE: la certificacion contra lo escrito, en cero.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $tienda,
    ]);

    fwrite(STDOUT, PHP_EOL.'=== EL ARNES: la comprobacion ==='.PHP_EOL);
    fwrite(STDOUT, 'codigo de salida: '.$codigo.PHP_EOL);
    fwrite(STDOUT, Artisan::output().PHP_EOL);

    expect($codigo)->toBe(0)
        ->and(Artisan::output())->not->toContain('DESFIASADO');
});
