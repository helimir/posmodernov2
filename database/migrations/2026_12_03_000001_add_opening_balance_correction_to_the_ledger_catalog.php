<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M52 — el tipo de asiento `opening_balance_correction`: la CORRECCION en el
 * catalogo del libro.
 *
 * POR QUE UN TIPO NUEVO:
 *
 * El catalogo (`ledger_entry_types`) es el conjunto de los tipos de asiento, y
 * el tipo lo CONSULTA el `LedgerWriter`: un asiento sin tipo no se escribe. La
 * correccion del desfase de un saldo de apertura NO es ninguno de los ocho
 * que ya hay:
 *
 *  - no es un `opening_balance`: ese es el asiento de la apertura, y la
 *    correccion es OTRO hecho, con su fecha (la de hoy) y su motivo;
 *  - no es un `adjustment`: un ajuste no corrige otro movimiento, y este
 *    corrige el asiento de apertura de una familia;
 *  - no es un `refund`: ese es el de la devolucion.
 *
 * Y LA CORRECCION ES UN CONCEPTO UNIVERSAL, igual que los otros ocho: no
 * depende del pais ni del regimen fiscal, asi que es DATO y no codigo. Por eso
 * su fila va aqui (la M18 sembro los siete base, y la M45 el de la compra) y
 * en el seeder autoritativo (`LedgerEntryTypeSeeder`), que hace `upsert` de
 * los mismos: siembra y migracion no pueden discrepar.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('ledger_entry_types')->insertOrIgnore([
            [
                'code' => 'opening_balance_correction',
                'name' => 'Correccion de saldo de apertura',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        // El tipo es DATO y el `LedgerWriter` lo consulta: borrarlo dejaria
        // asientos huerfanos. La vuelta atras es la de apagar el tipo, no la de
        // destruir su historia.
        DB::table('ledger_entry_types')->where('code', 'opening_balance_correction')->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);
    }
};
