<?php

use App\Models\Customer;
use App\Models\CustomerStore;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccountCatalogue;

/**
 * F3-20-T — la CORRECCION del asiento de apertura es un ASIENTO NUEVO.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: un asiento es un HECHO y no se reescribe,
 * asi que cuando DESPUES de aplicar los saldos certificados se certifica UN
 * MAS, el asiento se queda con la cifra vieja: el estado operativo (los lotes
 * y los mini-libros) ya tiene la cifra nueva y el libro contable la anterior.
 * Son DOS VERDADES, y hasta ahora el unico camino era que el mantenedor lo
 * arreglara a mano (o que rehaciera el corte entero).
 *
 * LA DECISION DEL MANTENEDOR YA ESTA TOMADA: *un asiento es un hecho y no se
 * reescribe; la correccion es un ASIENTO NUEVO*.
 *
 * Reglas que fija:
 *
 *  - la correccion es un asiento NUEVO, de un tipo NUEVO del catalogo
 *    (`opening_balance_correction`): el asiento viejo NO se toca (ni su
 *    importe, ni sus lineas) y sigue visible en el libro;
 *  - las lineas de la correccion son las MISMAS cuentas del asiento que
 *    corrige, con el DELTA, y un delta NEGATIVO INVIERTE el debe y el haber;
 *  - la correccion REFERENCIA al asiento que corrige, y su fecha de negocio
 *    es la de HOY: es un hecho nuevo, no el de la apertura que corrige;
 *  - la correccion PIDE MOTIVO: una correccion sin motivo es un cambio de
 *    hecho sin explicacion. Y el motivo queda escrito en el asiento y en la
 *    auditoria de negocio;
 *  - la correccion es IDEMPOTENTE: si los asientos de la familia ya cuadran
 *    con la linea neta, el comando dice que no hay nada que corregir y no
 *    escribe nada;
 *  - SOLO se corrige lo CERTIFICADO: un saldo pendiente no entra en la linea
 *    neta, porque una certificacion es un ACTO humano y sin firma no hay
 *    hecho;
 *  - y la COMPROBACION del desfase cambia: compara la SUMA de los asientos de
 *    la familia (el original y sus correcciones) con la linea neta de ahora.
 *    Despues de corregir, el desfase es CERO.
 */

/**
 * La ESCENA de la correccion: una tienda con su plan de cuentas, un producto
 * con su ficha y un cliente con la suya.
 *
 * @return array{store_id: int, product_id: int, customer_id: int, user_id: int}
 */
