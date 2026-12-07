<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * M34 — la COTIZACION sale de la tienda por la MISMA cola de impresion
 * (F3-37).
 *
 * REGLA que fija esta migracion: *una cotizacion se imprime como se imprime
 * un comprobante o un Z: por la cola de TRABAJOS*. No hay un segundo sistema
 * de impresion para las cotizaciones, y por eso el trabajo dice QUE imprime
 * (`document_kind`) y apunta a la fila que imprime.
 *
 * Y EL CONJUNTO DE DOCUMENTOS se amplia con `quotation`: un trabajo de
 * cotizacion SIEMPRE apunta a su cotizacion, y un trabajo de comprobante o de
 * Z NUNCA apunta a una. El esquema lo garantiza, no la confianza en el
 * codigo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table): void {
            // La cotizacion que imprime el trabajo, cuando imprime una.
            $table->foreignId('quotation_id')
                ->nullable()
                ->index()
                ->constrained('quotations')
                ->nullOnDelete();
        });

        // Los TRES tipos de documento que el sistema imprime.
        DB::statement('ALTER TABLE print_jobs DROP CONSTRAINT IF EXISTS print_jobs_document_kind_admitted');

        DB::statement(<<<'SQL'
            ALTER TABLE print_jobs ADD CONSTRAINT print_jobs_document_kind_admitted CHECK (
                document_kind IN ('receipt', 'cash_close_z', 'quotation')
            )
            SQL);

        // Y el VINCULO: cada trabajo apunta a SU documento, y solo a uno.
        DB::statement('ALTER TABLE print_jobs DROP CONSTRAINT IF EXISTS print_jobs_cash_close_link');
        DB::statement('ALTER TABLE print_jobs DROP CONSTRAINT IF EXISTS print_jobs_document_link');

        DB::statement(<<<'SQL'
            ALTER TABLE print_jobs ADD CONSTRAINT print_jobs_document_link CHECK (
                (document_kind = 'cash_close_z' AND cash_close_id IS NOT NULL AND quotation_id IS NULL)
                OR
                (document_kind = 'quotation' AND quotation_id IS NOT NULL AND cash_close_id IS NULL)
                OR
                (document_kind = 'receipt' AND cash_close_id IS NULL AND quotation_id IS NULL)
            )
            SQL);

        DB::statement(<<<'SQL'
            COMMENT ON COLUMN print_jobs.quotation_id IS
            'La cotizacion que imprime el trabajo. Solo los trabajos de tipo quotation lo tienen, y el CHECK del esquema lo garantiza.'
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE print_jobs DROP CONSTRAINT IF EXISTS print_jobs_document_link');

        DB::statement(<<<'SQL'
            ALTER TABLE print_jobs ADD CONSTRAINT print_jobs_cash_close_link CHECK (
                (document_kind = 'cash_close_z' AND cash_close_id IS NOT NULL)
                OR
                (document_kind = 'receipt' AND cash_close_id IS NULL)
            )
            SQL);

        DB::statement('ALTER TABLE print_jobs DROP CONSTRAINT IF EXISTS print_jobs_document_kind_admitted');

        DB::statement(<<<'SQL'
            ALTER TABLE print_jobs ADD CONSTRAINT print_jobs_document_kind_admitted CHECK (
                document_kind IN ('receipt', 'cash_close_z')
            )
            SQL);

        Schema::table('print_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('quotation_id');
        });
    }
};
