<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M56 — la TRAZA del CONSUMO DE CORRECCION del stock de apertura.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: un lote de apertura NO se puede REBAJAR
 * (su `origin` es un dato inmutable de nacimiento, ADR-0004, y `available >= 0`
 * prohibe lo negativo), asi que una certificacion corregida a la baja se
 * corrige CONSUMIENDO (del FIFO, con sus reglas: el lote mas antiguo, el
 * disponible). Y un consumo sin traza es un consumo que nadie puede auditar:
 * ADR-0004 dice que TODO consumo deja traza, y esta es la traza del tercero
 * (la venta escribe en `sale_item_lot_consumptions` y la transferencia en
 * `transfer_item_lot_consumptions`).
 *
 * Y LA TRAZA SIRVE PARA MEDIR: el hecho de una certificacion de stock es lo
 * que SUS lotes pusieron en el almacen, MENOS lo que una correccion se llevo.
 * Sin la traza, la correccion no se distinguiria de una venta (que tambien
 * consume el lote), y la certificacion pareceria desfasada despues de haber
 * vendido.
 *
 * Y LA IDEMPOTENCIA SE APOYA EN LA BASE: una certificacion no puede consumir
 * DOS VECES el mismo lote (un indice unico, como los de los hechos de
 * apertura).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_balance_lot_consumptions', function (Blueprint $table): void {
            $table->id();
            // LA CERTIFICACION que origino el consumo: el hecho dice de que
            // certificacion viene.
            $table->foreignId('opening_balance_id')
                ->index()
                ->constrained('opening_balances')
                ->restrictOnDelete();
            $table->foreignId('lot_id')
                ->index()
                ->constrained('inventory_lots')
                ->restrictOnDelete();
            $table->foreignId('product_id')
                ->index()
                ->constrained('products')
                ->restrictOnDelete();
            $table->foreignId('store_id')
                ->index()
                ->constrained('stores')
                ->restrictOnDelete();
            // Lo que se llevo el almacen, y a que coste.
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_cost', 25, 4)->default(0);
            $table->timestamps();
        });

        // LA IDEMPOTENCIA: una certificacion no consume dos veces el mismo
        // lote.
        DB::statement(
            'CREATE UNIQUE INDEX opening_balance_lot_consumptions_unique '
            .'ON opening_balance_lot_consumptions (opening_balance_id, lot_id)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balance_lot_consumptions');
    }
};
