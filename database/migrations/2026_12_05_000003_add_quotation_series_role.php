<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M30 — un PAPEL mas en las series: el de las COTIZACIONES.
 *
 * REGLA que fija esta migracion: *la cotizacion tiene su PROPIA serie, y su
 * numero NO sale de la serie fiscal*.
 *
 * Y POR QUE UN PAPEL MAS Y NO OTRA TABLA: las series viven en
 * `fiscal_series` (M21), que es donde el motor de la numeracion las busca
 * (`NumberSeries::reserve()` bloquea la fila de la serie y avanza su
 * contador). Una numeracion que vive en otra tabla es una numeracion con OTRO
 * motor, y dos motores de correlativo son dos verdades: uno atomico y el otro
 * no.
 *
 * Y LO QUE ESTA MIGRACION NO HACE, Y POR QUE:
 *
 *  - NO TOCA EL CONTADOR DE LAS SERIESES QUE YA EXISTEN: el `next_number` de
 *    la serie del documento y el de la del control son el estado de una
 *    numeracion ya emitida, y un numero emitido no se renumera (ADR-0001).
 *  - NO CREA LA SERIE DE LAS COTIZACIONES: una serie la DECLARA la tienda
 *    (la administracion fiscal) o la semilla de demostracion. Aqui solo se
 *    abre el PAPEL, que es lo que el esquema admite.
 *
 * Y EL PAPEL ES UN CONJUNTO CERRADO, Y EL ESQUEMA ES LA VERDAD: el `enum` de
 * Laravel es una restriccion CHECK sobre una columna de texto, asi que anadir
 * un papel es cambiar esa restriccion. El enum de la administracion
 * (`App\Fiscal\Enums\SeriesRole`) es su ESPEJO, y un test compara los dos
 * (`FiscalCatalogTest`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->cambiaElPapel('fiscal_series');
        $this->cambiaElPapel('fiscal_document_reservations');
    }

    public function down(): void
    {
        $this->cambiaElPapel('fiscal_series', false);
        $this->cambiaElPapel('fiscal_document_reservations', false);
    }

    /**
     * CAMBIA el conjunto cerrado de papeles de una tabla.
     *
     * @param  bool  $conCotizacion  Si el papel `quotation` entra o sale.
     */
    private function cambiaElPapel(string $tabla, bool $conCotizacion = true): void
    {
        $papeles = ['document', 'control', 'retention_receipt'];

        if ($conCotizacion) {
            $papeles[] = 'quotation';
        }

        $valores = array_map(
            static fn (string $papel): string => "'".$papel."'::character varying",
            $papeles
        );

        DB::statement('ALTER TABLE '.$tabla.' DROP CONSTRAINT '.$tabla.'_series_role_check');
        DB::statement(
            'ALTER TABLE '.$tabla.' ADD CONSTRAINT '.$tabla.'_series_role_check'
            .' CHECK (series_role::text = ANY (ARRAY['.implode(',', $valores).']))'
        );
    }
};