function escena_de_la_correccion(): array
{
    $tienda = Store::create(['name' => 'Sucursal de la correccion']);

    // Quien FIRMA: la certificacion es un hecho humano, y `certified_by` es
    // una clave foranea a `users`.
    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina.correccion@ejemplo.test',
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

    $producto = Product::create(['code' => 'CAFE-020', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    $cliente = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-020']);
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
 * Un SALDO DE APERTURA CERTIFICADO (o sin firma, si se le pide).
 *
 * @param  array<string, mixed>  $atributos
 */
function saldo_de_la_correccion(array $atributos): OpeningBalance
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
function apertura_de_la_correccion(int $storeId, string $referenceType): ?object
{
    return DB::table('ledger_entries')
        ->where('store_id', $storeId)
        ->where('reference_type', $referenceType)
        ->orderBy('id')
        ->first();
}

/**
 * Los ASIENTOS DE CORRECCION de un asiento de apertura.
 *
 * @return Collection<int, object>
 */
function correcciones_de_la_apertura(int $entryId): Collection
{
    return DB::table('ledger_entries')
        ->where('reference_type', 'ledger_entry')
        ->where('reference_id', $entryId)
        ->orderBy('id')
        ->get();
}

/**
 * Las LINEAS de un asiento, por codigo de cuenta.
 *
 * @return array<string, object>
 */
function lineas_de_la_correccion(int $entryId): array
{
    $lineas = [];

    foreach (DB::table('ledger_lines')->where('ledger_entry_id', $entryId)->orderBy('id')->get() as $linea) {
        $lineas[(string) $linea->account_code] = $linea;
    }

    return $lineas;
}

/**
 * LA CORRECCION ES UN ASIENTO NUEVO, Y EL VIEJO NO SE TOCA.
 *
 * REGLA que fija este test: *un asiento es un HECHO y no se reescribe*. La
 * correccion del desfase es un asiento NUEVO (del tipo nuevo del catalogo),
 * y el asiento de apertura sigue en el libro con su importe y sus lineas
 * intactos.
 */
test('test_el_desfase_se_corrije_con_un_asiento_nuevo_y_el_asiento_viejo_no_se_toca', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $original = apertura_de_la_correccion($escena['store_id'], 'opening_stock');

    expect($original)->not->toBeNull('El stock certificado no dejo asiento de apertura.');

    // Y AHORA se certifica UN SALDO MAS: la linea neta de la familia pasa de
    // 30 a 37.
    $segundo = Product::create(['code' => 'CAFE-021', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    // El comando de comprobacion DICE el desfase y sale con codigo 1.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(1);

    // Y LA CORRECCION.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas antes del corte.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $correcciones = correcciones_de_la_apertura((int) $original->id);

    expect($correcciones)->toHaveCount(1, 'La correccion no escribio ningun asiento.')
        // El TIPO es el NUEVO del catalogo: una correccion no es una apertura.
        ->and(DB::table('ledger_entry_types')
            ->where('id', $correcciones->first()->entry_type_id)
            ->value('code'))->toBe('opening_balance_correction')
        // Y el IMPORTE de la correccion es el DELTA.
        ->and((string) $correcciones->first()->amount)->toBe('7.0000')
        // Y el asiento VIEJO NO SE TOCA: un hecho no se reescribe.
        ->and((string) $original->amount)->toBe('30.0000')
        ->and((string) apertura_de_la_correccion($escena['store_id'], 'opening_stock')->amount)->toBe('30.0000')
        ->and(lineas_de_la_correccion((int) $original->id))->toHaveKey('1300000')
        // Y el asiento corregido SIGUE VISIBLE en el libro: los dos están.
        ->and(DB::table('ledger_entries')
            ->where('store_id', $escena['store_id'])
            ->whereIn('reference_type', ['opening_stock', 'ledger_entry'])
            ->count())->toBe(2);
});

/**
 * LAS LINEAS DE LA CORRECCION SON LAS MISMAS CUENTAS, CON EL DELTA.
 *
 * REGLA que fija este test: *la correccion se asienta en las MISMAS cuentas
 * del asiento que corrige*, con el delta: el stock correction es un DEBE de
 * las existencias y un HABER del capital, como la apertura.
 */
test('test_el_asiento_de_correccion_tiene_las_mismas_cuentas_con_el_delta', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-022', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    $original = apertura_de_la_correccion($escena['store_id'], 'opening_stock');
    $correccion = correcciones_de_la_apertura((int) $original->id)->first();

    $lineas = lineas_de_la_correccion((int) $correccion->id);

    expect($lineas)->toHaveKey('1300000')
        ->and((string) $lineas['1300000']->debit)->toBe('7.0000')
        ->and((string) $lineas['1300000']->credit)->toBe('0.0000')
        ->and($lineas)->toHaveKey('3100000')
        ->and((string) $lineas['3100000']->credit)->toBe('7.0000')
        ->and((string) $lineas['3100000']->debit)->toBe('0.0000');
});

/**
 * UN DELTA NEGATIVO INVIERTE EL DEBE Y EL HABER.
 *
 * REGLA que fija este test: *la correccion de un delta negativo es el espejo
 * del asiento que corrige*. Si la linea neta de la familia BAJA (la cartera
 * de los clientes pasa de 150 a 100), la correccion ABONA la cartera y CARGA
 * el capital: el signo invertido, y el libro sigue cuadrando.
 */
test('test_un_delta_negativo_invierte_el_debe_y_el_haber', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $escena['customer_id'],
        'amount' => '150.0000',
    ]);

    Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);

    // Y AHORA se certifica el credito A FAVOR de otro cliente: la linea neta
    // de la familia pasa de 150 a 100.
    $otro = Customer::create(['name' => 'Luis Prado', 'tax_id' => 'VEN-020-B']);
    CustomerStore::create([
        'customer_id' => $otro->id,
        'store_id' => $escena['store_id'],
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'customer_balance',
        'customer_id' => $otro->id,
        'amount' => '-50.0000',
    ]);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un credito a favor de un cliente.',
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(0);

    $original = apertura_de_la_correccion($escena['store_id'], 'opening_customer_balance');
    $correccion = correcciones_de_la_apertura((int) $original->id)->first();

    expect($correccion)->not->toBeNull('La correccion no escribio ningun asiento.');

    $lineas = lineas_de_la_correccion((int) $correccion->id);

    // El delta es de -50: la cartera se ABONA y el capital se CARGA.
    expect((string) $correccion->amount)->toBe('50.0000')
        ->and((string) $lineas['1200000']->credit)->toBe('50.0000')
        ->and((string) $lineas['1200000']->debit)->toBe('0.0000')
        ->and((string) $lineas['3100000']->debit)->toBe('50.0000')
        ->and((string) $lineas['3100000']->credit)->toBe('0.0000');
});

