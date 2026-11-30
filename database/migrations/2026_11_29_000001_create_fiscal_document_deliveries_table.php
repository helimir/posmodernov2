<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M52 — la ENTREGA del comprobante al cliente: su token publico y su acuse.
 *
 * DOS COSAS EN UNA MIGRACION, Y SON LAS MISMAS: la PUERTA por la que el
 * cliente consulta su comprobante, y el ACUSE de lo que se le ha entregado.
 *
 * EL TOKEN PUBLICO (`fiscal_documents.public_token`) es una cadena opaca, de
 * 32 bytes aleatorios codificados en base64 (43 caracteres), DISTINTA en cada
 * documento. NO es una URL firmada (que caduca y hay que volver a pedir) ni
 * un numero de documento (que se adivina): el comprobante emitido no caduca
 * (arts. 18.9 y 18.10), asi que su consulta tampoco. Y es REVOCABLE: basta
 * con vaciar la columna.
 *
 * Y SE ACUNA AL CREAR EL BORRADOR, porque el QR va IMPRESO en el papel y el
 * papel se encola despues de la emision: un token que se acuña al emitir
 * seria un token que puede cambiar entre el papel y la consulta.
 *
 * `fiscal_documents.qr_url` YA EXISTIA (M22): es la URL ABSOLUTA de la
 * consulta, con `config('app.url')`. Y `qr_content` NO SE TOCA: sigue siendo el
 * QR FISCAL (el que declara el perfil, que hoy es nulo), porque el contenido
 * del QR viaja al payload ESC/POS y un destino sin soporte de QR rechazaria
 * el ticket entero. El QR DE CONSULTA es OPCIONAL y lo decide el DESTINO.
 *
 * EL ACUSE (`fiscal_document_deliveries`) es UNA FILA por documento y canal:
 * el estado de la entrega de ese comprobante por ese canal. Y el estado es
 * CINCO, y el esquema prohibe los imposibles:
 *
 *  - `pending`: la entrega esta decidida y todavia no se ha enviado;
 *  - `sending`: un trabajo ha reclamado el acuse y esta enviando. LLEVA
 *    LEASE (`lease_expires_at`), como los trabajos de impresion: si el
 *    proceso muere en pleno envio, el lease caduca y el acuse vuelve a estar
 *    disponible;
 *  - `sent`: el TRANSPORTE lo acepto. Y SOLO eso: no hay confirmacion de
 *    entrega, asi que `delivered_at` esta SIEMPRE en `null` y no existe un
 *    estado `delivered`. Un acuse que dice `delivered` sin confirmacion es
 *    una mentira, y el `CHECK` lo prohibe en la base de datos;
 *  - `failed`: el transporte lo rechazo, y el motivo queda escrito. Se
 *    reintenta, mientras no se agoten los intentos;
 *  - `dead`: se AGOTARON los intentos. El acuse NO se reintenta y no se
 *    pierde en silencio: queda escrito, con su motivo, a la vista.
 *
 * Y `attempts` cuenta los intentos: el reenvio es un intento mas del mismo
 * acuse, no un acuse nuevo (una fila por documento y canal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table): void {
            // El TOKEN de la consulta publica. Es NULLABLE: un documento que
            // todavia no se ha acuñado (uno anterior a esta migracion) no
            // tiene token, y el indice UNIQUE lo admite porque en PostgreSQL
            // los NULL son distintos entre si.
            $table->string('public_token', 64)->nullable()->unique()->after('qr_url');
        });

        Schema::create('fiscal_document_deliveries', function (Blueprint $table): void {
            $table->id();

            // El COMPROBANTE entregado. Con cascada: un acuse sin comprobante
            // no es nada.
            $table->foreignId('fiscal_document_id')->index()->constrained('fiscal_documents')->cascadeOnDelete();

            // El CANAL: el transporte por el que se entrega. Hoy solo hay uno
            // (el correo), pero el acuse lo dice, y asi el sistema no tiene
            // que adivinarlo.
            $table->string('channel', 30);

            // La DIRECCION: a quien se le entrega. Es el dato del cliente, y
            // se copia aqui para que el acuse diga a quien se le mando, y no
            // solo que hubo un envio.
            $table->string('address', 255);

            // El ESTADO: el conjunto cerrado de los cinco desenlaces.
            $table->enum('status', ['pending', 'sending', 'sent', 'failed', 'dead']);

            // Los INTENTOS: cuantos veces se ha intentado la entrega. El
            // reenvio es un intento mas del mismo acuse.
            $table->unsignedInteger('attempts')->default(0);

            // El ALQUILER del acuse: mientras expira, un trabajo lo tiene. Es
            // lo MISMO que el de los trabajos de impresion (`print_jobs`): si
            // el proceso muere en pleno envio, el lease caduca y el acuse
            // vuelve a estar disponible para el reproductor.
            $table->timestampTz('lease_expires_at')->nullable();

            // El INSTANTE en que el transporte acepto el envio.
            $table->timestampTz('sent_at')->nullable();

            // El INSTANTE de la entrega REAL. NUNCA se escribe: no hay
            // confirmacion de entrega (el transporte por defecto es el
            // registro), y un `delivered` sin confirmacion es una mentira.
            $table->timestampTz('delivered_at')->nullable();

            // El INSTANTE del rechazo y su MOTIVO: un fallo sin motivo no se
            // puede corregir.
            $table->timestampTz('failed_at')->nullable();
            $table->text('failure_reason')->nullable();

            $table->timestamps();

            // UN acuse por documento y canal: el estado de la entrega de ese
            // comprobante por ese canal, con sus intentos dentro.
            $table->unique(['fiscal_document_id', 'channel']);
        });

        // EL CHECK DEL ESTADO: lo imposible no entra.
        //
        // Y EN particular `delivered_at` esta SIEMPRE en `null`: no hay
        // confirmacion de entrega, asi que no hay estado `delivered` que
        // pueda justificarla. El `sent` dice lo que el transporte sabe.
        //
        // Y EL LEASE SOLO EXISTE EN `sending`: un acuse en espera o en
        // reposo no lo tiene nadie.
        DB::statement(<<<'SQL'
            ALTER TABLE fiscal_document_deliveries ADD CONSTRAINT fiscal_document_deliveries_one_outcome CHECK (
                (
                    status = 'pending'
                    AND sent_at IS NULL AND delivered_at IS NULL
                    AND failed_at IS NULL AND failure_reason IS NULL
                    AND lease_expires_at IS NULL
                ) OR (
                    status = 'sending'
                    AND sent_at IS NULL AND delivered_at IS NULL
                    AND failed_at IS NULL AND failure_reason IS NULL
                    AND lease_expires_at IS NOT NULL
                ) OR (
                    status = 'sent'
                    AND sent_at IS NOT NULL AND delivered_at IS NULL
                    AND failed_at IS NULL AND failure_reason IS NULL
                    AND lease_expires_at IS NULL
                ) OR (
                    status = 'failed'
                    AND sent_at IS NULL AND delivered_at IS NULL
                    AND failed_at IS NOT NULL AND failure_reason IS NOT NULL
                    AND lease_expires_at IS NULL
                ) OR (
                    status = 'dead'
                    AND sent_at IS NULL AND delivered_at IS NULL
                    AND failed_at IS NOT NULL AND failure_reason IS NOT NULL
                    AND lease_expires_at IS NULL
                )
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_document_deliveries');

        Schema::table('fiscal_documents', function (Blueprint $table): void {
            $table->dropUnique(['public_token']);

            $table->dropColumn('public_token');
        });
    }
};
