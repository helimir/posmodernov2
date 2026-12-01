<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M49 — el asiento de apertura es UNO por tienda y familia.
 *
 * REGLA que fija esta migracion: *la aplicacion de los saldos certificados
 * es IDEMPOTENTE, y la idempotencia se apoya en la base*. El dia del corte se
 * puede correr dos veces, y aplicarlos dos veces seria cargar el stock dos
 * veces, asi que el libro no puede tener dos asientos de apertura de la misma
 * familia en la misma tienda.
 *
 * El asiento se identifica por su `reference_type` (`opening_stock` u
 * `opening_customer_balance`) y su `reference_id` (la tienda). El indice es
 * PARCIAL, como los de `opening_balances`: solo restringe a los asientos de
 * apertura, y los demas movimientos (una venta, una compra) pueden tener el
 * mismo `reference_type` sin chocar.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE UNIQUE INDEX ledger_entries_opening_balance_unique ON ledger_entries (reference_type, reference_id) '
            ."WHERE reference_type IN ('opening_stock', 'opening_customer_balance')"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ledger_entries_opening_balance_unique');
    }
};
