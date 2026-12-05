<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M29 — la TRADA MUERTA del pedido en espera se va.
 *
 * REGLA que fija esta migracion: *una sola tabla por idea, y la idea que
 * manda es la del v2*.
 *
 * La M15 creo `held_orders` + `held_order_items` + `held_order_totals` como la
 * version del v2 de las tres tablas del legacy (`holding_info`, `holding_item`
 * y `holding_price`). Nunca las uso NINGUN codigo: eran el ESQUEMA sin la
 * FUNCION, y su forma (tres tablas, el precio aparte) es justo la que el
 * pedido en espera del v2 NO tiene.
 *
 * Y POR QUE SE BORRAN Y NO SE DEJAN:
 *
 *  - DEJARLAS es tener DOS esquemas para la MISMA idea, y el que llegue
 *    despues usara el que encuentre. Dos verdades, y solo una con codigo.
 *  - La tercera tabla (`held_order_totals`) guardaba totales que nadie
 *    calculaba: un total guardado aparte del motor de impuestos es una
 *    segunda verdad, y las dos divergen.
 *
 * Y EL `down()` las vuelve a crear: una migracion que no se puede deshacer es
 * una migracion que no se puede deshacer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('held_order_totals');
        Schema::dropIfExists('held_order_items');
        Schema::dropIfExists('held_orders');
    }

    public function down(): void
    {
        Schema::create('held_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->index()->constrained('customers')->nullOnDelete();
            $table->string('reference_no', 100)->nullable();
            $table->date('date');
            $table->enum('status', ['held', 'resumed', 'cancelled'])->default('held');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('held_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('held_order_id')->index()->constrained('held_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_price', 25, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('held_order_totals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('held_order_id')->unique()->constrained('held_orders')->cascadeOnDelete();
            $table->decimal('sub_total', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);
            $table->decimal('tax_total', 25, 4)->default(0);
            $table->decimal('grand_total', 25, 4)->default(0);
            $table->timestamps();
        });
    }
};
