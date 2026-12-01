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

/**
 * F3-14-T — los saldos de apertura se CARGAN de un fichero, no a mano.
 *
 * EL MOTIVO: la familia de stock escala con el catalogo (cientos de
 * productos), y el dia del corte no puede depender de que alguien escriba un
 * `tinker` por producto. El fichero sale del legacy (que es donde estan las
 * cifras) y entra en el v2 con una sola operacion.
 *
 * Reglas que fija:
 *
 *  - el fichero es un CSV con `kind,entity_code,quantity,amount,as_of`: el
 *    codigo de la entidad (el del producto, el identificativo fiscal del
 *    cliente o del proveedor, y el nombre de la cuenta bancaria), la
 *    CANTIDAD (solo del stock), el importe como texto decimal (CON su signo)
 *    y la fecha del saldo;
 *  - la CANTIDAD es del STOCK y de nadie mas: el `amount` de las otras tres
 *    familias es dinero, y una cantidad no es dinero. La cifra certificada del
 *    stock son DOS numeros: la cantidad (del CONTADOR del legacy) y el VALOR
 *    (que el legacy NO tiene: lo certifica la direccion financiera del
 *    cliente);
 *  - se valida que la entidad EXISTE, que el `kind` corresponde a esa entidad,
 *    que el importe es un decimal valido, que la fecha es valida y que el
 *    saldo no duplica uno ya cargado;
 *  - la importacion es ATOMICA: un error en una linea no deja la mitad
 *    importada, o entra todo el fichero o no entra nada;
 *  - un saldo ya cargado se SALTA (no se pisa): el indice unico parcial lo
 *    prohibe, y pisar una firma ajena no es una decision que tome un comando.
 */
test('test_la_importacion_carga_los_saldos_del_fichero', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $cliente = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-001']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '150.0000',
    ]);

    $proveedor = Supplier::create(['name' => 'Distribuidora del Centro', 'tax_id' => 'SUP-001']);
    SupplierStore::create([
        'supplier_id' => $proveedor->id,
        'store_id' => $tienda->id,
        'balance' => '40.0000',
    ]);

    $cuenta = BankAccount::create(['name' => 'Cuenta corriente principal']);
    BankAccountStore::create([
        'bank_account_id' => $cuenta->id,
        'store_id' => $tienda->id,
    ]);

    $fichero = <<<'CSV'
    kind,entity_code,quantity,amount,as_of
    stock,CAFE-001,12.0000,30.0000,2026-12-01
    customer_balance,VEN-001,,-150.0000,2026-12-01
    supplier_balance,SUP-001,,40.0000,2026-12-01
    cash,Cuenta corriente principal,,2500.0000,2026-12-01
    CSV;

    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('Importados: 4')
        // Los CUATRO saldos, con su entidad y su importe.
        ->and($salida)->toContain('Café molido')
        ->and($salida)->toContain('Ana Pérez')
        ->and($salida)->toContain('Distribuidora del Centro')
        ->and($salida)->toContain('Cuenta corriente principal');

    $saldos = OpeningBalance::query()->orderBy('kind')->get();

    expect($saldos)->toHaveCount(4)
        ->and($saldos->pluck('kind')->all())->toBe(['cash', 'customer_balance', 'stock', 'supplier_balance'])
        // Y los importes son los del fichero, CON SU SIGNO.
        ->and($saldos->firstWhere('kind', 'customer_balance')->amount)->toBe('-150.0000')
        ->and($saldos->firstWhere('kind', 'cash')->amount)->toBe('2500.0000')
        // Y la fecha del saldo es la del fichero.
        ->and($saldos->firstWhere('kind', 'stock')->as_of->format('Y-m-d'))->toBe('2026-12-01');

    @unlink($ruta);
});

/**
 * LA CIFRA DEL STOCK SON DOS NUMEROS: la cantidad (del contador) y el valor
 * (que certifica el cliente).
 */
