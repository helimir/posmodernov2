<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F3-65-d1 — LA CONFIRMACION de una alicuota: QUIEN, CUANDO y CON QUE FUENTE.
 *
 * `tax_rates` tenia la EVIDENCIA (`evidence_status`) y la FUENTE
 * (`source_ref`), pero NO tenia QUIEN habia confirmado la tasa ni CUANDO. Y
 * sin esas dos columnas, "confirmar una tasa" no era un hecho: era una
 * etiqueta que alguien ponia en una fila.
 *
 * Y SON DOS COLUMNAS, NO UNA TABLA: el dato que falta es del MISMO hecho (la
 * confirmacion) y vive en su fila. Una tabla nueva habria sido un historico
 * que nadie lee, y una confirmacion que se puede repetir no es un historico:
 * es la ULTIMA confirmacion, con la anterior en la auditoria.
 *
 * Y LA FK ES `nullOnDelete`, como la de la auditoria (`audit_logs.user_id`): la
 * confirmacion es un hecho y se queda, pero una persona que se da de baja no
 * deja una tasa bloqueada para siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_rates', function (Blueprint $table): void {
            // CUANDO se confirmo la tasa.
            $table->timestampTz('confirmed_at')->nullable();

            // QUIEN la confirmo: la persona de la sesion.
            $table->foreignId('confirmed_by')->nullable()->index()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tax_rates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn('confirmed_at');
        });
    }
};
