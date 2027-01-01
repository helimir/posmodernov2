<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M63 - EL PROVEEDOR DEL PRODUCTO Y EL DE LA LINEA DE VENTA.
 *
 * Y POR QUE HAY DOS COLUMNAS y no una ✗: el producto tiene el proveedor que
 * lo trae (su proveedor POR DEFECTO ✗), y la linea de venta guarda el
 * proveedor **en el momento de la venta** ✗ ✗.
 *
 * Y POR QUE LA LINEA DE VENTA LO GUARDA ✗: porque el proveedor del producto
 * puede cambiar MAÑANA ✗, y un informe que reescribiera la historia al leer
 * el producto daria una respuesta distinta cada dia ✗ ✗. La linea de venta es
 * un HECHO ✗ (ADR-0004 ✗): lo que se vendio y de quien ✗, y eso no se
 * reescribe ✗ ✗.
 *
 * Y POR QUE LA COLUMNA DE LA LINEA NO SE BORRA CON EL PROVEEDOR ✗: una linea
 * de venta sin proveedor es una venta que el dueño no puede atribuir ✗, y una
 * venta sin atribuir no se puede defender ✗ ✗.
 *
 * Y EL PRODUCTO SI PUEDE PERDERLO ✗: el proveedor se va y el producto se
 * queda (sin proveedor hasta que se le ponga otro ✗) ✗.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // EL PROVEEDOR POR DEFECTO del producto: de quien se compra este
            // producto cuando hay que reponerlo.
            $table->foreignId('supplier_id')->nullable()->index()->constrained('suppliers')->nullOnDelete();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            // LA INSTANTANEA: el proveedor del producto en el momento de la
            // venta. No se borra con el proveedor: es un hecho.
            $table->foreignId('supplier_id')->nullable()->index()->constrained('suppliers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
