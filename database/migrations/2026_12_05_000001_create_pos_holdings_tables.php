<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M28 — el PEDIDO EN ESPERA de la caja: dos tablas.
 *
 * REGLA que fija esta migracion: *el pedido en espera son DOS tablas, y el
 * precio unitario es DEL ITEM*.
 *
 * El legacy tenia tres (`holding_info`, `holding_item` y `holding_price`), y la
 * tercera existia porque el precio vivia APARTE de la linea. Aqui el precio
 * unitario es de la linea, asi que la tercera tabla no tiene nada que
 * guardar: una tabla de totales que no guarda ningun total es una tabla que
 * solo invite a desincronizarse.
 *
 * Y LO QUE NO HAY EN ESTAS TABLAS, Y POR QUE:
 *
 *  - NO HAY NUMERO DE DOCUMENTO, NI DE CONTROL: un pedido en espera no es una
 *    venta, y un numero reservado por un pedido que no se cobra es un numero
 *    quemado (ADR-0001).
 *  - NO HAY ESTADO DE STOCK: apartar un pedido NO reserva mercaderia. El
 *    stock lo consume la VENTA, con su FIFO y su traza de lotes.
 *  - NO HAY TOTALES: el total con impuesto lo calcula el motor en el cobro, y
 *    un total guardado aparte del motor es una segunda verdad.
 *
 * Y LOS IMPORTES son `numeric(25,4)`: los mismos que las columnas de la venta,
 * y el dinero es `BigDecimal` en el codigo, nunca `float`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_holdings', function (Blueprint $table) {
            $table->id();

            // LA TIENDA ES PARTE DE LA IDENTIDAD: un pedido en espera es de
            // una tienda, y el cajero de otra no lo ve.
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();

            // El cliente es OPCIONAL: el cliente que "vuelve en un momento" es
            // muchas veces alguien que todavia no ha dado su nombre.
            $table->foreignId('customer_id')->nullable()->index()->constrained('customers')->nullOnDelete();

            // La clave LOGICA del pedido: la que ve el cajero. Se escribe con
            // el id de la fila (`ESP-000012`), y por eso es UNICA.
            $table->string('reference_no', 100)->nullable()->unique();

            // La etiqueta que el cajero escribe ("vuelvo en un momento", el
            // nombre de quien vuelve). Es una etiqueta, no una clave: dos
            // pedidos pueden llamarse igual.
            $table->string('title', 255)->nullable();

            // EL CICLO DE VIDA: `held` (apartado), `resumed` (recuperado, y
            // sigue siendo recuperable), `completed` (cobrado) y `discarded`
            // (el cliente se lo lleva sin comprar).
            $table->enum('status', ['held', 'resumed', 'completed', 'discarded'])->default('held');

            // El dia de NEGOCIO de la tienda en que se aparta: el reloj del
            // mostrador es el de la tienda, no el del servidor.
            $table->date('business_date');

            // LA CADUCIDAD: un pedido apartado hace dias es basura. Vive el
            // dia en que se aparta y el dia siguiente.
            $table->date('expires_on')->index();

            // La VENTA que lo consumio: la trazabilidad de "este pedido en
            // espera acabo siendo esta venta".
            $table->foreignId('sale_id')->nullable()->index()->constrained('sales')->nullOnDelete();

            // Quien lo aparto: una persona del equipo.
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });

        Schema::create('pos_holding_items', function (Blueprint $table) {
            $table->id();

            // La linea cuelga del pedido: borrar el pedido se lleva sus
            // lineas (un pedido sin lineas no es un pedido).
            $table->foreignId('holding_id')->index()->constrained('pos_holdings')->cascadeOnDelete();

            // El producto NO se puede borrar con un pedido en espera encima:
            // el pedido en espera es la prueba de que se vendio.
            $table->foreignId('product_id')->index()->constrained('products')->restrictOnDelete();

            // LA CANTIDAD y EL PRECIO CONGELADO: el precio unitario es el del
            // momento de apartar, y al recuperar se avisa si el actual es otro.
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_price', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_holding_items');
        Schema::dropIfExists('pos_holdings');
    }
};