test('test_la_importacion_carga_la_cantidad_y_el_valor_del_stock', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\nstock,CAFE-001,12.0000,30.0000,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);

    expect($codigo)->toBe(0);

    $saldo = OpeningBalance::query()->firstWhere('kind', 'stock');

    // La CANTIDAD es la del contador y el VALOR es el certificado.
    expect((string) $saldo->quantity)->toBe('12.0000')
        ->and((string) $saldo->amount)->toBe('30.0000');

    @unlink($ruta);
});

/**
 * EL STOCK EXIGE SU CANTIDAD: un saldo de stock sin cantidad son las cuatro
 * columnas viejas, y el fichero se rechaza entero.
 */
test('test_la_importacion_rechaza_un_stock_sin_cantidad', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\nstock,CAFE-001,,30.0000,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('cantidad')
        ->and(OpeningBalance::query()->count())->toBe(0);

    @unlink($ruta);
});

/**
 * LA CANTIDAD ES DEL STOCK Y DE NADIE MAS: en las otras tres familias el
 * `amount` es dinero, y una cantidad no es dinero.
 */
test('test_la_importacion_rechaza_una_cantidad_en_una_familia_que_no_es_stock', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $cliente = Customer::create(['name' => 'Ana Pérez', 'tax_id' => 'VEN-001']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '150.0000',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\ncustomer_balance,VEN-001,3.0000,-150.0000,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('cantidad')
        ->and(OpeningBalance::query()->count())->toBe(0);

    @unlink($ruta);
});

test('test_la_importacion_rechaza_una_entidad_que_no_existe_y_no_importa_nada', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\nstock,CAFE-001,12.0000,30.0000,2026-12-01\nstock,NO-EXISTE,3.0000,9.0000,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    // La entidad que no existe es un ERROR, no un salto: y el fichero entero
    // se rechaza.
    expect($codigo)->toBe(1)
        ->and($salida)->toContain('NO-EXISTE')
        ->and($salida)->toContain('no existe')
        // NADA importado: ni la primera linea, que estaba bien.
        ->and(OpeningBalance::query()->count())->toBe(0);

    @unlink($ruta);
});

test('test_la_importacion_rechaza_un_importe_que_no_es_un_decimal_y_no_importa_nada', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\nstock,CAFE-001,12.0000,doce,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('decimal')
        ->and(OpeningBalance::query()->count())->toBe(0);

    @unlink($ruta);
});

test('test_la_importacion_no_duplica_un_saldo_ya_cargado_y_lo_dice', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '30.0000',
        'as_of' => '2026-12-01',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\nstock,CAFE-001,99.0000,990.0000,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    // El duplicado se SALTA y se dice: pero el saldo que ya estaba NO se
    // pisa. Una firma (o una cifra firmada) ajena no se pisa.
    expect($codigo)->toBe(0)
        ->and($salida)->toContain('Saltados: 1')
        ->and($salida)->toContain('ya hay un saldo cargado')
        ->and(OpeningBalance::query()->count())->toBe(1)
        ->and((string) OpeningBalance::query()->first()->amount)->toBe('30.0000');

    @unlink($ruta);
});

test('test_la_importacion_rechaza_un_saldo_de_una_entidad_que_no_esta_en_la_tienda', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $otra = Store::create(['name' => 'Sucursal Norte']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    // El producto tiene ficha en la OTRA tienda, no en esta.
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $otra->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $fichero = "kind,entity_code,quantity,amount,as_of\nstock,CAFE-001,12.0000,30.0000,2026-12-01\n";
    $ruta = tempnam(sys_get_temp_dir(), 'saldos');
    file_put_contents($ruta, $fichero);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => $ruta,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('no tiene ficha en la tienda')
        ->and(OpeningBalance::query()->count())->toBe(0);

    @unlink($ruta);
});

test('test_la_importacion_rechaza_un_fichero_que_no_existe', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $codigo = Artisan::call('ops:import-opening-balances', [
        '--store' => $tienda->id,
        '--file' => sys_get_temp_dir().'/no-existe-este-fichero.csv',
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('no existe');
});
