<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M53 — EL ACUSE de la entrega de un documento por un canal.
 *
 * UNA TABLA, UNA FILA POR (DOCUMENTO, CANAL): el estado de la entrega de ese
 * documento por ese canal, con sus intentos dentro. Y es GENERAL: el acuse
 * habla de un `document_type` y un `document_id`, no de una tabla concreta.
 * Hoy lo usa el aviso del alta; mañana lo adoptara el correo de la
 * cotizacion, sin tocar el acuse.
 *
 * Y EL ESTADO ES CINCO, y el esquema prohibe los imposibles:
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
 * Y EL ACUSE ES APPEND-ONLY: un acuse RESUELTO (`sent` o `dead`) es un
 * HECHO —se intento, con que resultado— y los hechos no se editan. Lo
 * prohibe la BASE DE DATOS, con un trigger, como el de `audit_logs`: una
 * regla que solo vive en la aplicacion la puede saltar el codigo que la
 * escribe. Y un acuse NUNCA se borra: se archiva, si alguna vez hace falta,
 * y eso es otro trabajo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_deliveries', function (Blueprint $table): void {
            $table->id();

            // EL DOCUMENTO: el tipo (que tabla es) y su identificador. Es
            // POLIMORFICO a proposito: el acuse es general, y el tipo es lo
            // que dice de que documento se trata.
            $table->string('document_type', 40);
            $table->unsignedBigInteger('document_id');

            // El CANAL: el transporte por el que se entrega. Hoy solo hay uno
            // (el correo), pero el acuse lo dice, y asi el sistema no tiene
            // que adivinarlo.
            $table->string('channel', 30);

            // La DIRECCION: a quien se le entrega. Es el dato del
            // destinatario, y se copia aqui para que el acuse diga a quien se
            // le mando, y no solo que hubo un envio.
            $table->string('address', 255);

            // El ESTADO: el conjunto cerrado de los cinco desenlaces.
            $table->enum('status', ['pending', 'sending', 'sent', 'failed', 'dead']);

            // Los INTENTOS: cuantos veces se ha intentado la entrega. El
            // reenvio es un intento mas del mismo acuse, no un acuse nuevo.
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
            // documento por ese canal, con sus intentos dentro.
            $table->unique(['document_type', 'document_id', 'channel']);

            // Y la BUSQUEDA del reproductor: los acuses de un documento.
            $table->index(['document_type', 'document_id']);
        });

        // EL CHECK DEL ESTADO: lo imposible no entra.
        //
        // Y en particular `delivered_at` esta SIEMPRE en `null`: no hay
        // confirmacion de entrega, asi que no hay estado `delivered` que
        // pueda justificarla. El `sent` dice lo que el transporte sabe.
        //
        // Y EL LEASE SOLO EXISTE EN `sending`: un acuse en espera o en
        // reposo no lo tiene nadie.
        DB::statement(<<<'SQL'
            ALTER TABLE document_deliveries ADD CONSTRAINT document_deliveries_one_outcome CHECK (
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

        // EL ACUSE ES APPEND-ONLY: un acuse resuelto es un HECHO, y un hecho
        // no se edita ni se borra.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION document_deliveries_append_only() RETURNS trigger AS $$
            BEGIN
                -- EL BORRADO: un acuse no se borra. Se archiva, si alguna vez
                -- hace falta, y eso es otro trabajo con su propio patron.
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'document_deliveries es append-only: la operacion % no esta permitida', TG_OP
                        USING ERRCODE = 'restrict_violation';
                END IF;

                -- LA EDICION: solo mientras el acuse NO esta resuelto. Un
                -- acuse `pending` o `failed` todavia no es un hecho: es una
                -- entrega en curso, y se mueve. Uno `sent` o `dead` ya lo es,
                -- y un hecho no se reescribe.
                IF OLD.status IN ('sent', 'dead') THEN
                    RAISE EXCEPTION 'document_deliveries es append-only: un acuse resuelto es un hecho y no se edita'
                        USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER document_deliveries_append_only
            BEFORE UPDATE OR DELETE ON document_deliveries
            FOR EACH ROW EXECUTE FUNCTION document_deliveries_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS document_deliveries_append_only ON document_deliveries');
        DB::unprepared('DROP FUNCTION IF EXISTS document_deliveries_append_only()');

        Schema::dropIfExists('document_deliveries');
    }
};
