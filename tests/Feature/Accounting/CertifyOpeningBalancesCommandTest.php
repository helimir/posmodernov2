<?php

use App\Models\BankAccount;
use App\Models\BankAccountStore;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/**
 * F3-14-T — la FIRMA de los saldos es un COMANDO, no un `tinker` por saldo.
 *
 * EL MOTIVO: con doce saldos son doce bloques de codigo escritos a mano el
 * dia del corte, y el dia del corte tiene que ser MECANICO. La firma es un
 * acto humano (la certificacion es de la direccion financiera del cliente),
 * pero el ACTO de escribir esa firma es de la aplicacion.
 *
 * Reglas que fija:
 *
 *  - la firma necesita la TIENDA y QUIEN FIRMA: sin las dos, el comando no
 *    escribe nada y dice cual de las dos falta;
 *  - `--confirm` es OBLIGATORIO para escribir: sin el, el comando dice QUE va
 *    a certificar y no escribe nada. Una firma no se da por accidente;
 *  - se certifican SOLO los saldos PENDIENTES: nunca uno `missing` (un saldo
 *    que no esta cargado no se certifica: certificarlo seria certificar un
 *    cero, que es justo las dos verdades que el corte evita);
 *  - un saldo YA certificado no se vuelve a firmar: la firma es de una
 *    persona, y otra persona no la pisa;
 *  - el codigo de salida es el VEREDICTO de la tienda: cero cuando a esa
 *    tienda no le queda ningun pendiente.
 */
test('test_la_certificacion_exige_la_tienda_y_quien_firma', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    // Sin la TIENDA: no hay a quien certificar.
    $codigo = Artisan::call('ops:certify-opening-balances', ['--by' => $responsable->id]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('necesita la TIENDA');

    // Sin QUIEN FIRMA: no hay quien firme.
    $codigo = Artisan::call('ops:certify-opening-balances', ['--store' => $tienda->id]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('necesita QUIEN FIRMA')
        ->and(OpeningBalance::query()->count())->toBe(0);
});

test('test_la_certificacion_dice_que_no_encuentra_al_usuario_que_firma', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);

    // El usuario 9999 no existe: la firma necesita a una persona CON usuario
    // en el v2, porque `certified_by` es una clave foranea a `users`.
    $codigo = Artisan::call('ops:certify-opening-balances', [
        '--store' => $tienda->id,
        '--by' => 9999,
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('9999')
        ->and($salida)->toContain('no existe');
});

test('test_la_certificacion_sin_confirm_dice_que_va_a_certificar_y_no_escribe_nada', function () {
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
        'amount' => '12.0000',
        'as_of' => '2026-12-01',
    ]);

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    // SIN `--confirm`: el comando DICE lo que va a hacer y no escribe.
    $codigo = Artisan::call('ops:certify-opening-balances', [
        '--store' => $tienda->id,
        '--by' => $responsable->id,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('PENDIENTES que se van a certificar')
        ->and($salida)->toContain('Café molido')
        ->and($salida)->toContain('no se ha escrito NADA')
        // Y NADA escrito: la firma sigue sin estar.
        ->and(OpeningBalance::query()->whereNull('certified_at')->count())->toBe(1)
        ->and(OpeningBalance::query()->whereNull('certified_by')->count())->toBe(1);
});

test('test_la_certificacion_firma_los_saldos_pendientes_de_la_tienda', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    $cuenta = BankAccount::create(['name' => 'Cuenta corriente principal']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    BankAccountStore::create([
        'bank_account_id' => $cuenta->id,
        'store_id' => $tienda->id,
    ]);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-12-01',
    ]);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'cash',
        'bank_account_id' => $cuenta->id,
        'amount' => '2500.0000',
        'as_of' => '2026-12-01',
    ]);

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    $codigo = Artisan::call('ops:certify-opening-balances', [
        '--store' => $tienda->id,
        '--by' => $responsable->id,
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('CERTIFICADOS')
        ->and($salida)->toContain('Rosa Medina');

    // Los DOS quedan firmados, con fecha y con responsable nominal.
    $pendientes = OpeningBalance::query()->whereNull('certified_at')->count();

    expect($pendientes)->toBe(0)
        ->and(OpeningBalance::query()->whereNull('certified_by')->count())->toBe(0)
        ->and(OpeningBalance::query()->where('certified_by', $responsable->id)->count())->toBe(2);
});

test('test_la_certificacion_nunca_firma_un_saldo_que_no_esta_cargado', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    // El producto tiene existencias, pero NO hay saldo de apertura cargado.
    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    $codigo = Artisan::call('ops:certify-opening-balances', [
        '--store' => $tienda->id,
        '--by' => $responsable->id,
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    // El saldo que NO esta cargado se nombra, pero no se firma: certificar un
    // saldo inexistente seria certificar un cero.
    expect($codigo)->toBe(1)
        ->and($salida)->toContain('sin cargar')
        ->and($salida)->toContain('Café molido')
        ->and(OpeningBalance::query()->count())->toBe(0);
});

test('test_la_certificacion_no_vuelve_a_firmar_un_saldo_ya_certificado', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    $primera = User::factory()->create(['name' => 'Rosa Medina']);
    $segunda = User::factory()->create(['name' => 'Luis Gómez']);

    $saldo = OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-12-01',
        'certified_at' => '2026-11-30 12:00:00',
        'certified_by' => $primera->id,
    ]);

    $firmaOriginal = $saldo->certified_at;

    $codigo = Artisan::call('ops:certify-opening-balances', [
        '--store' => $tienda->id,
        '--by' => $segunda->id,
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    // La firma es de UNA persona: otra persona no la pisa.
    expect($codigo)->toBe(0)
        ->and($salida)->toContain('ya certificados')
        ->and($saldo->fresh()->certified_by)->toBe($primera->id)
        ->and($saldo->fresh()->certified_at->format('Y-m-d H:i'))->toBe($firmaOriginal->format('Y-m-d H:i'));
});

test('test_la_certificacion_puede_certificar_una_sola_familia', function () {
    $tienda = Store::create(['name' => 'Sucursal Centro']);
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);
    $cuenta = BankAccount::create(['name' => 'Cuenta corriente principal']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda->id,
        'quantity_in_stock' => '12.0000',
    ]);

    BankAccountStore::create([
        'bank_account_id' => $cuenta->id,
        'store_id' => $tienda->id,
    ]);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'stock',
        'product_id' => $producto->id,
        'quantity' => '12.0000',
        'amount' => '12.0000',
        'as_of' => '2026-12-01',
    ]);

    OpeningBalance::create([
        'store_id' => $tienda->id,
        'kind' => 'cash',
        'bank_account_id' => $cuenta->id,
        'amount' => '2500.0000',
        'as_of' => '2026-12-01',
    ]);

    $responsable = User::factory()->create(['name' => 'Rosa Medina']);

    $codigo = Artisan::call('ops:certify-opening-balances', [
        '--store' => $tienda->id,
        '--kind' => 'stock',
        '--by' => $responsable->id,
        '--confirm' => true,
    ]);

    expect($codigo)->toBe(1)
        // Solo el stock queda firmado; la caja sigue pendiente, y el
        // VEREDICTO es de la TIENDA: no esta lista para el corte.
        ->and(OpeningBalance::query()->where('kind', 'stock')->whereNotNull('certified_at')->count())->toBe(1)
        ->and(OpeningBalance::query()->where('kind', 'cash')->whereNull('certified_at')->count())->toBe(1);
});
