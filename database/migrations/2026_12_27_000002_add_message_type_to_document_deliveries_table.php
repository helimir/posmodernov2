<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M54 — EL ACUSE LLEVA EL TIPO DE MENSAJE.
 *
 * Y LA DEUDA que esta migracion cierra, con su nombre: "EL AVISO DE LA
 * CADUCIDAD NO EXISTE (y necesita decidir la clave del acuse: `document_deliveries`
 * es una fila por documento y canal, asi que un segundo mensaje a la misma
 * persona por el mismo canal necesita una segunda fila)".
 *
 * Y LA CLAVE DEL ACUSE, DECIDIDA: *el acuse es una fila por (documento,
 * canal, mensaje)*. El TIPO DE MENSAJE entra en la clave, y no el CANAL:
 *
 *  - el CANAL es el TRANSPORTE (el correo), y los dos mensajes del alta van
 *    por el correo. Fabricar un canal nuevo ("el correo de la caducidad")
 *    seria una MENTIRA en la fila, y ademas partiria en dos la pregunta que
 *    el acuse existe para responder ("¿llego el correo a esta persona?");
 *  - el DOCUMENTO es la fila de la que habla el mensaje (la solicitud de
 *    alta), y sigue siendo la misma: `document_type` y `document_id` no
 *    cambian de meaning. Renombrar el tipo para que quepa el segundo
 *    mensaje dejaria un puntero a una fila que no existe;
 *  - el MENSAJE es lo que falta: un documento puede tener VARIOS mensajes
 *    por el mismo canal (el aviso del alta y el aviso de su caducidad), y
 *    cada uno necesita su fila para decir SI LLEGO.
 *
 * Y LA BASE DE DATOS SIGUE SIENDO LA RED: el indice unico pasa a ser
 * (documento, canal, mensaje), asi que dos mensajes DISTINTOS del mismo
 * documento por el mismo canal no se pisan, y el MISMO mensaje no se puede
 * encolar dos veces.
 *
 * Y LA COLUMNA NO TIENE VALOR POR DEFECTO: se quita el que lleva la migracion
 * que la anade, para que un acuse que no diga que mensaje es NO SE PUEDA
 * ESCRIBIR. El acuse siempre dice cual es.
 *
 * Y LOS ACUSES QUE YA EXISTEN son todos del aviso del alta: es el unico que
 * hay, y por eso su tipo de mensaje es `registration`.
 *
 * Y LA VUELTA ATRAS TIENE UNA GUARDIA (F3-76): si hay dos mensajes del mismo
 * documento por el mismo canal, la clave de tres columnas no los puede
 * guardar, y la fila de mas es un hecho escrito (no se borra). Asi que la
 * vuelta atras RECHAZA y dice que fila lo impide y que hay que archivarla
 * antes, en vez de dejar que PostgreSQL falle con un error de clave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_deliveries', function (Blueprint $table): void {
            // El TIPO DEL MENSAJE: que mensaje es el que se entrega (el aviso
            // del alta, el aviso de la caducidad, el correo de la
            // cotizacion...). Es la tercera dimension de la clave.
            $table->string('message_type', 40)->default('')->after('channel');
        });

        // LOS ACUSES QUE HAY son todos del aviso del alta: es el unico
        // adopter que existe. Los que se escribieron antes de esta
        // migracion no pueden decir que mensaje es, y su unico mensaje
        // posible es el del alta.
        DB::statement("UPDATE document_deliveries SET message_type = 'registration' WHERE message_type = ''");

        // Y EL VALOR POR DEFECTO SE QUITA: un acuse sin tipo de mensaje no
        // se puede escribir.
        DB::statement('ALTER TABLE document_deliveries ALTER COLUMN message_type DROP DEFAULT');

        // LA CLAVE NUEVA: un acuse por (documento, canal, mensaje).
        DB::statement('ALTER TABLE document_deliveries DROP CONSTRAINT document_deliveries_document_type_document_id_channel_unique');
        DB::statement('ALTER TABLE document_deliveries ADD CONSTRAINT document_deliveries_document_type_document_id_channel_message_type_unique UNIQUE (document_type, document_id, channel, message_type)');
    }

    public function down(): void
    {
        // LA GUARDIA (F3-76): dos mensajes del mismo documento por el mismo
        // canal NO caben en la clave de tres columnas, y la fila de mas es un
        // HECHO escrito: no se borra. Asi que la vuelta atras dice QUE lo
        // impide y QUE hay que hacer antes (archivarla), en vez de dejar que
        // PostgreSQL falle con un error de clave que no dice nada.
        //
        // Y LA GUARDIA VA ANTES de tocar nada: una vuelta atras rechazada
        // deja la base como estaba.
        $repetidos = DB::select(<<<'SQL'
            SELECT document_type, document_id, channel, count(*) AS mensajes
            FROM document_deliveries
            GROUP BY document_type, document_id, channel
            HAVING count(*) > 1
            ORDER BY document_type, document_id, channel
            SQL);

        if ($repetidos !== []) {
            $filas = [];

            foreach ($repetidos as $repetido) {
                $filas[] = sprintf(
                    '%s #%d por %s (%d mensajes)',
                    (string) $repetido->document_type,
                    (int) $repetido->document_id,
                    (string) $repetido->channel,
                    (int) $repetido->mensajes,
                );
            }

            throw new RuntimeException(
                'El acuse no se puede volver atras: hay dos mensajes del mismo documento por el mismo canal ('
                .implode(', ', $filas).'). La fila de mas es un HECHO escrito y no se borra: la vuelta atras '
                .'necesita que la fila repetida este archivada antes.'
            );
        }

        DB::statement('ALTER TABLE document_deliveries DROP CONSTRAINT IF EXISTS document_deliveries_document_type_document_id_channel_message_type_unique');

        Schema::table('document_deliveries', function (Blueprint $table): void {
            $table->dropColumn('message_type');
        });

        // Y LA CLAVE VIEJA: un acuse por (documento, canal). Ojo: si hay dos
        // mensajes del mismo documento por el mismo canal, la vuelta atras
        // no cabe, y por eso esta migracion NO se deshace sola: la fila de
        // mas es un hecho escrito.
        DB::statement('ALTER TABLE document_deliveries DROP CONSTRAINT IF EXISTS document_deliveries_document_type_document_id_channel_unique');
        DB::statement('ALTER TABLE document_deliveries ADD CONSTRAINT document_deliveries_document_type_document_id_channel_unique UNIQUE (document_type, document_id, channel)');
    }
};
