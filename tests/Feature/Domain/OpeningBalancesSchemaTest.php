<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-15-T — el ESQUEMA que sostiene los saldos certificados que llegan al
 * estado operativo.
 *
 * Reglas que fija:
 *
 *  - la CIFRA CERTIFICADA DEL STOCK son DOS numeros: el `amount` de las otras
 *    tres familias es dinero, asi que el del stock es el VALOR y el stock
 *    tiene su propia columna de CANTIDAD. Y la coherencia es del ESQUEMA: el
 *    stock la EXIGE y las otras tres la PROHIBEN, como los CHECK de `kind`;
 *  - el LOTE declara su ORIGEN, y el origen es un dato INMUTABLE de nacimiento:
 *    un lote sin origen no se puede auditar, y el origen NO es un `status`
 *    mutable (ADR-0004);
 *  - el MINI-LIBRO del cliente acepta el tipo `opening`: el saldo de partida
 *    con su signo es un hecho, y no un ajuste (que suma el valor absoluto).
 *
 * Los tests van SIN transaccion envolvente (`WithoutWrappingTransaction`): en
 * PostgreSQL un error dentro de una transaccion la ABORTA entera, y aqui hace
 * falta que una fila rechazada no se lleve por delante el resto del test.
 */
uses(WithoutWrappingTransaction::class);

/**
 * EL AISLAMIENTO de este fichero: sus filas se limpian a mano.
 *
 * Los tests de este fichero NO van con transaccion envolvente (en PostgreSQL
 * un error dentro de una transaccion la ABORTA entera), asi que sus filas
 * sobreviven al test: y una fila que sobrevive es una fila que el siguiente
 * test se encuentra. Por eso el `TRUNCATE` de aqui, como el de
 * `DatabaseIntegrityTest`.
 */
afterEach(function (): void {
    DB::statement(
        'TRUNCATE inventory_lots, customer_ledger_entries, opening_balances, products, customers, stores RESTART IDENTITY CASCADE'
    );
});

/**
 * Un codigo de producto unico: `products.code` es UNIQUE y los tests de este
 * fichero NO van con transaccion envolvente, asi que sus filas sobreviven al
 * test.
 */
function codigo_unico(string $prefijo = 'SKU'): string
{
    return $prefijo.'-'.strtoupper(substr(md5(uniqid('', true)), 0, 10));
}

/**
 * La CIFRA DEL STOCK SON DOS NUMEROS: la cantidad y el valor.
 */