/**
 * LA CORRECCION PIDE MOTIVO.
 *
 * REGLA que fija este test: *una correccion sin motivo es un cambio de hecho
 * sin explicacion*. El comando la rechaza y NO escribe nada.
 */
test('test_la_correccion_pide_motivo', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-023', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    // SIN MOTIVO: el comando falla y no escribe NADA.
    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('MOTIVO')
        ->and(DB::table('ledger_entries')->where('reference_type', 'ledger_entry')->count())->toBe(0);
});

/**
 * EL MOTIVO QUEDA EN EL ASIENTO Y EN LA AUDITORIA DE NEGOCIO.
 *
 * REGLA que fija este test: *el motivo de una correccion queda escrito donde
 * se busca*: en la descripcion del asiento y en la auditoria, que es la que
 * se consulta cuando alguien pregunta por que el libro tiene dos asientos.
 */
test('test_el_motivo_queda_escrito_en_el_asiento_y_en_la_auditoria', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-024', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'La direccion financiera certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    $original = apertura_de_la_correccion($escena['store_id'], 'opening_stock');
    $correccion = correcciones_de_la_apertura((int) $original->id)->first();

    expect((string) $correccion->description)->toContain('La direccion financiera certifico un saldo de stock mas.');

    $auditoria = DB::table('audit_logs')
        ->where('action', 'opening_balance.corrected')
        ->orderBy('id')
        ->get();

    expect($auditoria)->toHaveCount(1, 'La correccion no quedo auditada.')
        ->and((string) $auditoria->first()->entity_type)->toBe('ledger_entry')
        ->and((int) $auditoria->first()->entity_id)->toBe((int) $correccion->id)
        ->and((int) $auditoria->first()->store_id)->toBe($escena['store_id'])
        ->and((string) $auditoria->first()->context)->toContain('La direccion financiera certifico un saldo de stock mas.')
        ->and((string) $auditoria->first()->context)->toContain('7.0000');
});

/**
 * LA CORRECCION ES IDEMPOTENTE.
 *
 * REGLA que fija este test: *la correccion se puede correr dos veces sin
 * duplicar*. La segunda vez los asientos de la familia ya cuadran con la linea
 * neta, asi que el comando dice que no hay nada que corregir y no escribe
 * nada.
 */
test('test_la_correccion_es_idempotente_y_no_duplica_asientos', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-025', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    $primera = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    $segunda = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    $salida = Artisan::output();

    expect($primera)->toBe(0)
        ->and($segunda)->toBe(0)
        // Y la segunda vez dice que no hay nada que corregir.
        ->and($salida)->toContain('No hay nada que corregir')
        ->and(DB::table('ledger_entries')->where('reference_type', 'ledger_entry')->count())->toBe(1);
});

/**
 * SOLO SE CORRIGE LO CERTIFICADO.
 *
 * REGLA que fija este test: *un saldo pendiente no se aplica ni se corrige*.
 * Una certificacion es un ACTO humano: sin firma no hay hecho, y un hecho sin
 * firma no cambia la linea neta de la familia.
 */
test('test_solo_se_corrige_lo_certificado_un_saldo_pendiente_no_entra_en_la_linea_neta', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    // Y AHORA un saldo SIN FIRMA: la direccion financiera todavia no lo ha
    // firmado.
    $segundo = Product::create(['code' => 'CAFE-026', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
        'certified_at' => null,
        'certified_by' => null,
    ]);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('No hay nada que corregir')
        ->and(DB::table('ledger_entries')->where('reference_type', 'ledger_entry')->count())->toBe(0);
});

/**
 * LA FECHA DE NEGOCIO DE LA CORRECCION ES LA DE HOY.
 *
 * REGLA que fija este test: *la correccion es un HECHO NUEVO*. Nace hoy, no
 * el dia de la apertura que corrige: el libro es una secuencia de hechos, y
 * un hecho de hoy no se fechaba en el pasado.
 */
