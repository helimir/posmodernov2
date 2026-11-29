<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F3-06 — el talonario de contingencia dice QUE se abrio y QUE se uso.
 *
 * REGLA que fija esta migracion: *el talonario de contingencia es un HECHO
 * declarado, y un hecho dice por que ocurrio, que rango traia y que
 * documentos se usaron*.
 *
 * LO QUE ANADE, Y POR QUE CADA COSA:
 *
 *  - `cause`: la CAUSA por la que se abre el talonario. Es el conjunto CERRADO
 *    de las ocho causales tasadas (`App\Domain\iscal\Enums\ContingencyCause`),
 *    y es la regla de CUANDO procede la contingencia. Sin ella, un talonario
 *    abierto no dice por que se abrio, y la conciliacion no se puede
 *    defender.
 *
 *  - `used_document_from` / `used_document_to` / `used_control_from` /
 *    `used_control_to`: los DOCUMENTOS FISICOS que se usaron del talonario.
 *    El talonario viene de la imprenta con su rango (art. 27), y al cesar la
 *    contingencia se registra la TOTALIDAD de los documentos que se emitieron
 *    en el (art. 7). Sin esto, el registro solo seria una fecha y la remision
 *    de los PDF no tendria contenido.
 *
 *  - `failed_issuances_at_open`: la EVIDENCIA que el sistema VE. Es la cuenta
 *    de ventas de la tienda que quedaron en `fiscal_failed`, o sea las que el
 *    canal electronico no pudo emitir. El sistema NO puede probar un corte de
 *    luz ni un cable partido, pero si puede dejar escrito lo que vio, para
 *    que el auditor compare lo declarado con lo comprobable.
 *
 * TODAS SON NULABLES A PROPOSITO: una fila anterior a esta unidad no tiene
 * causa, ni documentos usados, ni evidencia. El dominio los escribe siempre
 * en las filas que abre, y una fila vieja se ensena como lo que es: un
 * talonario sin causa declarada.
 *
 * Y LA CAUSA ES UN CONJUNTO CERRADO, ASI QUE LA BASE DE DATOS LO DICE: un
 * `CHECK` con las ocho causales. Una causa que no esta en el conjunto no es
 * una causa, y la fila que la traiga no entra.
 *
 * ES ADITIVA Y REVERSIBLE: solo anade columnas, y su `down()` las quita. No
 * toca ninguna migracion anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_contingency_forms', function (Blueprint $table): void {
            // LA CAUSA: por que se abre el talonario.
            $table->string('cause', 50)->nullable();

            // LOS DOCUMENTOS FISICOS USADOS, y sus numeros de control.
            $table->unsignedBigInteger('used_document_from')->nullable();
            $table->unsignedBigInteger('used_document_to')->nullable();
            $table->unsignedBigInteger('used_control_from')->nullable();
            $table->unsignedBigInteger('used_control_to')->nullable();

            // LA EVIDENCIA que el sistema vio al abrirlo.
            $table->unsignedInteger('failed_issuances_at_open')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE fiscal_contingency_forms
            ADD CONSTRAINT fiscal_contingency_forms_cause_admitted
            CHECK (cause IS NULL OR cause IN (
                'power_failure',
                'connectivity_failure',
                'equipment_failure',
                'maintenance',
                'cannot_issue_notes',
                'third_party_operations',
                'export_operations',
                'multiple_copies_required'
            ))
        SQL);

        // Y EL RANGO USADO TIENE QUE ESTAR DENTRO del rango declarado: los
        // documentos usados son los que el talonario trae.
        DB::statement(<<<'SQL'
            ALTER TABLE fiscal_contingency_forms
            ADD CONSTRAINT fiscal_contingency_forms_used_range_coherent
            CHECK (
                (used_document_from IS NULL AND used_document_to IS NULL
                    AND used_control_from IS NULL AND used_control_to IS NULL)
                OR (used_document_from IS NOT NULL AND used_document_to IS NOT NULL
                    AND used_control_from IS NOT NULL AND used_control_to IS NOT NULL
                    AND used_document_from <= used_document_to
                    AND used_control_from <= used_control_to)
            )
        SQL);
    }

    public function down(): void
    {
        // Los CHECK se van PRIMERO: son restricciones de la TABLA, no de la
        // columna, y quitar la columna no se las lleva.
        DB::statement('ALTER TABLE fiscal_contingency_forms DROP CONSTRAINT IF EXISTS fiscal_contingency_forms_used_range_coherent');
        DB::statement('ALTER TABLE fiscal_contingency_forms DROP CONSTRAINT IF EXISTS fiscal_contingency_forms_cause_admitted');

        Schema::table('fiscal_contingency_forms', function (Blueprint $table): void {
            $table->dropColumn([
                'cause',
                'used_document_from',
                'used_document_to',
                'used_control_from',
                'used_control_to',
                'failed_issuances_at_open',
            ]);
        });
    }
};
