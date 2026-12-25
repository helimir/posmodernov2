<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F3-65-a1 — EL ESTADO de los maestros del catalogo.
 *
 * `categories`, `brands`, `units` y `boxes` NO tenian estado: eran cuatro
 * selectores, y la unica forma de quitar una fila era el SQL (o borrarla, que
 * arrastra su historia).
 *
 * Y AHORA TIENEN `is_active`: un maestro que se usa NO SE BORRA, SE APAGA
 * (ADR-0004: el v2 no borra hechos). La columna es la que falta DE VERDAD:
 * sin ella, "apagar" no tiene donde vivir.
 *
 * Y SOLO EN LOS CUATRO MAESTROS: `payment_methods` NO la lleva, porque su
 * estado es POR TIENDA (el vinculo `payment_method_stores.status`, que es lo
 * que lee la caja) y su maestro es global. Un maestro global con un estado
 * global y un vinculo por tienda son DOS estados, y aqui solo se apaga el
 * maestro.
 */
return new class extends Migration
{
    /**
     * LOS CUATRO MAESTROS del catalogo: los que se administran.
     *
     * @var list<string>
     */
    private const MAESTROS = ['categories', 'brands', 'units', 'boxes'];

    public function up(): void
    {
        foreach (self::MAESTROS as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                // El maestro nace ACTIVO: un maestro nuevo se ofrece.
                $table->boolean('is_active')->default(true);
            });
        }
    }

    public function down(): void
    {
        foreach (self::MAESTROS as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropColumn('is_active');
            });
        }
    }
};
