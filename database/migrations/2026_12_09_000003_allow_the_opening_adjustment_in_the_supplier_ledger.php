<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M55 — el AJUSTE DE APERTURA DEL PROVEEDOR LLEVA SU CERTIFICACION.
 *
 * Y POR QUE ESTA EN SU PROPIA MIGRACION: un valor de un enum de PostgreSQL no
 * se puede USAR en la misma transaccion que lo anade (`unsafe use of new
 * value`). El tipo nuevo lo anade M54, y aqui (en otra transaccion) el CHECK
 * de la coherencia ya puede nombrarlo.
 *
 * Y LA COHERENCIA ES DEL ESQUEMA, como la del cliente: un hecho de apertura o
 * su ajuste LLEVAN su certificacion, y un hecho que no es de apertura NO la
 * lleva. Los CHECK se levantan `NOT VALID` a proposito: las filas que ya habia
 * se traspasan con su certificacion, y si alguna se queda huerfana no puede
 * impedir el despliegue; a partir de aqui, toda fila nueva cumple.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE supplier_ledger_entries DROP CONSTRAINT IF EXISTS supplier_ledger_entries_opening_balance_reference');

        DB::statement(
            'ALTER TABLE supplier_ledger_entries ADD CONSTRAINT supplier_ledger_entries_opening_balance_reference CHECK ('
            ."((type IN ('opening', 'opening_adjustment') AND opening_balance_id IS NOT NULL) "
            ."OR (type NOT IN ('opening', 'opening_adjustment') AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE supplier_ledger_entries DROP CONSTRAINT IF EXISTS supplier_ledger_entries_opening_balance_reference');

        DB::statement(
            'ALTER TABLE supplier_ledger_entries ADD CONSTRAINT supplier_ledger_entries_opening_balance_reference CHECK ('
            ."((type = 'opening'::supplier_ledger_entry_type AND opening_balance_id IS NOT NULL) "
            ."OR (type <> 'opening'::supplier_ledger_entry_type AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );
    }
};
