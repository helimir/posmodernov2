<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M31 — la TRADA MUERTA de las cotizaciones se va.
 *
 * REGLA que fija esta migracion: *una sola tabla por idea, y la idea que
 * manda es la del v2*.
 *
 * La M17 creo `quotations` + `quotation_items` + `quotation_totals` como la
 * version del v2 de las tres tablas del legacy (`quotation_info`,
 * `quotation_item` y `quotation_price`). Nunca las uso NINGUN codigo: eran el
 * ESQUEMA sin la FUNCION, y su forma (tres tablas, los totales aparte) es
 * justo la que la cotizacion del v2 NO tiene.
 *
 * Y POR QUE SE BORRAN Y NO SE DEJAN:
 *
 *  - DEJARLAS es tener DOS esquemas para la MISMA idea, y el que llegue
 *    despues usara el que encuentre. Dos verdades, y solo una con codigo.
 *  - La tercera tabla (`quotation_totals`) guardaba totales que nadie
 *    calculaba: un total guardado aparte del motor de impuestos es una
 *    segunda verdad, y las dos divergen. El total de la cotizacion lo
 *    calcula el motor, como el del presupuesto.
 *
 * Y NO SE PORTA EL `is_order` DEL LEGACY: la cotizacion y el pedido son
 * COSAS DISTINTAS (una es el documento para el cliente y el otro el carrito
 * del cajero), y el legacy las metia en la misma tabla con una bandera.
 *
 * Y EL `down()` las vuelve a crear: una migracion que no se puede deshacer es
 * una migracion que no se puede deshacer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('quotation_totals');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
    }

    public function down(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->index()->constrained('customers')->nullOnDelete();
            $table->string('reference_no', 100)->nullable();
            $table->date('date');
            $table->enum('status', ['draft', 'confirmed', 'cancelled'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->index()->constrained('quotations')->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_price', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('quotation_totals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->unique()->constrained('quotations')->cascadeOnDelete();
            $table->decimal('sub_total', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);
            $table->decimal('tax_total', 25, 4)->default(0);
            $table->decimal('grand_total', 25, 4)->default(0);
            $table->timestamps();
        });
    }
};
