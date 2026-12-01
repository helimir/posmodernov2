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
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/**
 * F3-14-T — el CHECKLIST de los cuatro saldos que hay que certificar.
 *
 * EL MOTIVO: el corte con el legacy es un DIA, no un modo, y ese dia tiene que
 * ser MECANICO. La unica barrera que separa "arrancamos con cifras
 * defendibles" de "arrancamos con numeros inventados" es la CERTIFICACION de
 * los cuatro saldos de apertura, y esa certificacion la firma una persona:
 * la direccion financiera del cliente.
 *
 * Reglas que fija:
 *
 *  - el checklist se imprime POR TIENDA y POR FAMILIA (saldo de stock, saldo
 *    de cliente, saldo de proveedor y saldo de caja), con la CANTIDAD, el
 *    NOMBRE de la entidad, la FECHA del saldo (`as_of`), el IMPORTE y el
 *    ESTADO de la certificacion (QUIEN y CUANDO);
 *  - el checklist NOMBRA tambien el saldo que AUN NO ESTA CARGADO: un
 *    checklist que esconde el saldo que falta es un checklist que miente, y el
 *    dia del corte no puede haber una mentira;
 *  - sale con codigo distinto de cero mientras algo no este certificado: los
 *    comprobantes son el codigo de salida, igual que en el comando que
 *    bloquea el arranque;
 *  - la salida `--json` es la EVIDENCIA del corte: se adjunta al acta y dice,
 *    por tienda y por familia, lo mismo que la salida de texto;
 *  - el checklist y el arranque operativo ven la MISMA verdad: los dos leen
 *    los MISMOS requisitos, y no dos copias de ellos.
 *
 * LA SALIDA SE LEE CON `Artisan::call` Y `Artisan::output`: el checklist es
 * UN PAPEL con una linea por saldo, y una linea puede traer varias cosas
 * ("la entidad, el importe, la fecha y quien certifico"). La comprobacion por
 * linea de `expectsOutputToContain` no serviria aqui.
 */
test('test_el_checklist_muestra_los_cuatro_saldos_por_tienda_y_por_familia', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $cliente = Customer::create(['name' => 'Ana Pérez']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'balance' => '150.0000',
    ]);

    $proveedor = Supplier::create(['name' => 'Distribuidora del Centro']);
    SupplierStore::create([
        'supplier_id' => $proveedor->id,
        'store_id' => $tienda->id,
        'due' => '40.0000',
    ]);

    $cuenta = BankAccount::create(['name' => 'Cuenta corriente principal']);
    BankAccountStore::create([
        'bank_account_id' => $cuenta->id,
        'store_id' => $tienda->id,
    ]);

    // Los CUATRO saldos, CARGADOS pero SIN certificar: es el estado en el que
    // el corte se queda a medio camino.
    $cargado = [
        'store_id' => $tienda->id,
        'as_of' => '2026-11-01',
    ];

    OpeningBalance::create(array_merge($cargado, [
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
    ]));
    OpeningBalance::create(array_merge($cargado, [
        'kind' => 'customer_balance',
        'customer_id' => $cliente->id,
        'amount' => '150.0000',
    ]));
    OpeningBalance::create(array_merge($cargado, [
        'kind' => 'supplier_balance',
        'supplier_id' => $proveedor->id,
        'amount' => '40.0000',
    ]));
    OpeningBalance::create(array_merge($cargado, [
        'kind' => 'cash',
        'bank_account_id' => $cuenta->id,
        'amount' => '0.0000',
    ]));

    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        // La TIENDA, con su nombre.
        ->and($salida)->toContain('Tienda #'.$tienda->id.': Sucursal Centro')
        // Las CUATRO familias, con su cantidad y su estado.
        ->and($salida)->toContain('SALDO DE STOCK: 1 saldo (certificados: 0, pendientes: 1, sin cargar: 0)')
        ->and($salida)->toContain('SALDO DE CLIENTE: 1 saldo (certificados: 0, pendientes: 1, sin cargar: 0)')
        ->and($salida)->toContain('SALDO DE PROVEEDOR: 1 saldo (certificados: 0, pendientes: 1, sin cargar: 0)')
        ->and($salida)->toContain('SALDO DE CAJA: 1 saldo (certificados: 0, pendientes: 1, sin cargar: 0)')
        // Y el NOMBRE de la entidad, con su importe y su fecha.
        ->and($salida)->toContain('Producto: Café molido | Cantidad: 12.0000 | Valor: 12.0000 | Fecha del saldo: 2026-11-01 | PENDIENTE DE CERTIFICAR')
        ->and($salida)->toContain('Cliente: Ana Pérez | Importe: 150.0000 | Fecha del saldo: 2026-11-01 | PENDIENTE DE CERTIFICAR')
        ->and($salida)->toContain('Proveedor: Distribuidora del Centro | Importe: 40.0000 | Fecha del saldo: 2026-11-01 | PENDIENTE DE CERTIFICAR')
        ->and($salida)->toContain('Cuenta bancaria: Cuenta corriente principal | Importe: 0.0000 | Fecha del saldo: 2026-11-01 | PENDIENTE DE CERTIFICAR')
        // Y el veredicto.
        ->and($salida)->toContain('Saldos: 4 | Certificados: 0 | Pendientes: 4 | Sin cargar: 0');
});

