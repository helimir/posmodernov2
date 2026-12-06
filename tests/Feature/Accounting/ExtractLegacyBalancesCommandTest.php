<?php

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
use Illuminate\Support\Facades\Artisan;
use Tests\Fixtures\LegacyFixture;

/**
 * F3-35-T — las cifras del legacy se SACAN CON UN SCRIPT, y el fichero que
 * sale es el que el import del v2 se come.
 *
 * EL DEFECTO QUE ESTA UNIDAD CIERRA: la guia del corte dice DE DONDE sale cada
 * cifra (§4.4), pero no hay con que sacarlas: cada quien las sacaba a mano, de
 * una pantalla o de un `tinker`. Y el dia del corte las teclea. Un dia que
 * depende de que alguien escriba cifras a mano no es un dia MECANICO, y una
 * cifra copiada a mano es una cifra que nadie ha contrasted.
 *
 * Reglas que fija:
 *
 *  - la EXTRACCION consulta al legacy las CUATRO familias (stock, clientes,
 *    proveedores y cuentas bancarias) con las consultas EXACTAS de la guia;
 *  - la salida es el CSV que el import del v2 espera (`kind,entity_code,
 *    quantity,amount,as_of`), y no otro;
 *  - el `entity_code` es el CODIGO que el v2 entiende: el del producto, el
 *    IDENTIFICATIVO del cliente y del proveedor, y el nombre de la cuenta
 *    bancaria. Y NO es el id de la fila del legacy;
 *  - el VALOR del cliente es `due - balance` (el signo se INVIERTE: el legacy
 *    guarda las dos columnas SIN SIGNO y el v2 guarda UNA cantidad con signo,
 *    donde positivo es que el cliente DEBE);
 *  - el valor del PROVEEDOR es `max(0, balance)`: una deuda no es negativa;
 *  - el saldo de la CUENTA BANCARIA es `(deposit + transfer_from_other) -
 *    (withdraw + transfer_to_other)`, que es como lo deriva el legacy;
 *  - la CANTIDAD del stock sale del CONTADOR del legacy TAL CUAL (es un
 *    contador que puede descuadrar, y el que lo certifica es la direccion
 *    financiera del cliente, no este script);
 *  - el VALOR del stock NO lo tiene el legacy: lo certifica la direccion
 *    financiera del cliente, asi que sin el fichero de valores el fichero de
 *    saldos NO esta listo para cargar.
 */

/**
 * El FICHERO de VALORES del stock: lo que certifica la direccion financiera
 * del cliente (el legacy no guarda el valor del inventario).
 */
function valores_del_stock_de_prueba(): string
{
    return "code,value\n"
        ."84719278,1234.5000\n"
        ."93376297,1500.0000\n"
        ."63168163,300.0000\n"
        ."54738453,1000.0000\n"
        ."931240157,2500.0000\n";
}

/**
 * Un FICHERO temporal que NO existe todavia (para que el comando lo cree).
 */
function ruta_nueva(string $prefijo): string
{
    return sys_get_temp_dir().'/'.$prefijo.'-'.bin2hex(random_bytes(6)).'.csv';
}

/**
 * Las LINEAS del fichero de saldos, sin la cabecera.
 *
 * @return list<string>
 */
function lineas_del_fichero(string $ruta): array
{
    $lineas = array_map('trim', file($ruta, FILE_IGNORE_NEW_LINES) ?: []);

    return array_values(array_filter($lineas, static fn (string $linea): bool => $linea !== ''));
}

/**
 * LA EXTRACCION SACA LAS CUATRO FAMILIAS, y el fichero que sale es el que el
 * import del v2 espera: el mismo esquema, el mismo signo y las mismas cifras.
 */
test('test_la_extraccion_saca_las_cuatro_familias_al_csv_que_el_import_acepta', function () {
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $csv = ruta_nueva('cifras');
    $valores = ruta_nueva('valores');

    file_put_contents($valores, valores_del_stock_de_prueba());

    $codigo = Artisan::call('ops:extract-legacy-balances', [
        '--store' => 1,
        '--out' => $csv,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
    ]);

    expect($codigo)->toBe(0);

    $lineas = lineas_del_fichero($csv);

    // 1. La CABECERA es la del import: el fichero que sale es el que el import
    //    se come, con sus CINCO columnas.
    expect($lineas[0])->toBe('kind,entity_code,quantity,amount,as_of');

    $cuerpo = array_slice($lineas, 1);

    // 2. El STOCK: la CANTIDAD es la del CONTADOR del legacy, tal cual, y el
    //    VALOR es el que certifica la direccion financiera del cliente.
    expect($cuerpo)->toContain('stock,84719278,89.0000,1234.5000,2026-12-01')
        ->and($cuerpo)->toContain('stock,931240157,55.0000,2500.0000,2026-12-01');

    // 3. El CLIENTE: el valor es `due - balance` con el signo INVERTIDO. El
    //    legacy con `balance = 697` y `due = 0` se carga como -697 (un credito
    //    a favor del cliente), y el que debe 0.2250 con 492.5000 de credito se
    //    carga como -492.2750.
    expect($cuerpo)->toContain('customer_balance,1,,-697.0000,2026-12-01')
        ->and($cuerpo)->toContain('customer_balance,2,,-5000.0000,2026-12-01')
        ->and($cuerpo)->toContain('customer_balance,3,,-492.2750,2026-12-01');

    // 4. El PROVEEDOR: `max(0, balance)`. El que debe 40 se carga con 40, y el
    //    que tiene un ANTICIPO de 25 (un saldo negativo) se carga con CERO: el
    //    v2 no representa el anticipo, y una deuda no es negativa.
    expect($cuerpo)->toContain('supplier_balance,2,,40.0000,2026-12-01')
        ->and($cuerpo)->toContain('supplier_balance,1,,0.0000,2026-12-01');

    // 5. La CAJA: `(deposit + transfer_from_other) - (withdraw +
    //    transfer_to_other)`, que es como lo deriva el legacy.
    expect($cuerpo)->toContain('cash,Default Account,,-210372.7460,2026-12-01');

    // 6. Y EL CODIGO QUE VIAJA ES EL DE LA ENTIDAD, no el id de la fila del
    //    legacy: el cliente 1 esta en la fila 901 de `customer_to_store`, y el
    //    fichero lleva `1`, no `901`.
    expect($cuerpo)->not->toContain('customer_balance,901,,-697.0000,2026-12-01');

    @unlink($csv);
    @unlink($valores);
});

