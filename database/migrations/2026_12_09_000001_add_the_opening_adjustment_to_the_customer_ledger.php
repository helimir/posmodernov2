<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M53 — el MINI-LIBRO DEL CLIENTE ACEPTA el MOVIMIENTO DE AJUSTE DE APERTURA.
 *
 * EL HUECO QUE ESTA MIGRACION CIERRA: la certificacion de un saldo de
 * apertura es UN ACTO HUMANO, y ese acto se puede CORREGIR (la carga se
 * corrige, y la certificacion vuelve a firmarse con otras cifras). Cuando eso
 * pasa, el LIBRO se corrige con un asiento nuevo (la F3-20) y el ESTADO
 * OPERATIVO se queda con la cifra vieja: el mini-libro del cliente dice 100 y
 * el acta dice 150. Son DOS VERDADES, y el que mide tiene que mirar los
 * movimientos del cliente, no solo los asientos.
 *
 * Y EL AJUSTE ES UN MOVIMIENTO PROPIO, con su tipo: `opening_adjustment`. No
 * es una venta, ni un cobro, ni un reintegro, ni un ajuste de deuda (el
 * `adjustment`, que suma el valor ABSOLUTO y por eso no puede representar una
 * correccion a la baja), ni una apertura (la apertura es UNA por par (tienda,
 * entidad), y el ajuste es OTRO hecho).
 *
 * Y EL AJUSTE LLEVA SU CERTIFICACION: como la apertura, el ajuste dice de que
 * certificacion viene, y sin esa referencia el corrector no sabe que ya
 * ajusto (y la correccion no seria idempotente). El CHECK de coherencia se
 * levanta otra vez con el tipo nuevo: un hecho de apertura o su ajuste LLEVAN
 * su certificacion, y un hecho que no es de apertura NO la lleva.
 *
 * Y LOS CHECKS SE LEVANTAN `NOT VALID` a proposito: las filas que ya habia se
 * traspasan con su certificacion, y si alguna se queda huerfana no puede
 * impedir el despliegue; a partir de aqui, toda fila nueva cumple.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. EL TIPO: el conjunto del mini-libro del cliente crece con el
        //    ajuste de apertura.
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_type_check');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_type_check '
            ."CHECK (type IN ('sale', 'payment', 'return', 'adjustment', 'opening', 'opening_adjustment'))"
        );

        // 2. LA COHERENCIA: la certificacion la llevan la apertura Y su
        //    ajuste, y nadie mas.
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_opening_balance_reference');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_opening_balance_reference CHECK ('
            ."((type IN ('opening', 'opening_adjustment') AND opening_balance_id IS NOT NULL) "
            ."OR (type NOT IN ('opening', 'opening_adjustment') AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_opening_balance_reference');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_opening_balance_reference CHECK ('
            ."((type = 'opening' AND opening_balance_id IS NOT NULL) OR (type <> 'opening' AND opening_balance_id IS NULL))"
            .') NOT VALID'
        );

        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_type_check');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_type_check '
            ."CHECK (type IN ('sale', 'payment', 'return', 'adjustment', 'opening'))"
        );
    }
};
