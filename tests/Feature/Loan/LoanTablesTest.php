<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F3-68-b — EL PRESTAMO TIENE SUS TABLAS: SU CALENDARIO, SU TRAZA Y SUS TIPOS
 * EN LOS LIBROS.
 *
 * REGLA que fija: *el prestamo es una entidad con SU PROPIA estructura*. Y esa
 * estructura tiene tres cosas:
 *
 *  - **SU CALENDARIO DE CUOTAS** (`loan_schedules`): el prestamo se cobra en
 *    cuotas, y `installment_count` sin cuotas que repartir seria un divisor
 *    sin nada que repartir.
 *  - **SU TRAZA**: quien concedio el prestamo, quien dio el dinero, quien lo
 *    cancelo y por que. Un prestamo que no se puede atribuir a nadie no se
 *    puede defender.
 *  - **SUS TIPOS EN LOS LIBROS**: el prestamo es un HECHO PROPIO, y ni el
 *    libro del cliente ni el catalogo de asientos tienen un tipo que lo
 *    describa.
 *
 * Y LO QUE NO SE TOCA: el `payable` NO es una columna (el total se calcula),
 * y el estado del prestamo NO es una bandera: es un enum con los cuatro
 * estados que la maquina declara.
 */
test('test_el_prestamo_tiene_su_calendario_de_cuotas', function () {
    expect(Schema::hasTable('loan_schedules'))->toBeTrue();

    $columnas = Schema::getColumnListing('loan_schedules');

    expect($columnas)->toContain('loan_id')
        ->and($columnas)->toContain('number')
        ->and($columnas)->toContain('due_date')
        ->and($columnas)->toContain('amount')
        ->and($columnas)->toContain('paid_amount')
        ->and($columnas)->toContain('status');

    // Y LA CUOTA cuelga del prestamo, y no se puede borrar con el prestamo
    // encima: la cuota es la prueba de que el prestamo se cobra en cuotas.
    $claves = collect(Schema::getForeignKeys('loan_schedules'));

    expect($claves->pluck('foreign_table')->toArray())->toContain('loans');

    // Y DOS CUOTAS del mismo prestamo no tienen el mismo numero.
    $indices = collect(Schema::getIndexes('loan_schedules'))
        ->pluck('columns')
        ->flatten()
        ->all();

    expect($indices)->toContain('loan_id')
        ->and($indices)->toContain('number');
});

/**
 * Y LA TRAZA: cada escritura del prestamo queda anotada, con quien la hizo.
 *
 * REGLA que fija: *cada escritura queda anotada*. Y la del prestamo son
 * cuatro: la que lo concede, la que da el dinero, la que lo cobra y la que lo
 * cancela.
 */
test('test_el_prestamo_guarda_quien_concedio_dio_cobro_y_cancelo', function () {
    $delPrestamo = Schema::getColumnListing('loans');

    expect($delPrestamo)->toContain('created_by')
        ->and($delPrestamo)->toContain('activated_at')
        ->and($delPrestamo)->toContain('activated_by')
        ->and($delPrestamo)->toContain('cancelled_at')
        ->and($delPrestamo)->toContain('cancelled_by')
        ->and($delPrestamo)->toContain('cancel_reason')
        ->and($delPrestamo)->toContain('paid_at');

    // Y EL COBRO tambien: un cobro sin nombre es un cobro que el cliente
    // podria disputar.
    expect(Schema::getColumnListing('loan_payments'))->toContain('created_by');

    // Y LAS PERSONAS son personas del equipo, no texto libre.
    $usuarios = collect(Schema::getForeignKeys('loans'))->pluck('foreign_table');

    expect($usuarios->toArray())->toContain('users');
});

/**
 * Y EL PRESTAMO ES UN TIPO PROPIO EN LOS DOS LIBROS.
 *
 * REGLA que fija: *el tipo dice QUE paso*. El prestamo no es una venta, ni un
 * cobro, ni un reintegro, ni un ajuste: registrarlo con el tipo de otro seria
 * una traza que miente sobre lo que ocurrio.
 */
test('test_el_prestamo_es_un_tipo_propio_en_el_libro_del_cliente_y_en_el_catalogo_de_asientos', function () {
    // 1. EL LIBRO DEL CLIENTE admite el movimiento del prestamo.
    $tipos = DB::select("SELECT pg_get_constraintdef(oid) AS definicion
        FROM pg_constraint
        WHERE conrelid = 'customer_ledger_entries'::regclass
          AND conname = 'customer_ledger_entries_type_check'");

    expect($tipos)->not->toBeEmpty('El libro del cliente no tiene el CHECK de sus tipos.')
        ->and($tipos[0]->definicion)->toContain('loan');

    // 2. Y EL CATALOGO de tipos de asiento lo tiene, sembrado.
    expect(DB::table('ledger_entry_types')->where('code', 'loan')->exists())->toBeTrue();
});
