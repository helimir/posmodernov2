<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M61 — EL OUTBOX DEL SMS PUEDE RECLAMARSE, Y SU PREFIJO DE CREDENCIALES PUEDE
 * SER NULO.
 *
 * Y QUE HACE, Y POR QUE:
 *
 *  - **EL ALQUILER DEL RECLAMO**: `sms_messages` tiene los intentos (`attempts`,
 *    desde la M25) pero no tiene el LEASE, y sin lease un proceso que muere en
 *    pleno envio deja el mensaje en `sending` PARA SIEMPRE: un callejon sin
 *    salida. Es el mismo lease que usan los trabajos de impresion y el acuse de
 *    la entrega (`document_deliveries.lease_expires_at`).
 *
 *  - **EL ESTADO ES UNO DE LOS CINCO** (ADR-0009) y el esquema prohibe los
 *    imposibles: `pending`, `sending`, `sent`, `failed` y `dead`. Y el `CHECK`
 *    dice TAMBIEN que columnas van con cada estado (el "one outcome" del acuse
 *    de la entrega): el lease SOLO existe en `sending`, y un envio resuelto dice
 *    SIEMPRE lo que respondio el transporte (su identificador si lo acepto, su
 *    motivo si lo rechazo). Un fallo sin motivo no se puede corregir.
 *
 *  - **EL PREFIJO DE LAS CREDENCIALES PUEDE SER NULO**: el transporte local (el
 *    que escribe el envio en el registro y no sale a la red) NO tiene
 *    credenciales, y un prefijo en `null` es una configuracion **LEGITIMA**, no
 *    un olvido. Es lo que hace el canal fiscal local con su
 *    `credential_env_prefix` en `null` (`FiscalProviderSeeder`).
 *
 * Y LO QUE NO SE PORTA DEL LEGACY: su `sms_schedule` guardaba en cada fila el
 * tipo de persona (`people_type`), el tipo de SMS (`sms_type`) y el nombre de
 * la campana (`campaign_name`). El v2 no guarda DATOS del legacy: guarda
 * FUNCIONES. Lo que el SMS necesita es lo que dice el ADR-0009: el texto, el
 * destinatario, el estado y el resultado. Y el tipo de mensaje sigue VIVIENDO
 * en `message_template_id`.
 *
 * Y LA VUELTA ATRAS borra a los proveedores SIN prefijo: el transporte local
 * NACIO con esta migracion (sin ella su prefijo no puede ser nulo), asi que al
 * volver atras se va con ella. Un proveedor con un prefijo inventado seria un
 * secreto que no existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. EL LEASE del reclamo.
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->timestampTz('lease_expires_at')->nullable();
        });

        // 2. EL ESTADO: uno de los cinco, y cada uno con SUS columnas.
        DB::statement(<<<'SQL'
            ALTER TABLE sms_messages ADD CONSTRAINT sms_messages_one_outcome CHECK (
                (
                    status = 'pending'
                    AND sent_at IS NULL AND response IS NULL
                    AND lease_expires_at IS NULL
                ) OR (
                    status = 'sending'
                    AND sent_at IS NULL AND response IS NULL
                    AND lease_expires_at IS NOT NULL
                ) OR (
                    status = 'sent'
                    AND sent_at IS NOT NULL AND response IS NOT NULL
                    AND lease_expires_at IS NULL
                ) OR (
                    status = 'failed'
                    AND sent_at IS NULL AND response IS NOT NULL
                    AND lease_expires_at IS NULL
                ) OR (
                    status = 'dead'
                    AND sent_at IS NULL AND response IS NOT NULL
                    AND lease_expires_at IS NULL
                )
            )
            SQL);

        // 3. EL PREFIJO puede ser nulo: el transporte local no tiene con que
        //    autenticarse.
        DB::statement('ALTER TABLE sms_providers ALTER COLUMN credential_env_prefix DROP NOT NULL');
    }

    public function down(): void
    {
        // EL TRANSPORTE LOCAL se va con la migracion que lo hizo posible.
        DB::table('sms_providers')->whereNull('credential_env_prefix')->delete();

        DB::statement('ALTER TABLE sms_providers ALTER COLUMN credential_env_prefix SET NOT NULL');

        DB::statement('ALTER TABLE sms_messages DROP CONSTRAINT IF EXISTS sms_messages_one_outcome');

        Schema::table('sms_messages', function (Blueprint $table) {
            $table->dropColumn('lease_expires_at');
        });
    }
};
