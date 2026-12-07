<?php

use App\Models\BankAccount;
use App\Models\BankAccountStore;
use App\Models\Customer;
use App\Models\CustomerStore;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierStore;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;
use Tests\Support\AccountCatalogue;

/**
 * F3-35-T — el DIA del CORTE, ENSAYABLE: un comando que hace el dia entero en
 * orden y da un veredicto.
 *
 * EL DEFECTO QUE ESTA UNIDAD CIERRA: la guia del corte tiene el guion del dia
 * (el Anexo), pero el guion esta ESCRITO, no EJECUTABLE: el operador teclea
 * cuatro comandos y lee cuatro salidas, y el veredicto ("el corte puede
 * hacerse") lo tiene que pronunciar el operador. Y no hay forma de ENSAYAR el
 * dia entero sin tocar produccion.
 *
 * Reglas que fija:
 *
 *  - el comando hace el dia ENTERO y EN ORDEN: cargar, certificar, aplicar y
 *    comprobar;
 *  - da un VEREDICTO: "el corte puede hacerse" o "esto es lo que falta";
 *  - es IDEMPOTENTE: el dia se puede repetir sin duplicar nada (el import salta
 *    lo ya cargado, la firma salta lo ya firmado y la aplicacion salta lo ya
 *    aplicado);
 *  - comprueba las CONDICIONES del dia: los INTERRUPTORES que el dia exige
 *    (la emision fiscal encendida, el sync del legacy y el del adaptador
 *    apagados) y avisa de los que estan encendidos y no deberian;
 *  - SIN `--confirm` no escribe NADA: dice QUE va a hacer.
 */

/**
 * El ESCENARIO del ensayo: el legacy con sus cifras, el catalogo del v2 con
 * las mismas entidades, y el fichero de saldos que sale de la extraccion.
 *
 * @return array{store_id: int, user_id: int, csv: string, catalogue: string}
 */
