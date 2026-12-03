<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M52 — el HECHO del estado operativo dice de que CERTIFICACION viene.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: el lote de apertura y el movimiento del
 * mini-libro son UNO por par (tienda, entidad), y sin saber DE QUE
 * CERTIFICACION vinieron, el aplicador no sabe que ha aplicado: la
 * idempotencia se apoya en una comparacion de entidad, y una certificacion
 * TARDE (una entidad nueva, o una que se firma despues de la primera
 * aplicacion) se pierde.
 *
 * Y LO QUE SE GUARDA es la fila de `opening_balances` que origino el hecho: la
 * CERTIFICACION. Es una FK real (el esquema exige FKs reales, no numeros
 * sueltos), y el esquema dice que un hecho de apertura la EXIGE: un lote de
 * apertura sin su certificacion es un hecho que nadie puede auditar.
 *
 * LA COHERENCIA ES DEL ESQUEMA, como la del `origin` y la del `kind`: un
 * hecho de apertura LLEVA su certificacion, y un hecho que no es de apertura
 * NO la lleva (una venta no viene de una certificacion). Los CHECK se anaden
 * `NOT VALID` a proposito: las filas que ya habia se traspasan con su
 * certificacion, y si alguna se queda huerfana no puede impedir el
 * despliegue; a partir de aqui, toda fila nueva cumple.
 *
 * Y LA IDEMPOTENCIA SE APOYA EN LA BASE, como la de los asientos de apertura:
 * el indice unico parcial pasa de UNO por (tienda, entidad) a UNO por
 * (tienda, entidad, CERTIFICACION). Es lo que permite que una certificacion
 * tardia produzca SU propio hecho sin que el hecho anterior se toque: un lote
 * es un HECHO, el FIFO lo consume, y el valor de un lote consumido no se
 * toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. LAS TRES TABLAS DE HECHOS OPERATIVOS llevan la certificacion.
        Schema::table('inventory_lots', function (Blueprint $table): void {
            $table->foreignId('opening_balance_id')
                ->nullable()
                ->index()
                ->constrained('opening_balances')
                ->restrictOnDelete();
        });

        Schema::table('customer_ledger_entries', function (Blueprint $table): void {
            $table->foreignId('opening_balance_id')
                ->nullable()
                ->index()
                ->constrained('opening_balances')
                ->restrictOnDelete();
        });

        Schema::table('supplier_ledger_entries', function (Blueprint $table): void {
            $table->foreignId('opening_balance_id')
                ->nullable()
                ->index()
                ->constrained('opening_balances')
                ->restrictOnDelete();
        });

        // 2. EL TRASPASO: los hechos que ya existen se enlazan con la
        //    certificacion que los origino. El lote con su (tienda, producto)
        //    y el movimiento con su (tienda, cliente o proveedor).
        DB::statement(
            'UPDATE inventory_lots l SET opening_balance_id = b.id FROM opening_balances b '
            ."WHERE l.origin = 'opening' AND b.kind = 'stock' "
            .'AND b.store_id = l.store_id AND b.product_id = l.product_id'
        );

        DB::statement(
            'UPDATE customer_ledger_entries e SET opening_balance_id = b.id FROM opening_balances b '
            ."WHERE e.type = 'opening' AND b.kind = 'customer_balance' "
            .'AND b.store_id = e.store_id AND b.customer_id = e.customer_id'
        );

        DB::statement(
            'UPDATE supplier_ledger_entries e SET opening_balance_id = b.id FROM opening_balances b '
            ."WHERE e.type = 'opening' AND b.kind = 'supplier_balance' "
            .'AND b.store_id = e.store_id AND b.supplier_id = e.supplier_id'
        );

        // 3. LA COHERENCIA: un hecho de apertura LLEVA su certificacion, y un
        //    hecho que no es de apertura NO la lleva.
        DB::statement(
            'ALTER TABLE inventory_lots ADD CONSTRAINT inventory_lots_opening_balance_reference CHECK ('
            ."((origin = 'opening' AND opening_balance_id IS NOT NULL) OR (origin <> 'opening' AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_opening_balance_reference CHECK ('
            ."((type = 'opening' AND opening_balance_id IS NOT NULL) OR (type <> 'opening' AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );

        DB::statement(
            'ALTER TABLE supplier_ledger_entries ADD CONSTRAINT supplier_ledger_entries_opening_balance_reference CHECK ('
            ."((type = 'opening'::supplier_ledger_entry_type AND opening_balance_id IS NOT NULL) "
            ."OR (type <> 'opening'::supplier_ledger_entry_type AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );

        // 4. LA IDEMPOTENCIA, POR (TIENDA, ENTIDAD, CERTIFICACION): el indice
        //    unico parcial del proveedor cambia, y el lote y el mini-libro del
        //    cliente lo reciben.
        DB::statement('DROP INDEX IF EXISTS supplier_ledger_entries_opening_unique');

        DB::statement(
            'CREATE UNIQUE INDEX supplier_ledger_entries_opening_unique '
            ."ON supplier_ledger_entries (store_id, supplier_id, opening_balance_id) WHERE type = 'opening'"
        );

        DB::statement(
            'CREATE UNIQUE INDEX inventory_lots_opening_unique '
            ."ON inventory_lots (store_id, product_id, opening_balance_id) WHERE origin = 'opening'"
        );

        DB::statement(
            'CREATE UNIQUE INDEX customer_ledger_entries_opening_unique '
            ."ON customer_ledger_entries (store_id, customer_id, opening_balance_id) WHERE type = 'opening'"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS customer_ledger_entries_opening_unique');
        DB::statement('DROP INDEX IF EXISTS inventory_lots_opening_unique');
        DB::statement('DROP INDEX IF EXISTS supplier_ledger_entries_opening_unique');

        DB::statement('ALTER TABLE supplier_ledger_entries DROP CONSTRAINT IF EXISTS supplier_ledger_entries_opening_balance_reference');
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_opening_balance_reference');
        DB::statement('ALTER TABLE inventory_lots DROP CONSTRAINT IF EXISTS inventory_lots_opening_balance_reference');

        Schema::table('supplier_ledger_entries', function (Blueprint $table): void {
            $table->dropForeign(['opening_balance_id']);
            $table->dropColumn('opening_balance_id');
        });

        Schema::table('customer_ledger_entries', function (Blueprint $table): void {
            $table->dropForeign(['opening_balance_id']);
            $table->dropColumn('opening_balance_id');
        });

        Schema::table('inventory_lots', function (Blueprint $table): void {
            $table->dropForeign(['opening_balance_id']);
            $table->dropColumn('opening_balance_id');
        });

        // Y EL INDICE DEL PROVEEDOR vuelve a su forma anterior: UNO por
        // (tienda, proveedor).
        DB::statement(
            'CREATE UNIQUE INDEX supplier_ledger_entries_opening_unique '
            ."ON supplier_ledger_entries (store_id, supplier_id) WHERE type = 'opening'"
        );
    }
};