test('test_el_saldo_de_stock_exige_su_cantidad_y_las_otras_familias_la_prohiben', function () {
    $columnas = Schema::getColumnListing('opening_balances');

    // La CANTIDAD del stock es su propia columna.
    expect($columnas)->toContain('quantity')
        ->and(Schema::getColumnType('opening_balances', 'quantity'))->toStartWith('numeric');

    $tienda = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de las cantidades',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $producto = (int) DB::table('products')->insertGetId([
        'code' => codigo_unico(),
        'name' => 'Producto con cantidad',
        'type' => 'product',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cliente = (int) DB::table('customers')->insertGetId([
        'name' => 'Cliente con saldo',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Un saldo de STOCK SIN CANTIDAD no entra: el stock son dos numeros.
    expect(fn () => DB::table('opening_balances')->insert([
        'store_id' => $tienda,
        'kind' => 'stock',
        'product_id' => $producto,
        'amount' => '30.0000',
        'as_of' => '2026-12-01',
    ]))->toThrow(QueryException::class);

    // 2. Con la cantidad, entra.
    DB::table('opening_balances')->insert([
        'store_id' => $tienda,
        'kind' => 'stock',
        'product_id' => $producto,
        'quantity' => '12.0000',
        'amount' => '30.0000',
        'as_of' => '2026-12-01',
    ]);

    // 3. Y las OTRAS familias PROHIBEN la cantidad: su `amount` es dinero y
    //    una cantidad no es dinero.
    expect(fn () => DB::table('opening_balances')->insert([
        'store_id' => $tienda,
        'kind' => 'customer_balance',
        'customer_id' => $cliente,
        'quantity' => '12.0000',
        'amount' => '-150.0000',
        'as_of' => '2026-12-01',
    ]))->toThrow(QueryException::class);

    // 4. Sin cantidad, el saldo de cliente entra.
    DB::table('opening_balances')->insert([
        'store_id' => $tienda,
        'kind' => 'customer_balance',
        'customer_id' => $cliente,
        'amount' => '-150.0000',
        'as_of' => '2026-12-01',
    ]);

    expect(DB::table('opening_balances')->where('store_id', $tienda)->count())->toBe(2);
});

/**
 * EL ORIGEN DEL LOTE es un dato INMUTABLE de nacimiento.
 */
test('test_el_lote_declara_su_origen_y_este_no_se_puede_cambiar', function () {
    $columnas = Schema::getColumnListing('inventory_lots');

    expect($columnas)->toContain('origin');

    $tienda = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda de los origenes',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $producto = (int) DB::table('products')->insertGetId([
        'code' => codigo_unico(),
        'name' => 'Producto con origen',
        'type' => 'product',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Y EL LOTE DE APERTURA dice de que CERTIFICACION viene: sin la
    // referencia, el estado operativo no sabe que se aplico.
    $certificacion = (int) DB::table('opening_balances')->insertGetId([
        'store_id' => $tienda,
        'kind' => 'stock',
        'product_id' => $producto,
        'quantity' => '12.0000',
        'amount' => '30.0000',
        'as_of' => '2026-12-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $loteId = (int) DB::table('inventory_lots')->insertGetId([
        'product_id' => $producto,
        'store_id' => $tienda,
        'quantity_received' => '12.0000',
        'quantity_consumed' => '0.0000',
        'quantity_returned' => '0.0000',
        'unit_cost' => '2.5000',
        'received_at' => now(),
        'origin' => 'opening',
        'opening_balance_id' => $certificacion,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Un lote SIN origen no entra: un lote sin origen no se puede auditar.
    expect(fn () => DB::table('inventory_lots')->insert([
        'product_id' => $producto,
        'store_id' => $tienda,
        'quantity_received' => '1.0000',
        'quantity_consumed' => '0.0000',
        'quantity_returned' => '0.0000',
        'unit_cost' => '1.0000',
        'received_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // 2. Y el origen NO se puede cambiar: es un dato de nacimiento, no un
    //    `status` mutable (ADR-0004).
    expect(fn () => DB::table('inventory_lots')
        ->where('id', $loteId)
        ->update(['origin' => 'purchase']))
        ->toThrow(QueryException::class);

    expect((string) DB::table('inventory_lots')->where('id', $loteId)->value('origin'))
        ->toBe('opening');
});

/**
 * EL MINI-LIBRO DEL CLIENTE acepta el tipo `opening`.
 */
test('test_el_mini_libro_del_cliente_acepta_el_movimiento_de_apertura', function () {
    $tienda = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda del mini-libro',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cliente = (int) DB::table('customers')->insertGetId([
        'name' => 'Cliente del mini-libro',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Y EL MOVIMIENTO DE APERTURA dice de que CERTIFICACION viene.
    $certificacion = (int) DB::table('opening_balances')->insertGetId([
        'store_id' => $tienda,
        'kind' => 'customer_balance',
        'customer_id' => $cliente,
        'amount' => '-150.0000',
        'as_of' => '2026-12-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El movimiento de apertura, con su importe CON SIGNO.
    DB::table('customer_ledger_entries')->insert([
        'customer_id' => $cliente,
        'store_id' => $tienda,
        'type' => 'opening',
        'reference_no' => 'APERTURA-1',
        'opening_balance_id' => $certificacion,
        'amount' => '-150.0000',
        'entry_date' => '2026-12-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((string) DB::table('customer_ledger_entries')
        ->where('type', 'opening')
        ->value('amount'))->toBe('-150.0000');

    // Y un tipo que no existe no entra: el conjunto es cerrado.
    expect(fn () => DB::table('customer_ledger_entries')->insert([
        'customer_id' => $cliente,
        'store_id' => $tienda,
        'type' => 'saldo_de_apertura',
        'amount' => '1.0000',
        'entry_date' => '2026-12-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
