<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M53 — la TARJETA DE REGALO tiene su LIBRO, y el libro es `gift_card_ledger_entries`.
 *
 * REGLA que fija esta migracion: *la verdad de una tarjeta de regalo es su
 * libro de movimientos, y `gift_cards.balance` es su CACHE*.
 *
 * LA M15 creo `gift_cards` y `gift_card_topups`, y `gift_card_topups` era el
 * registro de las RECARGAS: una tabla con la mitad de la idea. Una tabla que
 * se llama "recargas" y que ademas guardara los gastos y las cancelaciones
 * seria una MENTIRA por el nombre, y el nombre es lo que se lee.
 *
 * Y POR QUE NO SE ANADE OTRA TABLA AL LADO: `gift_card_topups` y un
 * `gift_card_ledger_entries` nuevo serian DOS sitios para el mismo hecho (la
 * recarga), y dos sitios son dos verdades. Una idea, un sitio: la tabla se
 * RENOMBRA y se AMPLIA, y su nombre dice lo que es.
 *
 * El libro de una tarjeta tiene CUATRO movimientos, y son los que la vida de
 * una tarjeta tiene:
 *
 *  - `issued`: la EMISION. La tarjeta nace con el valor concedido, y el
 *    precio pagado entra en la caja. Es una VENTA (el dinero entra en la
 *    gaveta) y el valor concedido es un PASIVO (la tienda lo debe).
 *  - `topup`: la RECARGA. Otra venta: entra dinero y la tarjeta vale mas.
 *  - `spent`: el GASTO. La tarjeta paga una venta: su saldo baja y el pasivo
 *    se convierte en ingreso.
 *  - `cancelled`: la CANCELACION. La tarjeta no se borra: se cancela, y el
 *    destino de su saldo queda ESCRITO (un movimiento, no un silencio).
 *
 * EL SIGNO va en el importe, nunca en el tipo: `amount` POSITIVO es valor que
 * se concede y NEGATIVO es valor que se gasta o se extingue. El `type` dice QUE
 * paso; el signo, en que sentido. Es el mismo criterio del libro del cliente.
 *
 * `paid_amount` es el DINERO que entro en la caja por ese movimiento, y
 * `promotion_amount` es la DIFERENCIA entre lo concedido y lo pagado (la
 * PROMOCION: una campana que da mas de lo que cobra). Los dos son los que
 * permiten reconciliar el libro con la caja y con el pasivo.
 *
 * Y `balance_after` es el saldo DERIVADO tras el movimiento: se recalcula
 * desde los movimientos, nunca se arrastra de un contador.
 *
 * Y EL `down()` devuelve la tabla a su forma anterior: una migracion que no se
 * puede deshacer es una migracion que no se puede deshacer.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. EL RENOMBRO: la tabla deja de llamarse "recargas" y pasa a
        //    llamarse como es: el LIBRO de la tarjeta.
        Schema::rename('gift_card_topups', 'gift_card_ledger_entries');

        Schema::table('gift_card_ledger_entries', function (Blueprint $table): void {
            // EL TIPO del movimiento. El DEFECTO es `topup` porque las filas
            // que podian existir (ninguna: la tabla nunca se escribio, la
            // funcion no existia) eran recargas.
            $table->string('type', 20)->default('topup')->after('gift_card_id');

            // EL DINERO que entro en la caja, y la PROMOCION (lo concedido
            // menos lo pagado). Los dos son cero en un movimiento que no mete
            // dinero: un gasto o una cancelacion.
            $table->decimal('paid_amount', 25, 4)->default(0);
            $table->decimal('promotion_amount', 25, 4)->default(0);

            // EL SALDO DERIVADO tras el movimiento.
            $table->decimal('balance_after', 25, 4)->nullable();

            // LA TRAZA: el documento que origino el movimiento (el numero de
            // la venta que pago con la tarjeta) y la venta misma.
            $table->string('reference_no', 100)->nullable();
            $table->foreignId('sale_id')->nullable()->index()->constrained('sales')->nullOnDelete();

            // EL MOTIVO: por que se cancela la tarjeta. Una cancelacion sin
            // motivo es una cancelacion que nadie sabe defender despues (el
            // mismo criterio que la anulacion de un gasto).
            $table->text('reason')->nullable();
        });

        // La FECHA del movimiento: la fecha de NEGOCIO, no la del reloj.
        Schema::table('gift_card_ledger_entries', function (Blueprint $table): void {
            $table->renameColumn('date', 'entry_date');
        });

        // Y el SALDO DERIVADO de las filas que hubiera: se calcula desde los
        // movimientos, no se inventa.
        DB::statement(
            'UPDATE gift_card_ledger_entries SET balance_after = amount'
        );
    }

    public function down(): void
    {
        Schema::table('gift_card_ledger_entries', function (Blueprint $table): void {
            $table->dropForeign(['sale_id']);
            $table->dropColumn([
                'type',
                'paid_amount',
                'promotion_amount',
                'balance_after',
                'reference_no',
                'sale_id',
                'reason',
            ]);
        });

        Schema::table('gift_card_ledger_entries', function (Blueprint $table): void {
            $table->renameColumn('entry_date', 'date');
        });

        Schema::rename('gift_card_ledger_entries', 'gift_card_topups');
    }
};