test('test_el_checklist_dice_quien_certifico_cada_saldo_y_cuando', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-11-01',
        'certified_at' => '2026-11-30 12:00:00',
        'certified_by' => $responsable->id,
    ]);

    // El instante de la certificacion, leido como lo lee la aplicacion.
    $certificacion = OpeningBalance::query()->firstOrFail()->certified_at;

    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        // QUIEN certifico, y CUANDO.
        ->and($salida)->toContain('Certificado por: Rosa Medina el '.$certificacion->format('Y-m-d H:i'))
        ->and($salida)->toContain('Saldos: 1 | Certificados: 1 | Pendientes: 0 | Sin cargar: 0');
});

test('test_el_checklist_sale_con_codigo_distinto_de_cero_si_hay_un_saldo_sin_certificar', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    // El saldo CARGADO pero SIN certificar: el corte se queda a medio camino.
    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-11-01',
    ]);

    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('PENDIENTE DE CERTIFICAR')
        ->and($salida)->toContain('Hay saldos sin certificar: el corte con el legacy NO puede hacerse.');

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    OpeningBalance::query()
        ->where('kind', 'stock')
        ->update([
            'certified_at' => '2026-11-30 12:00:00',
            'certified_by' => $responsable->id,
        ]);

    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    // Y con la certificacion, el corte puede hacerse.
    expect($codigo)->toBe(0)
        ->and($salida)->toContain('Saldos: 1 | Certificados: 1 | Pendientes: 0 | Sin cargar: 0')
        ->and($salida)->toContain('Todos los saldos estan certificados: el corte con el legacy puede hacerse.');
});

test('test_el_checklist_nombra_el_saldo_que_aun_no_esta_cargado', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    // NO hay fila de saldo de apertura: el saldo AUN NO ESTA CARGADO.
    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        // Y el checklist lo NOMBRA, en vez de callarse.
        ->and($salida)->toContain('Producto: Café molido | SIN SALDO CARGADO')
        ->and($salida)->toContain('Saldos: 1 | Certificados: 0 | Pendientes: 0 | Sin cargar: 1');
});

test('test_el_checklist_nombra_el_saldo_cargado_que_el_estado_operativo_no_pide', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    // El v2 arranca EN CERO: el producto no tiene existencias todavia.
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '0.0000',
    ]);

    // PERO el saldo de apertura esta CARGADO (lo trajo el legacy), y un saldo
    // cargado y sin firmar es un saldo que HAY que firmar: si el checklist no
    // lo nombrara, el corte pasaria sin que nadie lo mirara.
    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-12-01',
    ]);

    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('Producto: Café molido | Cantidad: 12.0000 | Valor: 12.0000 | Fecha del saldo: 2026-12-01 | PENDIENTE DE CERTIFICAR')
        ->and($salida)->toContain('Saldos: 1 | Certificados: 0 | Pendientes: 1 | Sin cargar: 0');
});

test('test_el_checklist_en_json_es_la_evidencia_del_corte', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-11-01',
        'certified_at' => '2026-11-30 12:00:00',
        'certified_by' => $responsable->id,
    ]);

    $certificacion = OpeningBalance::query()->firstOrFail()->certified_at;

    $codigo = Artisan::call('ops:opening-balances-checklist', ['--json' => true]);
    $salida = Artisan::output();

    // La salida es UN JSON, y no una mezcla de JSON con texto: la evidencia se
    // adjunta tal cual.
    $evidencia = json_decode($salida, true);

    expect($codigo)->toBe(0)
        ->and($evidencia)->toBeArray('La salida --json no es un JSON legible.')
        ->and($evidencia['certified'])->toBeTrue()
        ->and($evidencia['summary'])->toMatchArray([
            'stores' => 1,
            'balances' => 1,
            'certified' => 1,
            'pending' => 0,
            'missing' => 0,
        ])
        ->and($evidencia['stores'][0]['name'])->toBe('Sucursal Centro');

    // Las CUATRO familias, aunque no tengan saldos.
    $familias = array_column($evidencia['stores'][0]['families'], 'kind');

    expect($familias)->toBe(['stock', 'customer_balance', 'supplier_balance', 'cash']);

    // Y el saldo, con su estado de certificacion.
    $saldo = $evidencia['stores'][0]['families'][0]['balances'][0];

    expect($saldo)->toMatchArray([
        'entity_type' => 'product',
        'entity_name' => 'Café molido',
        'amount' => '12.0000',
        'as_of' => '2026-11-01',
        'certified_by' => 'Rosa Medina',
        'status' => 'certified',
    ])
        ->and($saldo['certified_at'])->toBe($certificacion->toIso8601String());
});

test('test_el_checklist_y_el_arranque_operativo_ven_de_la_misma_verdad', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $cliente = Customer::create(['name' => 'Ana Pérez']);
    CustomerStore::create([
        'customer_id' => $cliente->id,
        'store_id' => $tienda->id,
        'due' => '25.0000',
    ]);

    // El ARRANQUE OPERATIVO bloquea y NOMBRA lo que falta.
    $this->artisan('ops:check-opening-balances')
        ->assertExitCode(1)
        ->expectsOutputToContain('[saldo de stock] Tienda: Sucursal Centro | Producto: Café molido')
        ->expectsOutputToContain('[saldo de cliente] Tienda: Sucursal Centro | Cliente: Ana Pérez');

    // Y el CHECKLIST dice LO MISMO: los dos comandos leen los MISMOS
    // requisitos. Si dijeran cosas distintas, el dia del corte seria una
    // discusion.
    $codigo = Artisan::call('ops:opening-balances-checklist');
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('Producto: Café molido')
        ->and($salida)->toContain('Cliente: Ana Pérez');
});
