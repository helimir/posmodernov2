<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M55 — el tipo de asiento `gift_card`: el movimiento de las TARJETAS DE REGALO.
 *
 * POR QUE UN TIPO NUEVO:
 *
 * El catalogo (`ledger_entry_types`) es el conjunto de los tipos de asiento, y
 * el tipo lo CONSULTA el `LedgerWriter`: un asiento sin tipo no se escribe. El
 * movimiento de una tarjeta de regalo NO es ninguno de los nueve que ya hay:
 *
 *  - no es una `sale`: la venta es de MERCADERIA, con su numero fiscal, su
 *    stock y su cliente. La tarjeta es un INSTRUMENTO, y venderla no consume
 *    stock ni tiene comprobante (eso es una decision pendiente del
 *    mantenedor, no una regla inventada aqui);
 *  - no es un `expense`: la promocion que la tarjeta lleva es un GASTO de la
 *    tienda, pero el movimiento de la tarjeta es OTRO hecho (el dinero entra
 *    en la caja y el pasivo sube), y un movimiento tiene UN tipo;
 *  - no es un `adjustment`: un ajuste no es una emision ni una recarga.
 *
 * Y EL TIPO ES UN CONCEPTO UNIVERSAL, igual que los otros nueve: no depende
 * del pais ni del regimen fiscal, asi que es DATO y no codigo. Por eso su
 * fila va aqui (la M18 sembro los siete base, la M45 el de la compra, la M52
 * el de la correccion) y en el seeder autoritativo (`LedgerEntryTypeSeeder`),
 * que hace `upsert` de los mismos: siembra y migracion no pueden discrepar.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('ledger_entry_types')->insertOrIgnore([
            [
                'code' => 'gift_card',
                'name' => 'Tarjeta de regalo',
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
        DB::table('ledger_entry_types')->where('code', 'gift_card')->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);
    }
};
