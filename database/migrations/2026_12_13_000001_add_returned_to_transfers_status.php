<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M60 — el estado `returned` de las transferencias: el traslado SALIO y VOLVIO.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: el estado de la transferencia era un
 * conjunto CERRADO de cuatro (`draft`, `in_transit`, `received`, `cancelled`)
 * y ninguno dice "la mercaderia salio y regreso". Con el stock ya en camino no
 * habia forma de revertirlo: la unica salida era `cancelled`, que miente
 * (anular es "nunca salio") y no devuelve nada.
 *
 * Y POR QUE UN VALOR NUEVO Y NO `cancelled`: son dos hechos distintos. Anular
 * un borrador es "esto nunca salio"; devolver es "esto salio y volvio". Un
 * estado que confunde las dos cosas hace que la ficha no sepa donde esta el
 * stock, y que el informe del transito y el inventario valorado no puedan
 * seguir diciendo la verdad.
 *
 * EL CONJUNTO ES CERRADO: el `status` es un CHECK de la base (no un enum de
 * Postgres en este repositorio), asi que se suelta el CHECK viejo y se vuelve
 * a levantar con el valor nuevo. Un estado que no existe no entra.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE transfers DROP CONSTRAINT IF EXISTS transfers_status_check');

        DB::statement(
            'ALTER TABLE transfers ADD CONSTRAINT transfers_status_check '
            ."CHECK (status IN ('draft', 'in_transit', 'received', 'returned', 'cancelled'))"
        );
    }

    public function down(): void
    {
        // El `returned` NO se puede quitar si hay algun traslado devuelto:
        // habria filas con un estado que ya no existe. La vuelta atras deja el
        // estado en el conjunto SOLO si no hay ninguno.
        $devueltos = DB::table('transfers')->where('status', 'returned')->count();

        if ($devueltos > 0) {
            throw new RuntimeException(
                "Hay {$devueltos} traslados devueltos: no se puede quitar el estado `returned` sin perderlos."
            );
        }

        DB::statement('ALTER TABLE transfers DROP CONSTRAINT IF EXISTS transfers_status_check');

        DB::statement(
            'ALTER TABLE transfers ADD CONSTRAINT transfers_status_check '
            ."CHECK (status IN ('draft', 'in_transit', 'received', 'cancelled'))"
        );
    }
};
