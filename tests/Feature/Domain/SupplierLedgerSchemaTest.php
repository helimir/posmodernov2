<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-17-T — el LIBRO del PROVEEDOR: el esquema que lo sostiene.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: el saldo del PROVEEDOR es un saldo
 * DERIVADO (las compras, menos las devoluciones, menos los pagos) y el
 * repositorio NO tenia libro de proveedores: el mini-libro que habia era el
 * de los CLIENTES (`customer_ledger_entries`). Un saldo CERTIFICADO que no
 * esta en ningun libro se pierde en la siguiente compra, porque la derivacion
 * no lo mira.
 *
 * Reglas que fija:
 *
 *  - el LIBRO DEL PROVEEDOR existe, con su tipo en un ENUM DE POSTGRES (no un
 *    `varchar` con un `CHECK`): un tipo nuevo en el esquema es un enum, y el
 *    conjunto de los tipos que existen es CERRADO;
 *  - el IMPORTE va CON SU SIGNO: positivo es lo que la tienda DEBE al
 *    proveedor y negativo es lo que el proveedor le debe a la tienda (el
 *    anticipo), que es un hecho y no un error;
 *  - el movimiento de APERTURA es UNO por proveedor y tienda: aplicarlos dos
 *    veces no puede cargar la deuda dos veces.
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
 * test se encuentra. Por eso el `TRUNCATE` de aqui.
 */
afterEach(function (): void {
    DB::statement(
        'TRUNCATE supplier_ledger_entries, opening_balances, products, customers, suppliers, stores RESTART IDENTITY CASCADE'
    );
});

/**
 * La TIENDA y el PROVEEDOR de un test.
 *
 * @return array{store_id: int, supplier_id: int}
 */
