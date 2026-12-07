<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33 — la COTIZACION se puede CANCELAR (F3-37).
 *
 * REGLA que fija esta migracion: *una cotizacion cancelada se MARCA, no se
 * borra*. Y su NUMERO NO VUELVE: el numero emitido no vuelve (ADR-0001), y el
 * de una cotizacion es el numero que el cliente vio.
 *
 * Y LA CANCELACION LLEVA SU MOTIVO: una oferta cerrada sin motivo es una
 * oferta que nadie sabe por que se cerro.
 *
 * EL ESTADO es un CONJUNTO CERRADO, y por eso el `CHECK` del esquema se
 * rehace: `issued` (emitida), `accepted` (convertida en venta) y `cancelled`
 * (cancelada). LA CADUCIDAD NO ES UN ESTADO: es la fecha de validez, que ya
 * esta en la fila, y una caducada se ve caducada sin cambiar su estado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            // CUANDO se cancelo.
            $table->timestampTz('cancelled_at')->nullable()->after('updated_at');

            // POR QUE se cancelo.
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
        });

        // EL CONJUNTO CERRADO de los estados: la cancelada entra.
        DB::statement('ALTER TABLE quotations DROP CONSTRAINT IF EXISTS quotations_status_check');

        DB::statement(<<<'SQL'
            ALTER TABLE quotations ADD CONSTRAINT quotations_status_check CHECK (
                status IN ('issued', 'accepted', 'cancelled')
            )
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON COLUMN quotations.cancelled_at IS
            'El instante en que se CANCELO la cotizacion. Solo las canceladas lo tienen.'
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON COLUMN quotations.cancel_reason IS
            'El MOTIVO de la cancelacion: por que se cerro la oferta.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE quotations DROP CONSTRAINT IF EXISTS quotations_status_check');

        DB::statement(<<<'SQL'
            ALTER TABLE quotations ADD CONSTRAINT quotations_status_check CHECK (
                status IN ('issued', 'accepted')
            )
            SQL);

        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};
