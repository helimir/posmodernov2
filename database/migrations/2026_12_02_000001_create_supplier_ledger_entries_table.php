<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M50 — el LIBRO del PROVEEDOR: `supplier_ledger_entries`.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: el saldo del PROVEEDOR es un saldo
 * DERIVADO (las compras, menos las devoluciones, menos los pagos) y el
 * repositorio NO tenia libro de proveedores: el mini-libro que habia era el
 * de los CLIENTES (`customer_ledger_entries`). Un saldo CERTIFICADO que no
 * esta en ningun libro se PIERDE en la siguiente compra, porque la derivacion
 * no lo mira: la compra se suma a una derivacion que no sabe nada del saldo
 * certificado.
 *
 * Y EL LIBRO ES EL MINI-LIBRO DEL PROVEEDOR, con la misma forma que el del
 * cliente: el importe CON SU SIGNO (positivo es lo que la tienda DEBE al
 * proveedor y negativo es lo que el proveedor le debe a la tienda, que es un
 * ANTICIPO y no un error), el saldo DESPUES del movimiento y la traza del
 * hecho que lo origina.
 *
 * EL TIPO va en su propia sentencia y es un ENUM DE POSTGRES: un tipo nuevo
 * en el esquema es un enum, no un `varchar` con un `CHECK`. El conjunto es
 * CERRADO y tiene UN valor (`opening`): el movimiento de apertura es el
 * primero, y los que vengan despues (un ajuste, una nota de credito del
 * proveedor) seran los que NO esten en las tablas de compras, devoluciones y
 * pagos, porque esos SI se derivan de ahi y sumarlos dos veces seria contar
 * la deuda dos veces.
 *
 * Y EL MOVIMIENTO DE APERTURA es UNO por proveedor y tienda: la aplicacion de
 * los saldos certificados es IDEMPOTENTE, y la idempotencia se apoya en la
 * base (un indice unico PARCIAL, como los de `opening_balances`).
 */
return new class extends Migration
{
    public function up(): void
    {
        // El `DROP TYPE IF EXISTS` va primero porque `migrate:fresh` borra las
        // TABLAS pero no los TIPOS: sin el, la segunda instalacion fallaria
        // con "type supplier_ledger_entry_type already exists".
        DB::statement('DROP TYPE IF EXISTS supplier_ledger_entry_type');

        DB::statement("CREATE TYPE supplier_ledger_entry_type AS ENUM ('opening')");

        Schema::create('supplier_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->index()->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();
            $table->string('reference_no', 100)->nullable();
            // El IMPORTE va CON SU SIGNO: positivo es lo que la tienda debe y
            // negativo es el anticipo (lo que el proveedor le debe).
            $table->decimal('amount', 25, 4)->default(0);
            // El SALDO DESPUES del movimiento: el saldo DERIVADO, no un
            // contador.
            $table->decimal('balance_after', 25, 4)->nullable();
            $table->date('entry_date');
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        // El TIPO va en su propia sentencia: es un enum de Postgres, no un
        // varchar con un CHECK.
        DB::statement(
            'ALTER TABLE supplier_ledger_entries ADD COLUMN type supplier_ledger_entry_type NOT NULL'
        );

        // EL MOVIMIENTO DE APERTURA es UNO por proveedor y tienda: aplicarlos
        // dos veces no puede cargar la deuda dos veces.
        DB::statement(
            'CREATE UNIQUE INDEX supplier_ledger_entries_opening_unique '
            ."ON supplier_ledger_entries (store_id, supplier_id) WHERE type = 'opening'"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_ledger_entries');

        // El TIPO tambien se va: un enum que sobrevive a su tabla es un tipo
        // que nadie puede volver a crear.
        DB::statement('DROP TYPE IF EXISTS supplier_ledger_entry_type');
    }
};