function tienda_y_proveedor_del_libro(): array
{
    $tienda = (int) DB::table('stores')->insertGetId([
        'name' => 'Tienda del libro del proveedor',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $proveedor = (int) DB::table('suppliers')->insertGetId([
        'name' => 'Molinos del Sur',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return ['store_id' => $tienda, 'supplier_id' => $proveedor];
}

/**
 * EL TIPO DEL LIBRO DEL PROVEEDOR es un ENUM DE POSTGRES.
 *
 * REGLA que fija este test: *un tipo nuevo en el esquema es un enum de
 * PostgreSQL, no un `varchar` con un `CHECK`*. El `CHECK` se puede saltar con
 * un `ALTER TABLE` que nadie lee, y el enum es un tipo del catalogo: su
 * conjunto se ve con una consulta y no se cambia de un lado.
 */
test('test_el_tipo_del_libro_del_proveedor_es_un_enum_de_postgres_y_su_conjunto_es_cerrado', function () {
    // El TIPO es un enum: `udt_name` dice el nombre del tipo, y no es un
    // `varchar` con un `CHECK` encima.
    $columna = DB::selectOne(
        'SELECT udt_name FROM information_schema.columns '
        ."WHERE table_name = 'supplier_ledger_entries' AND column_name = 'type'"
    );

    expect($columna)->not->toBeNull('El libro del proveedor no tiene columna de tipo.')
        ->and((string) $columna->udt_name)->toBe('supplier_ledger_entry_type');

    // Y NO hay un `CHECK` de tipo: el conjunto lo declara el enum.
    $checks = DB::select(
        'SELECT conname FROM pg_constraint '
        ."WHERE conrelid = 'supplier_ledger_entries'::regclass AND contype = 'c'"
    );

    $nombres = array_map(static fn (object $fila): string => (string) $fila->conname, $checks);

    expect($nombres)->not->toContain('supplier_ledger_entries_type_check');

    // El enum tiene SUS VALORES, y el conjunto es el que el dominio declara.
    //
    // Y EL CONJUNTO CRECIO (F3-42): la apertura y su AJUSTE. El ajuste es un
    // MOVIMIENTO PROPIO (la certificacion corregida deja el delta en el libro,
    // con su signo), y por eso tiene su tipo: un `opening` de mas seria
    // cargar la deuda dos veces.
    $valores = DB::select(
        'SELECT e.enumlabel as label FROM pg_type t '
        .'JOIN pg_enum e ON e.enumtypid = t.oid '
        ."WHERE t.typname = 'supplier_ledger_entry_type' ORDER BY e.enumsortorder"
    );

    expect(array_map(static fn (object $fila): string => (string) $fila->label, $valores))
        ->toBe(['opening', 'opening_adjustment']);

    // Y un tipo que NO existe no entra: el conjunto es cerrado.
    $escena = tienda_y_proveedor_del_libro();

    expect(fn () => DB::table('supplier_ledger_entries')->insert([
        'supplier_id' => $escena['supplier_id'],
        'store_id' => $escena['store_id'],
        'type' => 'compra',
        'amount' => '30.0000',
        'entry_date' => '2026-12-02',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

/**
 * EL MOVIMIENTO DE APERTURA es UNO por proveedor, tienda y CERTIFICACION.
 *
 * REGLA que fija este test: *aplicar los saldos certificados dos veces no
 * puede cargar la deuda del proveedor dos veces*. Y la idempotencia se apoya
 * en la base, no en el cuidado del que llama: el indice es PARCIAL, como los
 * de `opening_balances`.
 *
 * Y EL MOVIMIENTO DICE DE QUE CERTIFICACION VIENE: sin la referencia, el
 * estado operativo no sabe que se aplico, y la idempotencia se cae.
 */
test('test_el_libro_del_proveedor_admite_un_solo_movimiento_de_apertura_por_proveedor_y_tienda', function () {
    $escena = tienda_y_proveedor_del_libro();

    $certificacion = (int) DB::table('opening_balances')->insertGetId([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '120.0000',
        'as_of' => '2026-12-02',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $movimiento = [
        'supplier_id' => $escena['supplier_id'],
        'store_id' => $escena['store_id'],
        'type' => 'opening',
        'reference_no' => 'APERTURA-1',
        'opening_balance_id' => $certificacion,
        'amount' => '120.0000',
        'entry_date' => '2026-12-02',
        'created_at' => now(),
        'updated_at' => now(),
    ];

    DB::table('supplier_ledger_entries')->insert($movimiento);

    // El SEGUNDO movimiento de apertura del MISMO proveedor, tienda y
    // certificacion no entra: el indice unico parcial lo prohibe.
    expect(fn () => DB::table('supplier_ledger_entries')->insert($movimiento))
        ->toThrow(QueryException::class);

    expect(DB::table('supplier_ledger_entries')->count())->toBe(1);
});

/**
 * EL LIBRO DEL PROVEEDOR TIENE LAS MISMAS COLUMNAS que el del cliente: el
 * importe CON SU SIGNO y el saldo DESPUES del movimiento.
 */
test('test_el_libro_del_proveedor_guarda_el_importe_con_signo_y_el_saldo_despues', function () {
    $columnas = Schema::getColumnListing('supplier_ledger_entries');

    expect($columnas)->toContain('amount')
        ->and($columnas)->toContain('balance_after')
        ->and($columnas)->toContain('reference_no')
        ->and($columnas)->toContain('entry_date')
        ->and(Schema::getColumnType('supplier_ledger_entries', 'amount'))->toStartWith('numeric');

    $escena = tienda_y_proveedor_del_libro();

    $certificacion = (int) DB::table('opening_balances')->insertGetId([
        'store_id' => $escena['store_id'],
        'kind' => 'supplier_balance',
        'supplier_id' => $escena['supplier_id'],
        'amount' => '-80.0000',
        'as_of' => '2026-12-02',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El ANTICIPO: negativo es lo que el proveedor le debe a la tienda. Es un
    // hecho, y el libro lo guarda CON SU SIGNO.
    DB::table('supplier_ledger_entries')->insert([
        'supplier_id' => $escena['supplier_id'],
        'store_id' => $escena['store_id'],
        'type' => 'opening',
        'reference_no' => 'APERTURA-2',
        'opening_balance_id' => $certificacion,
        'amount' => '-80.0000',
        'balance_after' => '-80.0000',
        'entry_date' => '2026-12-02',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((string) DB::table('supplier_ledger_entries')->value('amount'))->toBe('-80.0000')
        ->and((string) DB::table('supplier_ledger_entries')->value('balance_after'))->toBe('-80.0000');
});
