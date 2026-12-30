<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M60 — el PRESTAMO: su calendario de cuotas, su traza y sus tipos en los libros.
 *
 * Y QUE HACE ESTA MIGRACION, Y POR QUE:
 *
 *  - **EL CALENDARIO DE LAS CUOTAS** (`loan_schedules`): el prestamo se cobra
 *    EN CUOTAS, y `installment_count` sin cuotas que repartir seria un divisor
 *    sin nada que repartir. La tabla es la misma que la del plan de cuotas de
 *    una venta a credito (`installment_schedules`), con su MISMA forma: numero,
 *    vencimiento, importe, cobrado y estado.
 *
 *  - **LA TRAZA DEL PRESTAMO**: quien lo concedio (`created_by`), quien dio el
 *    dinero (`activated_by`), cuando (`activated_at`), quien lo cancelo
 *    (`cancelled_by`), cuando (`cancelled_at`), por que (`cancel_reason`) y
 *    cuando quedo saldado (`paid_at`). Un prestamo que no se puede atribuir a
 *    nadie no se puede defender.
 *
 *  - **LA TRAZA DEL COBRO** (`loan_payments.created_by`): quien recogio el
 *    dinero es la mitad del hecho, y un cobro sin nombre es un cobro que el
 *    cliente podria disputar.
 *
 *  - **EL TIPO DEL PRESTAMO EN EL LIBRO DEL CLIENTE** (`loan`): el prestamo es
 *    un HECHO PROPIO, y el tipo dice QUE paso: ni una venta, ni un cobro, ni
 *    un reintegro, ni un ajuste. El libro del cliente es un mini-libro con
 *    tipos, y un prestamo que se registrara con el tipo de otro seria una
 *    traza que miente sobre lo que ocurrio.
 *
 *  - **EL TIPO DEL PRESTAMO EN EL CATALOGO DE ASIENTOS** (`loan`): el dinero
 *    que sale de la caja y la deuda que nace no son ninguno de los once tipos
 *    que hay (ni una venta, ni un cobro de venta, ni un gasto, ni un ingreso,
 *    ni un ajuste, ni una compra, ni una tarjeta, ni un traslado). El tipo es
 *    DATO: su fila va en el catalogo y en el seeder autoritativo, que hace
 *    `upsert` de los mismos doce.
 *
 *  - **LA VUELTA ATRAS** apaga el tipo en vez de borrarlo (borrarlo dejaria
 *    asientos huerfanos), y por eso el `up()` lo vuelve a ENCENDER: una
 *    vuelta atras seguida de una migracion deja el catalogo como estaba.
 *
 * Y LO QUE NO SE TOCA: el `payable` NO es una columna y no se anade. El total
 * del prestamo se CALCULA (el interes simple sobre el principal), porque
 * guardar un importe derivado es duplicar un dato que se desincroniza del que
 * lo produce (lo mismo que el `payable` del legacy, que ya no se guardaba).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. EL CALENDARIO DE LAS CUOTAS del prestamo.
        Schema::create('loan_schedules', function (Blueprint $table) {
            $table->id();

            // La cuota cuelga del prestamo: sin prestamo no hay cuota.
            $table->foreignId('loan_id')->index()->constrained('loans')->cascadeOnDelete();

            // El NUMERO de la cuota, y su VENCIMIENTO: el calendario del
            // prestamo es lo que dice cuando toca cada cuota.
            $table->unsignedSmallInteger('number');
            $table->date('due_date');

            // El IMPORTE de la cuota y lo COBRADO de ella: el pendiente se
            // deriva de los dos, no se guarda un contador.
            $table->decimal('amount', 25, 4)->default(0);
            $table->decimal('paid_amount', 25, 4)->default(0);
            $table->enum('status', ['pending', 'paid', 'overdue'])->default('pending');

            $table->timestamps();

            // Dos cuotas del mismo prestamo no tienen el mismo numero.
            $table->unique(['loan_id', 'number']);
        });

        // 2. LA TRAZA DEL PRESTAMO: quien hizo cada cosa y cuando.
        Schema::table('loans', function (Blueprint $table) {
            // Quien CONCEDIO el prestamo: una persona del equipo.
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();

            // EL DINERO QUE SALIO: cuando y quien lo dio.
            $table->timestampTz('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->index()->constrained('users')->nullOnDelete();

            // LA CANCELACION: cuando, quien la ordeno y por que. Un
            // prestamo cerrado sin motivo es un prestamo que nadie sabe por
            // que se cerro.
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();

            // EL MOMENTO EN QUE QUEDO SALDADO.
            $table->timestampTz('paid_at')->nullable();
        });

        // 3. LA TRAZA DEL COBRO: quien recogio el dinero.
        Schema::table('loan_payments', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
        });

        // 4. EL LIBRO DEL CLIENTE admite el MOVIMIENTO DEL PRESTAMO.
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_type_check');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_type_check '
            ."CHECK (type IN ('sale', 'payment', 'return', 'adjustment', 'opening', 'opening_adjustment', 'loan'))"
        );

        // 5. EL CATALOGO de tipos de asiento admite el PRESTAMO. Su fila va
        //    tambien en el seeder autoritativo (`LedgerEntryTypeSeeder`), que
        //    hace `upsert` de los mismos: siembra y migracion no pueden
        //    discrepar.
        //
        //    Y ES `upsert`, NO `insertOrIgnore`: la vuelta atras APAGA el
        //    tipo en vez de borrarlo (para no dejar asientos huerfanos), asi
        //    que volver a migrar tiene que VOLVER A ENCENDERLO. Con un
        //    `insertOrIgnore` la fila apagada se saltaria y el prestamo
        //    volveria con su tipo MUERTO: el `LedgerWriter` no lo
        //    encontraria, y el catalogo sembrado estaria sin el prestamo.
        //    Es la misma regla del seeder: los dos hacen `upsert`.
        $now = now();

        DB::table('ledger_entry_types')->upsert(
            [[
                'code' => 'loan',
                'name' => 'Prestamo',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['code'],
            ['name', 'is_active', 'updated_at']
        );
    }

    public function down(): void
    {
        // 1. EL TIPO DEL CATALOGO se apaga, no se borra: el `LedgerWriter` lo
        //    consulta, y borrarlo dejaria asientos huerfanos. Y el `up()` lo
        //    vuelve a encender, para que la vuelta atras y la migracion
        //    dejen el catalogo como estaba.
        DB::table('ledger_entry_types')->where('code', 'loan')->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);

        // 2. EL LIBRO DEL CLIENTE vuelve a su conjunto de tipos.
        DB::statement('ALTER TABLE customer_ledger_entries DROP CONSTRAINT IF EXISTS customer_ledger_entries_type_check');

        DB::statement(
            'ALTER TABLE customer_ledger_entries ADD CONSTRAINT customer_ledger_entries_type_check '
            ."CHECK (type IN ('sale', 'payment', 'return', 'adjustment', 'opening', 'opening_adjustment'))"
        );

        // 3. LA TRAZA del cobro y del prestamo se va, y con ella el
        //    calendario: primero las que dependen, y luego la que es su padre.
        Schema::table('loan_payments', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropColumn('created_by');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['activated_by']);
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn(['created_by', 'activated_at', 'activated_by', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'paid_at']);
        });

        Schema::dropIfExists('loan_schedules');
    }
};
