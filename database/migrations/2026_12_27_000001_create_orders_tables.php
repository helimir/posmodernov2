<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33 — el PEDIDO: la tabla propia, con su numero y su maquina de estados.
 *
 * REGLA que fija esta migracion: *el pedido es un documento COMERCIAL con
 * estructura PROPIA, y su maquina de estados es SUYA*.
 *
 * Y POR QUE SE BORRA LA TRADA MUERTA DE M17 Y SE VUELVE A CREAR: la M17 creo
 * `orders` + `order_items` + `order_totals` como la version del v2 de las
 * tablas del legacy. NUNCA las uso NINGUN codigo: eran el ESQUEMA sin la
 * FUNCION, y su forma es justo la que el pedido del v2 NO tiene (los estados
 * `draft/confirmed/cancelled` son los de la cotizacion, no los del pedido; no
 * hay serie, ni numero, ni fecha de negocio, ni venta, ni quien lo hizo).
 *
 * Y DEJARLAS SERIA TENER DOS FORMAS PARA LA MISMA TABLA: la que vaya despues
 * usara la que encuentre. Es el mismo motivo por el que M29 se llevo la
 * trida del pedido en espera y M31 la de las cotizaciones. Y LA TERCERA TABLA
 * (`order_totals`) SE VA CON LAS OTRAS: un total guardado aparte del motor de
 * impuestos es una segunda verdad, y las dos divergen.
 *
 * Y EL NUMERO DEL PEDIDO SALE DE SU PROPIA SERIE (el papel `order`), y no de
 * la serie fiscal del documento: un pedido no es un documento fiscal, y un
 * pedido que nadie convierte no puede quemar un correlativo fiscal (ADR-0001:
 * el numero emitido no vuelve). Por eso esta migracion ABRE UN PAPEL MAS en
 * `fiscal_series`, igual que hizo M30 con el de las cotizaciones.
 *
 * Y LA MAQUINA DE ESTADOS ES DE CUATRO, Y ESTA ESCRITA EN EL ESQUEMA:
 * `placed` (recibido), `confirmed` (confirmado), `converted` (convertido en
 * venta) y `cancelled` (cancelado, con su motivo). Los dos ultimos son
 * TERMINALES: un pedido convertido es una venta, y un pedido cancelado es un
 * hecho cerrado. NO hay estado `draft`: un pedido RECIBIDO ya esta recibido.
 *
 * Y CADA ESCRITURA QUEDA ANOTADA: `created_by` (quien lo pidio),
 * `confirmed_by` (quien lo confirmo), `cancelled_by` (quien lo cancelo) y
 * `converted_by` (quien lo facturo), con el motivo de la cancelacion y el
 * `sale_id` de la conversion. Un pedido que no se puede atribuir a nadie no se
 * puede defender.
 *
 * Y NO HAY BORRADO: un pedido se cancela, no se borra (ADR-0007).
 */