function escena_del_ensayo(): array
{
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $csv = sys_get_temp_dir().'/ensayo-'.bin2hex(random_bytes(6)).'.csv';
    $valores = sys_get_temp_dir().'/ensayo-valores-'.bin2hex(random_bytes(6)).'.csv';
    $catalogo = sys_get_temp_dir().'/ensayo-catalogo-'.bin2hex(random_bytes(6));

    mkdir($catalogo, 0o777, true);

    file_put_contents($valores, "code,value\n"
        ."84719278,1234.5000\n"
        ."93376297,1500.0000\n"
        ."63168163,300.0000\n"
        ."54738453,1000.0000\n"
        ."931240157,2500.0000\n");

    Artisan::call('ops:extract-legacy-balances', [
        '--store' => 1,
        '--out' => $csv,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
    ]);

    // Y EL CATALOGO del legacy, que el dia carga ANTES que las cifras: sin
    // productos, el stock no tiene a quien colgar.
    Artisan::call('ops:extract-legacy-catalogue', [
        '--store' => 1,
        '--out' => $catalogo,
    ]);

    @unlink($valores);

    $tienda = Store::create(['name' => 'Sucursal Centro']);

    // El PLAN de cuentas de la tienda: sin el, los saldos no tienen a donde
    // escribir su asiento.
    foreach ([
        'cash' => ['1100000', 'Efectivo y caja', 'asset'],
        'receivable' => ['1200000', 'Cuentas por cobrar', 'asset'],
        'revenue' => ['4010000', 'Ventas', 'income'],
        'tax_payable' => ['2110000', 'Impuesto por pagar', 'liability'],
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

    foreach ([
        '84719278' => 'hp core i5',
        '93376297' => 'INKA KOLA',
        '63168163' => 'PALTA',
        '54738453' => 'SODA FIELD',
        '931240157' => 'CHOCMAN',
    ] as $codigo => $nombre) {
        $producto = Product::create(['code' => $codigo, 'name' => $nombre]);

        ProductStore::create([
            'product_id' => $producto->id,
            'store_id' => $tienda->id,
            'quantity_in_stock' => '0.0000',
        ]);
    }

    foreach (['1' => 'JUAN DE LA VEGA', '2' => 'JOSE TORRES', '3' => 'ROBER CARLOS'] as $identificador => $nombre) {
        $cliente = Customer::create(['name' => $nombre, 'tax_id' => $identificador]);

        CustomerStore::create([
            'customer_id' => $cliente->id,
            'store_id' => $tienda->id,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    foreach (['1' => 'No Supplier', '2' => 'BAKUS'] as $identificador => $nombre) {
        $proveedor = Supplier::create(['name' => $nombre, 'tax_id' => $identificador]);

        SupplierStore::create([
            'supplier_id' => $proveedor->id,
            'store_id' => $tienda->id,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    $cuenta = BankAccount::create(['name' => 'Default Account']);

    BankAccountStore::create([
        'bank_account_id' => $cuenta->id,
        'store_id' => $tienda->id,
    ]);

    // Quien FIRMA: la firma es un hecho humano, y `certified_by` es una clave
    // foranea a `users`.
    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    return [
        'store_id' => (int) $tienda->id,
        'user_id' => (int) $firma->id,
        'csv' => $csv,
        'catalogue' => $catalogo,
    ];
}

/**
 * Los INTERRUPTORES del dia, como los exige el corte.
 */
function interruptores_del_dia(): void
{
    config([
        'fiscal.emission_enabled' => true,
        'sync.enabled' => false,
        'sync.legacy_adapter_enabled' => false,
        'print.lan_agent_enabled' => false,
    ]);
}

/**
 * EL DIA ENTERO, EN ORDEN, Y UN VEREDICTO: cuando todo esta, el corte puede
 * hacerse; y las cifras cargadas quedan CERTIFICADAS y APLICADAS.
 */
test('test_el_ensayo_del_corte_hace_el_dia_entero_y_dice_que_el_corte_puede_hacerse', function () {
    interruptores_del_dia();

    $escena = escena_del_ensayo();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--catalogue' => $escena['catalogue'],
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    // El VEREDICTO.
    expect($codigo)->toBe(0)
        ->and($salida)->toContain('el corte puede hacerse');

    // Y EL DIA ENTERO: los saldos estan CARGADOS...
    expect(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(11)
        // ...CERTIFICADOS (con su firma y su fecha)...
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])
            ->whereNotNull('certified_at')->whereNotNull('certified_by')->count())->toBe(11)
        // ...y APLICADOS: el lote de apertura del stock existe, el movimiento
        // de apertura del cliente existe, y el asiento de cada familia existe.
        ->and(DB::table('inventory_lots')->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')->count())->toBe(5)
        ->and(DB::table('customer_ledger_entries')->where('store_id', $escena['store_id'])
            ->where('type', 'opening')->count())->toBe(3)
        ->and(DB::table('ledger_entries')->where('store_id', $escena['store_id'])
            ->where('reference_type', 'opening_stock')->count())->toBe(1);

    @unlink($escena['csv']);
});

/**
 * EL DIA ES IDEMPOTENTE: se puede repetir sin duplicar nada.
 */
test('test_el_ensayo_del_corte_se_puede_repetir_sin_duplicar_nada', function () {
    interruptores_del_dia();

    $escena = escena_del_ensayo();

    $opciones = [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--catalogue' => $escena['catalogue'],
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ];

    $primero = Artisan::call('ops:cutover-dry-run', $opciones);
    $salida = Artisan::output();

    $segundo = Artisan::call('ops:cutover-dry-run', $opciones);
    $salidaDelSegundo = Artisan::output();

    expect($salidaDelSegundo)->toContain('el corte puede hacerse')
        ->and($primero)->toBe(0)
        ->and($segundo)->toBe(0)
        // Y NO HAY NADA DUPLICADO: ni un saldo mas, ni un lote mas, ni un
        // asiento mas.
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(11)
        ->and(DB::table('inventory_lots')->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')->count())->toBe(5)
        ->and(DB::table('customer_ledger_entries')->where('store_id', $escena['store_id'])
            ->where('type', 'opening')->count())->toBe(3)
        ->and(DB::table('ledger_entries')->where('store_id', $escena['store_id'])->count())->toBe(4);

    @unlink($escena['csv']);
});

/**
 * EL CORTE NO SE DA POR HECHO SIN SUS CONDICIONES: la emision fiscal apagada
 * es una condicion que el dia exige, y sin ella el veredicto NO es "el corte
 * puede hacerse".
 */
test('test_el_ensayo_avisa_cuando_los_interruptores_no_son_los_del_dia', function () {
    config([
        'fiscal.emission_enabled' => false,
        'sync.enabled' => true,
        'sync.legacy_adapter_enabled' => true,
        'print.lan_agent_enabled' => false,
    ]);

    $escena = escena_del_ensayo();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--catalogue' => $escena['catalogue'],
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        // Y NO dice que el corte puede hacerse.
        ->and($salida)->not->toContain('el corte puede hacerse')
        // Y DICE que falta, y QUE falta.
        ->and($salida)->toContain('falt')
        ->and($salida)->toContain('emision')
        ->and($salida)->toContain('sync');

    @unlink($escena['csv']);
});

/**
 * LOS QUE ESTAN ENCENDIDOS Y NO DEBERIAN: el sync del legacy y el del
 * adaptador encendidos son un aviso con nombre, y el del agente se avisa
 * tambien (segun toque).
 */
test('test_el_ensayo_avisa_de_los_interruptores_encendidos_que_no_deberian', function () {
    interruptores_del_dia();

    config([
        'sync.enabled' => true,
        'sync.legacy_adapter_enabled' => true,
        'print.lan_agent_enabled' => true,
    ]);

    $escena = escena_del_ensayo();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--catalogue' => $escena['catalogue'],
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('sync')
        ->and($salida)->toContain('adaptador')
        ->and($salida)->toContain('agente');

    @unlink($escena['csv']);
});

/**
 * SIN `--confirm` NO SE ESCRIBE NADA: el ensayo dice QUE va a hacer.
 */
test('test_el_ensayo_sin_confirm_no_escribe_nada', function () {
    interruptores_del_dia();

    $escena = escena_del_ensayo();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--catalogue' => $escena['catalogue'],
        '--by' => $escena['user_id'],
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('SIN --confirm')
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(0);

    @unlink($escena['csv']);
});

/**
 * CUANDO FALTA UNA CIFRA, EL VEREDICTO DICE QUE FALTA: un fichero con una
 * entidad que el v2 no conoce no se carga, y el ensayo lo dice.
 */
test('test_el_ensayo_dice_que_falta_cuando_una_cifra_no_se_puede_cargar', function () {
    interruptores_del_dia();

    $escena = escena_del_ensayo();

    // Un fichero con un cliente que el v2 NO conoce.
    file_put_contents($escena['csv'], "kind,entity_code,quantity,amount,as_of\n"
        ."customer_balance,NO-EXISTE,,-150.0000,2026-12-01\n");

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--catalogue' => $escena['catalogue'],
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->not->toContain('el corte puede hacerse')
        ->and($salida)->toContain('NO-EXISTE')
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(0);

    @unlink($escena['csv']);
});

/**
 * EL ENSAYO COMPRUEBA QUE EL CATALOGO ESTE CARGADO: sin productos, el stock
 * no tiene a quien colgar, y el dia del corte el POS tiene que vender. El
 * veredicto lo dice.
 */
test('test_el_ensayo_dice_que_falta_el_catalogo_cuando_no_esta_cargado', function () {
    interruptores_del_dia();

    $escena = escena_del_ensayo();

    // Una tienda SIN CATALOGO: los productos (y sus fichas) no existen.
    DB::table('products')->delete();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => $escena['csv'],
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->not->toContain('el corte puede hacerse')
        // Y DICE que falta el catalogo, y POR QUE.
        ->and($salida)->toContain('catalogo')
        ->and($salida)->toContain('no tiene a quien colgar');

    @unlink($escena['csv']);
});
