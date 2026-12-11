<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M59 — el tipo de asiento `inventory_transfer`: el TRASLADO DE MERCADERIA.
 *
 * Y POR QUE ESTA EN SU PROPIA MIGRACION: el enum de los roles (`account_role`)
 * y el catalogo de los tipos de asiento son DOS conjuntos cerrados, y el
 * primero CRECIO con el rol `inventory_in_transit` (M58) en una transaccion
 * propia, porque un valor nuevo de un enum de PostgreSQL no se puede usar en
 * la misma transaccion que lo anade. Aqui (en otra transaccion) se declara el
 * MOVIMIENTO NUEVO del catalogo, que es la otra mitad de la regla.
 *
 * POR QUE UN TIPO NUEVO:
 *
 * El catalogo (`ledger_entry_types`) es el conjunto de los tipos de asiento, y
 * el tipo lo CONSULTA el `LedgerWriter`: un asiento sin tipo no se escribe. El
 * traslado de mercaderia NO es ninguno de los que ya hay:
 *
 *  - no es una `sale`: la venta es de MERCADERIA que el cliente se lleva, con
 *    su numero fiscal, su comprobante y su cliente. El traslado no tiene
 *    cliente ni comprobante: el mismo inventario, en otro sitio;
 *  - no es un `purchase`: una compra es la ENTRADA de mercaderia con su deuda
 *    con el proveedor. El traslado no compra nada: no hay deuda, y el legacy
 *    multiplicaba una cabecera de compra por cada articulo (P0 #17 del mapa
 *    funcional);
 *  - no es un `expense` ni un `bank_movement`: el traslado no mueve dinero;
 *  - no es un `adjustment`: un ajuste corrige un saldo; el traslado es un
 *    hecho con su fecha y su traza.
 *
 * Y EL TIPO ES UN CONCEPTO UNIVERSAL, igual que los otros diez: no depende
 * del pais ni del regimen fiscal, asi que es DATO y no codigo. Por eso su
 * fila va aqui (la M18 sembro los siete base, la M45 el de la compra, la M52
 * el de la correccion y la M55 el de la tarjeta) y en el seeder autoritativo
 * (`LedgerEntryTypeSeeder`), que hace `upsert` de los mismos: siembra y
 * migracion no pueden discrepar.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('ledger_entry_types')->insertOrIgnore([
            [
                'code' => 'inventory_transfer',
                'name' => 'Transferencia de inventario',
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
        DB::table('ledger_entry_types')->where('code', 'inventory_transfer')->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);
    }
};
