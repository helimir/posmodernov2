<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M38 — las EQUIVALENCIAS del catalogo del legacy.
 *
 * EL PROBLEMA que esta tabla resuelve: el legacy siembra su catalogo PROPIO
 * (las categorias de gasto, los ingresos y las formas de pago) en INGLES, y el
 * v2 lo tiene en ESPANOL. Copiar el texto del legacy seria meter un nombre
 * ingles en la interfaz del v2, que es un DEFECTO: el nombre que ve la
 * persona que usa la tienda es del v2.
 *
 * Y LA TABLA es la equivalencia: de la fila del legacy (su TABLA y su CODIGO)
 * a la fila del v2 (su TABLA y su CODIGO). La direccion es legacy -> destino,
 * como en `legacy_translation_map`.
 *
 * Y EL MAPA ES DATO AUDITABLE, NO CODIGO (ADR-0006): se ajusta sembrando
 * filas, sin desplegar. Un `if ($tabla === 'expense_categorys')` en el
 * codigo seria un defecto, y el que decide que una categoria de gasto del
 * legacy es esta del v2 es el MANTENEDOR, no el codigo.
 *
 * `new_table`/`new_code` a NULL significan "esta fila del legacy NO se
 * traslada": el legacy tiene filas que aqui no existen (los estados internos
 * de sus acciones, por ejemplo), y "no hay equivalente" es una respuesta
 * valida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_catalogue_equivalences', function (Blueprint $table) {
            $table->id();
            // La TABLA del legacy: la fila que se traduce.
            $table->string('legacy_table', 50);
            // El CODIGO del legacy: la clave natural de esa fila.
            $table->string('legacy_code', 100);
            // La TABLA del v2: a donde se traduce.
            $table->string('new_table', 50)->nullable();
            // El CODIGO del v2: la clave natural de la fila de destino.
            $table->string('new_code', 100)->nullable();
            // POR QUE: la equivalencia es una decision, y la decision se
            // explica.
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['legacy_table', 'legacy_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_catalogue_equivalences');
    }
};
