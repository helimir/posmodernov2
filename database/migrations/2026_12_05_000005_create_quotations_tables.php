<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M32 — la COTIZACION: dos tablas, un numero y un compromiso de precio.
 *
 * REGLA que fija esta migracion: *la cotizacion es un DOCUMENTO COMERCIAL, y
 * por eso tiene numero, cliente y fecha de validez*.
 *
 * Y POR QUE DOS TABLAS Y NO TRES: la cabecera y sus lineas. El total NO se
 * guarda: lo calcula el motor de impuestos, como el del presupuesto y el de
 * la venta. Un total guardado aparte del motor es una segunda verdad, y las
 * dos divergen (el mismo motivo por el que el pedido en espera no tiene
 * tabla de totales).
 *
 * Y LO QUE HAY EN LA CABECERA, Y POR QUE:
 *
 *  - `store_id`: la tienda es parte de la identidad. Una cotizacion es de una
 *    tienda, y el cajero de otra no la ve.
 *  - `customer_id`: la cotizacion es un documento PARA EL CLIENTE, y sin
 *    cliente no hay documento. Por eso el cliente NO se puede borrar con una
 *    cotizacion encima (RESTRICT): una oferta sin destinatario no es una
 *    oferta.
 *  - `series_id` y `number`: el NUMERO de la cotizacion, y la serie de la que
 *    sale. El papel de esa serie es `quotation` (M30), y el numero NO sale de
 *    la serie fiscal: una cotizacion que nadie acepta no puede quemar un
 *    correlativo fiscal. Y el par `(series_id, number)` es UNIQUE, como la
 *    reserva que lo respalda: un numero no se repite dentro de una serie.
 *  - `reference_no`: la forma que ve el cliente ("COT-000001"). Es la
 *    representacion del numero, no su identidad: la identidad es el
 *    identificador de la fila y la unicidad que importa es la de
 *    `(series_id, number)`.
 *  - `status`: `issued` (emitida, esperando que el cliente la acepte) y
 *    `accepted` (aceptada: ya es una venta). LA CADUCIDAD NO ES UN ESTADO: es
 *    una fecha, y una cotizacion caducada se puede convertir igual.
 *  - `valid_until`: LA FECHA DE VALIDEZ, DECLARADA AL CREARLA.
 *  - `sale_id`: la VENTA que salio de ella. Sin ese enlace, "esta cotizacion"
 *    y "esta venta" serian dos hechos que nadie puede juntar.
 *
 * Y LOS IMPORTES son `numeric(25,4)`: los mismos que las columnas de la
 * venta, y el dinero es `BigDecimal` en el codigo, nunca `float`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();

            // LA TIENDA ES PARTE DE LA IDENTIDAD: una cotizacion es de una
            // tienda, y el cajero de otra no la ve ni la puede cobrar.
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();

            // EL CLIENTE: una cotizacion es un documento PARA EL CLIENTE. Y no
            // se puede borrar con una cotizacion encima: una oferta sin
            // destinatario no es una oferta.
            $table->foreignId('customer_id')->index()->constrained('customers')->restrictOnDelete();

            // LA SERIE DE LAS COTIZACIONES: la que reparte SU numero, que no
            // es el correlativo fiscal.
            $table->foreignId('series_id')->index()->constrained('fiscal_series')->restrictOnDelete();

            // EL NUMERO dentro de su serie. Un numero no se repite dentro de
            // una serie, y el par es la identidad de la numeracion.
            $table->unsignedBigInteger('number');
            $table->unique(['series_id', 'number']);

            // La clave LOGICA: la que ve el cliente ("COT-000001").
            $table->string('reference_no', 100);

            // EL CICLO DE VIDA: `issued` (emitida) y `accepted` (aceptada: ya
            // es una venta). La caducidad NO es un estado: es una fecha.
            $table->enum('status', ['issued', 'accepted'])->default('issued');

            // El dia de NEGOCIO de la tienda en que se emitio: el reloj del
            // mostrador es el de la tienda, no el del servidor.
            $table->date('business_date');

            // El INSTANTE en que se emitio.
            $table->timestampTz('issued_at');

            // LA FECHA DE VALIDEZ: la que declara quien la crea.
            $table->date('valid_until')->index();

            // La NOTA que escribe el cajero.
            $table->text('notes')->nullable();

            // La VENTA que salio de ella: la trazabilidad de "esta cotizacion
            // acabo siendo esta venta".
            $table->foreignId('sale_id')->nullable()->index()->constrained('sales')->nullOnDelete();

            // Quien la emitio: una persona del equipo.
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();

            // La linea cuelga de la cotizacion: borrar la cotizacion se lleva
            // sus lineas (una cotizacion sin lineas no es una cotizacion).
            $table->foreignId('quotation_id')->index()->constrained('quotations')->cascadeOnDelete();

            // El producto NO se puede borrar con una cotizacion encima: la
            // cotizacion es la prueba de que se ofrecio.
            $table->foreignId('product_id')->index()->constrained('products')->restrictOnDelete();

            // LA CANTIDAD y el PRECIO CONGELADO: el precio unitario es el del
            // momento de cotizar, y es el que se cobra. Una cotizacion es un
            // COMPROMISO de precio, no una cortesia.
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_price', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
    }
};
