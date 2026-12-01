<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M47 — el ORIGEN del lote: un dato INMUTABLE de nacimiento.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: un lote es un HECHO (una cantidad que
 * entro en el almacen), y un hecho tiene que decir DE DONDE vino. Hoy el lote
 * se decia por lo que traia (`purchase_item_id` o `source_lot_id`), lo cual
 * obliga a adivinar: un lote de apertura no tiene ninguno de los dos, y se
 * confunde con un lote de transferencia.
 *
 * Y POR QUE NO ES UN `status`: ADR-0004. El legacy codificaba la
 * disponibilidad del lote con un enum (`stock` / `active` / `sold`) MAS dos
 * contadores que habia que mantener sincronizados, y su `UPDATE` de consumo no
 * filtraba por el id del lote. Un `status` es un dato que CAMBIA (el lote se
 * consume, se devuelve, se agota) y por eso se desincroniza. El ORIGEN es un
 * dato de NACIMIENTO: el lote nacio de una compra, de una transferencia o de
 * una apertura, y eso no cambia nunca. Por eso es INMUTABLE, y la base lo
 * vigila con un disparador: un lote al que se le cambia el origen es un lote
 * al que se le ha reescrito la historia.
 *
 * LOS TRES ORIGENES: `purchase` (lo abre una linea de compra), `transfer` (lo
 * abre la recepcion de una transferencia) y `opening` (lo abre un saldo de
 * apertura CERTIFICADO: el stock con el que arranca el v2).
 *
 * EL TRASPASO: los lotes que ya hay son de compra o de transferencia, y se
 * distinguen por lo que traian. Los que no tienen linea de compra son de
 * transferencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_lots', function (Blueprint $table): void {
            // El origen se anade NULLABLE para poder traspasar los lotes que
            // ya hay; despues pasa a NOT NULL (un lote sin origen no se
            // puede auditar).
            $table->enum('origin', ['purchase', 'transfer', 'opening'])->nullable();
        });

        // EL TRASPASO: los lotes que ya hay son de compra (tienen linea de
        // compra) o de transferencia (no la tienen).
        DB::statement(
            "UPDATE inventory_lots SET origin = CASE WHEN purchase_item_id IS NOT NULL THEN 'purchase' ELSE 'transfer' END"
        );

        // Y a partir de aqui, NINGUN lote nace sin origen.
        DB::statement('ALTER TABLE inventory_lots ALTER COLUMN origin SET NOT NULL');

        // EL ORIGEN ES INMUTABLE: un dato de nacimiento no se reescribe. El
        // disparador lo vigila en la base, no la disciplina de quien escribe.
        DB::statement(
            <<<'SQL'
            CREATE OR REPLACE FUNCTION inventory_lots_origin_inmutable() RETURNS trigger AS $$
            BEGIN
                IF NEW.origin IS DISTINCT FROM OLD.origin THEN
                    RAISE EXCEPTION 'El origen de un lote es un dato INMUTABLE de nacimiento: el lote % no cambia de origen.', OLD.id
                    USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL
        );

        DB::statement(
            'CREATE TRIGGER inventory_lots_origin_inmutable_trigger BEFORE UPDATE ON inventory_lots '
            .'FOR EACH ROW EXECUTE FUNCTION inventory_lots_origin_inmutable()'
        );
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS inventory_lots_origin_inmutable_trigger ON inventory_lots');
        DB::statement('DROP FUNCTION IF EXISTS inventory_lots_origin_inmutable()');

        Schema::table('inventory_lots', function (Blueprint $table): void {
            $table->dropColumn('origin');
        });
    }
};
