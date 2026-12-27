<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55 — LOS DOS ACUSES SON UNO: el acuse fiscal se muda a la tabla general.
 *
 * LA DEUDA con nombre que esta migracion cierra: *"EL ACUSE ESTA PARTIDO:
 * `fiscal_document_deliveries` (los documentos fiscales) y `document_deliveries`
 * (el general) son dos tablas"*.
 *
 * Y POR QUE IMPORTA: el acuse es UNA cosa (¿llego esto a esta persona por
 * este canal con este mensaje?). Con dos tablas hay DOS VERDADES, dos
 * append-only, y el correo de la cotizacion (que sigue sin acuse) tiene que
 * elegir una: si elige la general, el fiscal y el correo quedan en tablas
 * distintas, y nadie puede preguntar por las dos a la vez.
 *
 * LA TABLA QUE SOBREVIVE es la GENERAL (`document_deliveries`), con sus CUATRO
 * ejes: `document_type` (que tabla es), `document_id` (que fila), `channel`
 * (el TRANSPORTE) y `message_type` (que mensaje).
 *
 * Y LAS FILAS DEL ACUSE FISCAL SE MUEVEN, no se inventan ni se pierden: cada
 * una pasa a la tabla general con SU tipo de documento (`fiscal_document`) y
 * SU tipo de mensaje (`receipt`), y con su estado, sus intentos, su lease y
 * sus instantes intactos. Un `sent` del acuse fiscal sigue siendo un `sent`
 * (un hecho), y ahora lo dice la tabla que lo dice de todos.
 *
 * Y LA TABLA VIEJA DEJA DE EXISTIR: un acuse es una cosa, y una cosa vive en
 * una tabla.
 *
 * Y LA VUELTA ATRAS: la tabla fiscal vuelve a existir y las filas del primer
 * envio vuelven a ella. Los REENVIOS (que son un SEGUNDO mensaje del mismo
 * documento por el mismo canal) NO caben en la clave de tres columnas de la
 * tabla vieja: se quedan en la general, que es donde siguen siendo un hecho
 * escrito. Y la clave de cuatro ejes NO se toca aqui: es de la migracion del
 * tipo de mensaje (F3-75a), y su vuelta atras es la suya (con su guardia:
 * la fila repetida tiene que estar archivada antes, porque un hecho escrito
 * no se borra).
 */
return new class extends Migration
{
    public function up(): void
    {
        // EL ACUSE FISCAL SE MUEVE (no se copia y se borra, y no se inventa):
        // cada fila pasa a la tabla general con SU tipo de documento y SU tipo
        // de mensaje, y con su estado, sus intentos, su lease y sus instantes
        // intactos.
        //
        // Y SIN `ON CONFLICT`: si dos filas del acuse fiscal chocaran con una
        // de la tabla general, la migracion TIENE QUE FALLAR. Un `DO NOTHING`
        // dejaria un acuse sin escribir, y un acuse sin escribir es un hecho
        // que se pierde en silencio.
        DB::statement(<<<'SQL'
            INSERT INTO document_deliveries
                (document_type, document_id, channel, message_type, address, status, attempts,
                 lease_expires_at, sent_at, delivered_at, failed_at, failure_reason, created_at, updated_at)
            SELECT 'fiscal_document', fiscal_document_id, channel, 'receipt', address, status, attempts,
                   lease_expires_at, sent_at, delivered_at, failed_at, failure_reason, created_at, updated_at
            FROM fiscal_document_deliveries
            SQL);

        // Y LA TABLA VIEJA DEJA DE EXISTIR: un acuse es una cosa, y una cosa
        // vive en una tabla.
        Schema::dropIfExists('fiscal_document_deliveries');
    }

    public function down(): void
    {
        // 1. LA TABLA FISCAL VUELVE A EXISTIR, con su forma exacta (la clave
        //    de tres columnas: el documento y el canal).
        Schema::create('fiscal_document_deliveries', function (Blueprint $table): void {
            $table->id();

            // El COMPROBANTE entregado. Con cascada: un acuse sin comprobante
            // no es nada.
            $table->foreignId('fiscal_document_id')->index()->constrained('fiscal_documents')->cascadeOnDelete();

            // El CANAL: el transporte por el que se entrega.
            $table->string('channel', 30);

            // La DIRECCION: a quien se le entrega.
            $table->string('address', 255);

            // El ESTADO: el conjunto cerrado de los cinco desenlaces.
            $table->enum('status', ['pending', 'sending', 'sent', 'failed', 'dead']);

            // Los INTENTOS: cuantos veces se ha intentado la entrega.
            $table->unsignedInteger('attempts')->default(0);

            // El ALQUILER del acuse: mientras expira, un trabajo lo tiene.
            $table->timestampTz('lease_expires_at')->nullable();

            // El INSTANTE en que el transporte acepto el envio.
            $table->timestampTz('sent_at')->nullable();

            // El INSTANTE de la entrega REAL. NUNCA se escribe.
            $table->timestampTz('delivered_at')->nullable();

            // El INSTANTE del rechazo y su MOTIVO.
            $table->timestampTz('failed_at')->nullable();
            $table->text('failure_reason')->nullable();

            $table->timestamps();

            // UN acuse por documento y canal.
            $table->unique(['fiscal_document_id', 'channel']);
        });

        // Y EL CHECK DEL ESTADO: lo imposible no entra.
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

        // 2. LAS FILAS DEL ACUSE FISCAL VUELVEN A SU TABLA: las del PRIMER
        //    envio (el tipo de mensaje `receipt`), que caben en la clave de
        //    tres columnas.
        //
        //    Y LOS REENVIOS NO: un reenvio es un SEGUNDO mensaje del mismo
        //    documento por el mismo canal, y la clave de tres columnas no lo
        //    cabe. Se quedan en la tabla general (que si lo cabe), y no se
        //    pierden: un hecho escrito no se borra.
        DB::statement(<<<'SQL'
            INSERT INTO fiscal_document_deliveries
                (fiscal_document_id, channel, address, status, attempts, lease_expires_at,
                 sent_at, delivered_at, failed_at, failure_reason, created_at, updated_at)
            SELECT document_id, channel, address, status, attempts, lease_expires_at,
                   sent_at, delivered_at, failed_at, failure_reason, created_at, updated_at
            FROM document_deliveries
            WHERE document_type = 'fiscal_document' AND message_type = 'receipt'
            SQL);

        // 3. Y SALEN DE LA TABLA GENERAL. El acuse resuelto es un hecho y la
        //    base de datos prohibe borrarlo, asi que el trigger se apaga un
        //    momento (la fila ya esta en su tabla: no se pierde nada).
        DB::unprepared('DROP TRIGGER IF EXISTS document_deliveries_append_only ON document_deliveries');

        DB::statement(<<<'SQL'
            DELETE FROM document_deliveries
            WHERE document_type = 'fiscal_document' AND message_type = 'receipt'
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER document_deliveries_append_only
            BEFORE UPDATE OR DELETE ON document_deliveries
            FOR EACH ROW EXECUTE FUNCTION document_deliveries_append_only();
            SQL);
    }
};
