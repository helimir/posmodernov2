<?php

use App\Models\Customer;
use App\Models\CustomerStore;
use App\Models\OpeningBalance;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccountCatalogue;

/**
 * F3-35-T — la linea neta de una familia va CON SU SIGNO, y una familia con
 * credito a favor NO es un desfase.
 *
 * EL DEFECTO que este test fija (destapado por el ENSAYO del corte entero):
 * la linea neta de la familia se comparaba contra el libro con DOS
 * convenciones distintas. El libro dice lo que la cuenta de la familia tiene
 * DEBE menos HABER (CON SU SIGNO), y la familia se comparaba contra una cifra
 * a la que le habian invertido el signo. Las dos cabeceras de las clases
 * (`OpeningBalanceFamilies` y `OpeningBalanceEntries`) dicen lo mismo: "la
 * linea neta de la familia, CON su signo". La implementacion no lo hacia.
 *
 * Y POR QUE DUELE JUSTO EN EL CORTE CON EL LEGACY: el legacy guarda el credito
 * del cliente y su deuda en DOS columnas SIN SIGNO, y el v2 guarda UNA cantidad
 * con signo. Un cliente con credito (lo NORMAL en un comercio: el cliente debe
 * menos de lo que ha pagado) se carga NEGATIVO. Y una cuenta de caja en
 * descubierto tambien. Asi que la familia de los clientes y la de la caja
 * tienen la linea neta NEGATIVA, y la comparacion fallaba SIEMPRE: el
 * aplicador decia "DESFIASADO" y el corrector escribia una correccion que no
 * hacia falta. El dia del corte se podia ensayar una vez, y la segunda vez
 * mentia.
 *
 * Reglas que fija:
 *
 *  - la linea neta de la familia lleva SU SIGNO (positivo = lo que la tienda
 *    tiene a favor del otro), y el libro tambien: los dos se comparan en la
 *    misma convencion;
 *  - el ASIENTO se escribe con el VALOR ABSOLUTO de la linea neta (el libro no
 *    admite lineas de importe negativo: el signo va en el DEBE y en el HABER);
 *  - y una familia con la linea neta negativa NO es un desfase: el asiento ya
 *    escrito esta CUADRADO con ella.
 */
test('test_el_credito_a_favor_del_cliente_no_es_un_desfase_de_la_familia', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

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

    $cliente = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-001']);

    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '0.0000',
        'due' => '0.0000',
        'status' => 'active',
        'sort_order' => 0,
    ]);

    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    // El credito A FAVOR del cliente: NEGATIVO (positivo = el cliente debe).
    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'customer_balance',
        'customer_id' => $cliente->id,
        'amount' => '-150.0000',
        'as_of' => '2026-12-01',
        'certified_at' => '2026-12-01 06:17:00',
        'certified_by' => $firma->id,
    ]);

    $primero = Artisan::call('ops:apply-opening-balances', [
        '--store' => $tienda->id,
        '--confirm' => true,
    ]);

    // Y LA SEGUNDA VEZ: el asiento ya esta escrito, y el comparador lo mira.
    $segundo = Artisan::call('ops:apply-opening-balances', [
        '--store' => $tienda->id,
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($primero)->toBe(0)
        ->and($segundo)->toBe(0)
        // Y NO dice que hay un desfase: el asiento esta cuadrado con la linea
        // neta de la familia.
        ->and($salida)->not->toContain('DESFIASADO');

    // Y el ASIENTE se escribio con el VALOR ABSOLUTO (el libro no admite lineas
    // de importe negativo: el signo va en el DEBE y en el HABER).
    $asiento = DB::table('ledger_entries')
        ->where('store_id', $tienda->id)
        ->where('reference_type', 'opening_customer_balance')
        ->first();

    expect($asiento)->not->toBeNull()
        ->and((string) $asiento->amount)->toBe('150.0000');

    $lineas = DB::table('ledger_lines')
        ->where('ledger_entry_id', $asiento->id)
        ->orderBy('id')
        ->get();

    $cartera = $lineas->firstWhere('account_code', '1200000');
    $capital = $lineas->firstWhere('account_code', '3100000');

    expect($cartera)->not->toBeNull()
        // El credito A FAVOR del cliente es un HABER de la cartera: lo que la
        // tienda le debe.
        ->and((string) $cartera->credit)->toBe('150.0000')
        ->and((string) $cartera->debit)->toBe('0.0000')
        ->and($capital)->not->toBeNull()
        ->and((string) $capital->debit)->toBe('150.0000')
        ->and((string) $capital->credit)->toBe('0.0000');
});
