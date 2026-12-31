<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M62 — LA PLANTILLA DEL SMS TIENE SU TEXTO.
 *
 * Y POR QUE EL TEXTO NO ESTA EN EL CATALOGO DE LA I18N: ese catalogo es el
 * del OPERADOR (el idioma es del usuario, segun el §3.5 del mapa del legacy), y
 * el texto del mensaje no lo lee el operador: lo lee el CLIENTE de la tienda.
 * Un mensaje escrito en el idioma del operador es un mensaje en el idioma
 * equivocado.
 *
 * Y POR QUE ESTA EN LA TABLA DE LAS PLANTILLAS y no en un fichero: la
 * plantilla ES un dato del catalogo (su familia y su identificador ya estan
 * ahi), y su texto es lo que la hace ser una plantilla. Sin texto, una
 * plantilla es un nombre.
 *
 * Y EL TEXTO ES DE LA TIENDA, no del usuario: lo manda el mismo tipo de dato
 * que el resto del catalogo de la tienda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('message_templates', function (Blueprint $table) {
            // EL TEXTO de la plantilla, con sus marcadores (`{{customer_name}}`).
            $table->text('body')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropColumn('body');
        });
    }
};
