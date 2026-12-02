<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M51 — el asiento de apertura es UNO por tienda y familia, Y LAS CUATRO
 * familias tienen asiento.
 *
 * REGLA que fija esta migracion: *la aplicacion de los saldos certificados
 * es IDEMPOTENTE, y la idempotencia se apoya en la base*. El dia del corte se
 * puede correr dos veces, y aplicarlos dos veces no puede duplicar ni un
 * lote, ni un movimiento de libro, ni un asiento.
 *
 * El indice es PARCIAL, como los de `opening_balances`: solo restringe a los
 * asientos de apertura, y los demas movimientos (una venta, una compra) pueden
 * tener el mismo `reference_type` sin chocar.
 *
 * Y LOS DOS TIPOS NUEVOS: `opening_supplier_balance` (el ASIENTO DE FAMILIA
 * de los proveedores: uno por tienda, con la linea NETA de la familia, como el
 * del stock y el de los clientes) y `opening_cash` (el ASIENTO DE LA CUENTA DE
 * EFECTIVO: uno por cuenta de efectivo y tienda, porque cada cuenta de
 * efectivo tiene SU cuenta contable y su dinero vive ahi; su `reference_id` es
 * el id de su vinculo con la tienda, no el de la tienda).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS ledger_entries_opening_balance_unique');

        DB::statement(
            'CREATE UNIQUE INDEX ledger_entries_opening_balance_unique ON ledger_entries (reference_type, reference_id) '
            ."WHERE reference_type IN ('opening_stock', 'opening_customer_balance', 'opening_supplier_balance', 'opening_cash')"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ledger_entries_opening_balance_unique');

        DB::statement(
            'CREATE UNIQUE INDEX ledger_entries_opening_balance_unique ON ledger_entries (reference_type, reference_id) '
            ."WHERE reference_type IN ('opening_stock', 'opening_customer_balance')"
        );
    }
};
