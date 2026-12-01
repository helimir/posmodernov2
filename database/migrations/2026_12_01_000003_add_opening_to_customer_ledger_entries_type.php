<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M48 — el MINI-LIBRO del cliente acepta el movimiento de APERTURA.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: el libro del cliente (`customer_ledger
 * _entries`) tiene cuatro tipos (`sale`, `payment`, `return`, `adjustment`) y
 * ninguno es un SALDO DE PARTIDA. El `adjustment` suma el valor ABSOLUTO
 * (es lo que hace un interes de un plan de cuotas), asi que no puede
 * representar el CREDITO A FAVOR del cliente, que es un saldo NEGATIVO; y los
 * otros dos significan "cobro" y "devolucion", que son hechos distintos de un
 * saldo de partida.
 *
 * Y UN SALDO DE PARTIDA CON SU SIGNO ES UN HECHO: es lo que el cliente debe
 * (o lo que la tienda le debe) en el momento del corte con el legacy. Por eso
 * tiene su propio tipo, y el signo va en el `amount` (que ya es con signo:
 * positivo = el cliente debe).
 *
 * EL CONJUNTO ES CERRADO: el `type` es un CHECK de la base (no un enum de
 * Postgres en este repositorio), asi que se suelta el CHECK viejo y se vuelve
 * a levantar con el valor nuevo. Un tipo que no existe no entra.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_type_check');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_type_check '
            ."CHECK (type IN ('sale', 'payment', 'return', 'adjustment', 'opening'))"
        );
    }

    public function down(): void
    {
        // El `opening` NO se puede quitar: habria filas con un tipo que ya no
        // existe, y el enum de PostgreSQL no tiene `DROP VALUE`. La vuelta
        // atras deja el tipo en el catalogo (es un tipo VALIDO) y devuelve el
        // CHECK al conjunto anterior SOLO si no hay ningun movimiento de
        // apertura: si los hay, el veto es explicito.
        $movimientos = DB::table('customer_ledger_entries')->where('type', 'opening')->count();

        if ($movimientos > 0) {
            throw new RuntimeException(
                "Hay {$movimientos} movimientos de apertura en el libro del cliente: "
                .'no se puede quitar el tipo `opening` sin perderlos.'
            );
        }

        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_type_check');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_type_check '
            ."CHECK (type IN ('sale', 'payment', 'return', 'adjustment'))"
        );
    }
};