return new class extends Migration
{
    public function up(): void
    {
        // LA TRADA MUERTA de M17: primero las que dependen, y luego la que
        // es su padre.
        Schema::dropIfExists('order_totals');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');

        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            // LA TIENDA ES PARTE DE LA IDENTIDAD: un pedido es de una tienda, y
            // el cajero de otra no lo ve ni lo puede facturar.
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();

            // EL CLIENTE: el pedido es un compromiso CON alguien. Y no se
            // puede borrar con un pedido encima: un pedido sin destinatario
            // no es un pedido.
            $table->foreignId('customer_id')->index()->constrained('customers')->restrictOnDelete();

            // LA SERIE DE LOS PEDIDOS: la que reparte SU numero, que no es el
            // correlativo fiscal.
            $table->foreignId('series_id')->index()->constrained('fiscal_series')->restrictOnDelete();

            // El NUMERO dentro de su serie. Un numero no se repite dentro de
            // una serie, y el par es la identidad de la numeracion.
            $table->unsignedBigInteger('number');
            $table->unique(['series_id', 'number']);

            // La clave LOGICA: la que ve el cliente ("PED-000001").
            $table->string('reference_no', 100);

            // LA MAQUINA DE ESTADOS DEL PEDIDO, PROPIA. `placed` es el
            // unico estado de entrada, y `converted` y `cancelled` son
            // terminales.
            $table->enum('status', ['placed', 'confirmed', 'converted', 'cancelled'])->default('placed');

            // El dia de NEGOCIO de la tienda en que se recibio: el reloj del
            // mostrador es el de la tienda, no el del servidor.
            $table->date('business_date');

            // El INSTANTE en que se recibio el pedido.
            $table->timestampTz('placed_at');

            // LA CONFIRMACION: cuando el negocio se compro el compromiso, y
            // quien lo confirmo.
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->index()->constrained('users')->nullOnDelete();

            // LA CANCELACION: cuando se cerro, quien la ordeno y por que. Un
            // pedido cerrado sin motivo es un pedido que nadie sabe por que
            // se cerro.
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();

            // LA CONVERSION: cuando se facturo, quien lo facturo y QUE VENTA
            // salio de el. Sin ese enlace, "este pedido" y "esta venta" serian
            // dos hechos que nadie puede juntar.
            $table->timestampTz('converted_at')->nullable();
            $table->foreignId('converted_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->index()->constrained('sales')->nullOnDelete();

            // La NOTA que escribe quien lo recibe.
            $table->text('notes')->nullable();

            // Quien lo recibio: una persona del equipo.
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();

            // La linea cuelga del pedido.
            $table->foreignId('order_id')->index()->constrained('orders')->cascadeOnDelete();

            // El producto NO se puede borrar con un pedido encima: el pedido
            // es la prueba de que se pidio.
            $table->foreignId('product_id')->index()->constrained('products')->restrictOnDelete();

            // LA CANTIDAD y el PRECIO CONGELADO: el precio unitario es el del
            // momento de pedir, y es el que se cobra. Un pedido es un
            // COMPROMISO de precio.
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_price', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);

            $table->timestamps();
        });

        $this->cambiaElPapel('fiscal_series');
        $this->cambiaElPapel('fiscal_document_reservations');
    }

    public function down(): void
    {
        $this->cambiaElPapel('fiscal_series', false);
        $this->cambiaElPapel('fiscal_document_reservations', false);

        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');

        // Y LA TRADA DE M17 vuelve: una migracion que no se puede deshacer es
        // una migracion que no se puede deshacer.
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->index()->constrained('stores')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->index()->constrained('customers')->nullOnDelete();
            $table->string('reference_no', 100)->nullable();
            $table->date('date');
            $table->enum('status', ['draft', 'confirmed', 'cancelled'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->index()->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 25, 4)->default(0);
            $table->decimal('unit_price', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('order_totals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->decimal('sub_total', 25, 4)->default(0);
            $table->decimal('discount', 25, 4)->default(0);
            $table->decimal('tax_total', 25, 4)->default(0);
            $table->decimal('grand_total', 25, 4)->default(0);
            $table->timestamps();
        });
    }

    /**
     * CAMBIA el conjunto cerrado de papeles de una tabla.
     *
     * @param  bool  $conPedido  Si el papel `order` entra o sale.
     */
    private function cambiaElPapel(string $tabla, bool $conPedido = true): void
    {
        $papeles = ['document', 'control', 'retention_receipt', 'quotation'];

        if ($conPedido) {
            $papeles[] = 'order';
        }

        $valores = array_map(
            static fn (string $papel): string => "'".$papel."'::character varying",
            $papeles
        );

        DB::statement('ALTER TABLE '.$tabla.' DROP CONSTRAINT '.$tabla.'_series_role_check');
        DB::statement(
            'ALTER TABLE '.$tabla.' ADD CONSTRAINT '.$tabla.'_series_role_check'
            .' CHECK (series_role::text = ANY (ARRAY['.implode(',', $valores).']))'
        );
    }
};