/**
 * EL VALOR DEL STOCK NO LO TIENE EL LEGACY: lo certify la direccion
 * financiera del cliente. Sin el fichero de valores, el fichero de saldos NO
 * esta listo para cargar, y el comando lo dice con NOMBRE.
 */
test('test_sin_los_valores_certificados_el_stock_no_sale_y_el_comando_lo_dice', function () {
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $csv = ruta_nueva('cifras');

    $codigo = Artisan::call('ops:extract-legacy-balances', [
        '--store' => 1,
        '--out' => $csv,
        '--as-of' => '2026-12-01',
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        // Y DICE que falta el valor, y DE QUE producto.
        ->and($salida)->toContain('84719278')
        ->and($salida)->toContain('valor');

    // Y el fichero que sale NO se puede cargar: el importe del stock va
    // VACIO, y el import rechaza un importe vacio (el fichero entero).
    $lineas = lineas_del_fichero($csv);

    expect($lineas)->toContain('stock,84719278,89.0000,,2026-12-01')
        // Y las tres familias de dinero SI salen: el legacy las tiene.
        ->and($lineas)->toContain('customer_balance,1,,-697.0000,2026-12-01');

    @unlink($csv);
});

/**
 * EL CSV DE LA EXTRACCION ES EL QUE EL IMPORT ACEPTA: la prueba de ida y
 * vuelta. Se extrae del legacy, se carga en el v2, y las cifras que entran son
 * las que salen del legacy.
 */
test('test_el_csv_de_la_extraccion_es_el_que_el_import_acepta', function () {
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $csv = ruta_nueva('cifras');
    $valores = ruta_nueva('valores');

    file_put_contents($valores, valores_del_stock_de_prueba());

    Artisan::call('ops:extract-legacy-balances', [
        '--store' => 1,
        '--out' => $csv,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
    ]);

    // El CATALOGO del v2: las mismas entidades, con los codigos que el legacy
    // travel (el del producto, el identificativo del cliente y del proveedor, y
    // el nombre de la cuenta).
    $tienda = Store::create(['name' => 'Sucursal Centro']);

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

    // Y LA IDA Y VUELTA: el import se come el fichero.
    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $csv,
    ]);
    $salida = Artisan::output();

    // 5 productos + 3 clientes + 2 proveedores + 1 cuenta = 11 saldos.
    expect($salida)->toContain('Importados: 11')
        ->and($codigo)->toBe(0);

    $saldos = OpeningBalance::query()->orderBy('kind')->get();

    // Y LAS CIFRAS ENTRADAS son las que SALEN del legacy: se miran una por
    // una, por su entidad, para que no dependa del orden.
    $saldoDeStock = OpeningBalance::query()
        ->where('kind', 'stock')
        ->where('product_id', Product::query()->where('code', '84719278')->value('id'))
        ->first();

    $saldoDeCliente = OpeningBalance::query()
        ->where('kind', 'customer_balance')
        ->where('customer_id', Customer::query()->where('tax_id', '1')->value('id'))
        ->first();

    $saldoDeProveedor = OpeningBalance::query()
        ->where('kind', 'supplier_balance')
        ->where('supplier_id', Supplier::query()->where('tax_id', '2')->value('id'))
        ->first();

    $saldoDeCaja = OpeningBalance::query()->where('kind', 'cash')->first();

    expect($saldos)->toHaveCount(11)
        // El STOCK: la cantidad del contador del legacy y el valor certificado.
        ->and((string) $saldoDeStock->quantity)->toBe('89.0000')
        ->and((string) $saldoDeStock->amount)->toBe('1234.5000')
        // El CLIENTE: `due - balance`, con el signo invertido.
        ->and((string) $saldoDeCliente->amount)->toBe('-697.0000')
        // El PROVEEDOR: `max(0, balance)`.
        ->and((string) $saldoDeProveedor->amount)->toBe('40.0000')
        // Y LA CAJA: los cuatro contadores del legacy.
        ->and((string) $saldoDeCaja->amount)->toBe('-210372.7460');

    @unlink($csv);
    @unlink($valores);
});