test('test_la_fecha_de_negocio_de_la_correccion_es_la_de_hoy', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-027', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    $original = apertura_de_la_correccion($escena['store_id'], 'opening_stock');
    $correccion = correcciones_de_la_apertura((int) $original->id)->first();

    expect((string) $correccion->business_date)->toBe(now()->format('Y-m-d'))
        // Y el asiento que corrige sigue con SU fecha (la de la apertura).
        ->and((string) $original->business_date)->toBe('2026-12-01');
});

/**
 * DESPUES DE CORREGIR, EL DESFASE ES CERO.
 *
 * REGLA que fija este test: *la comprobacion del desfase compara la SUMA de
 * los asientos de la familia con la linea neta de ahora*. Con la correccion
 * escrita, la suma (el original mas la correccion) es la linea neta, y el
 * comando de comprobacion sale con codigo CERO.
 */
test('test_despues_de_corregir_el_desfase_es_cero_y_el_libro_cuadra', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-028', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    // ANTES de corregir: el comando de comprobacion falla con codigo 1 y dice
    // las DOS cifras.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('30.0000')
        ->and($salida)->toContain('37.0000');

    Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
        '--confirm' => true,
    ]);

    // DESPUES de corregir: el desfase es CERO.
    $codigo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $escena['store_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->not->toContain('DESFIASADO');

    // Y EL LIBRO CUADRA: el original mas la correccion es la linea neta.
    $original = apertura_de_la_correccion($escena['store_id'], 'opening_stock');
    $correccion = correcciones_de_la_apertura((int) $original->id)->first();

    $neto = BigDecimal::of((string) $original->amount)
        ->plus(BigDecimal::of((string) $correccion->amount))
        ->toScale(4, RoundingMode::HALF_UP);

    expect((string) $neto)->toBe('37.0000');
});

/**
 * EL APLICADOR SIGUE SIENDO IDEMPOTENTE: LO APLICADO, APLICADO.
 *
 * REGLA que fija este test: *la correccion es un comando APARTE*. El
 * aplicador no re-aplica lo que ya aplico, y la correccion no lo vuelve a
 * hacer: cada uno hace lo suyo, y el dia del corte se pueden correr los dos.
 */
test('test_el_aplicador_no_vuelve_a_aplicar_lo_ya_aplicado', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    expect(DB::table('ledger_entries')
        ->where('store_id', $escena['store_id'])
        ->where('reference_type', 'opening_stock')
        ->count())->toBe(1)
        ->and(DB::table('inventory_lots')
            ->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')
            ->count())->toBe(1);
});

/**
 * SIN `--confirm` NO SE ESCRIBE NADA.
 *
 * REGLA que fija este test: *una correccion no se da por accidente*. El
 * comando dice QUE va a corregir y no escribe nada.
 */
test('test_el_comando_de_correccion_no_escribe_nada_sin_confirm', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-029', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
        'store_id' => $escena['store_id'],
        'kind' => 'stock',
        'product_id' => $segundo->id,
        'quantity' => '5.0000',
        'amount' => '7.0000',
    ]);

    $codigo = Artisan::call('ops:correct-opening-balances', [
        '--store' => $escena['store_id'],
        '--reason' => 'Se certifico un saldo de stock mas.',
    ]);

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('SIN --confirm')
        ->and(DB::table('ledger_entries')->where('reference_type', 'ledger_entry')->count())->toBe(0);
});

/**
 * EL AVISO DEL APLICADOR DICE COMO CORREGIRLO.
 *
 * REGLA que fija este test: *el aviso que dice que hay un desfase dice como
 * se corrige*. Un aviso que solo dice "hay un desfase" deja al mantenedor
 * sin camino; el comando de correccion es el camino, con su motivo.
 */
test('test_el_aviso_del_aplicador_dice_como_corregir_el_desfase', function () {
    $escena = escena_de_la_correccion();

    saldo_de_la_correccion([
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

    $segundo = Product::create(['code' => 'CAFE-030', 'name' => 'Café molido 500 g']);
    ProductStore::create([
        'product_id' => $segundo->id,
        'store_id' => $escena['store_id'],
        'quantity_in_stock' => '0.0000',
    ]);

    saldo_de_la_correccion([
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
        ->and($salida)->toContain('ops:correct-opening-balances')
        ->and($salida)->toContain('--reason');
});
