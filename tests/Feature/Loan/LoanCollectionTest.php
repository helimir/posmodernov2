<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Exceptions\DomainException;
use App\Domain\Loan\LoanInput;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\LoanFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-68-e — EL DINERO DEL PRESTAMO VUELVE: EL COBRO ENTRA EN LA CAJA Y LA
 * DEUDA BAJA.
 *
 * REGLA que fija: *un pago es dinero que ENTRA en la caja*. Y lo que entra,
 * entra con traza: la caja del dia sube, el libro del cliente baja y las
 * cuotas del prestamo se van cobrando.
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - EL COBRO ES EL CAMINO DE SIEMPRE: el movimiento del libro del cliente y
 *    el asiento `sale_payment`, en la MISMA transaccion que el cobro del
 *    prestamo.
 *  - EL PAGO NO PUEDE SER MAS que lo que el prestamo debe (el P0 #19 del
 *    legacy): el prestamo se bloquea y el pendiente se lee dentro de la
 *    transaccion.
 *  - EL PAGO SE APLICA A LAS CUOTAS MAS ANTIGUAS PRIMERO, y el prestamo
 *    queda SALDADO cuando no queda nada pendiente.
 *  - UN PRESTAMO SE CANCELA, NO SE BORRA: y solo en borrador, y con motivo.
 */

/**
 * EL COBRO DEL PRESTAMO: el dinero entra, la deuda baja y las cuotas se cobran.
 *
 * REGLA que fija: *el cobro del prestamo es un COBRO del libro del cliente*.
 * El movimiento es NEGATIVO (el cliente paga), el saldo derivado baja y el
 * asiento es el `sale_payment` de siempre: el debe de la caja, el haber de la
 * cartera.
 */
test('test_el_cobro_del_prestamo_entra_en_la_caja_y_baja_la_deuda_del_cliente', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];
    $usuario = PosFixture::usuario($storeId);

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = LoanFixture::servicio();

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '0.0000',
        installmentCount: 2,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $negocio = new DateTimeImmutable(PosFixture::businessDate($storeId));
    $cuentas = (new PosContext(DB::connection()))->accounts();

    $servicio->activate(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
        actorId: $usuario->id,
    );

    // Y EL CLIENTE DEBE 1000 antes del cobro.
    expect((string) DB::table('customer_stores')->where('customer_id', $clienteId)->value('due'))->toBe('1000.0000');

    $resultado = $servicio->collect(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        amount: '400.0000',
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
        actorId: $usuario->id,
    );

    // 1. EL COBRO: la fila del prestamo, con quien lo recogio.
    $pago = DB::table('loan_payments')->where('id', $resultado->paymentId)->first();

    expect((string) $pago->amount)->toBe('400.0000')
        ->and((int) $pago->created_by)->toBe((int) $usuario->id)
        ->and((int) $pago->loan_id)->toBe($prestamo->loanId);

    // 2. EL LIBRO DEL CLIENTE: un cobro, NEGATIVO, y el saldo baja.
    $movimiento = DB::table('customer_ledger_entries')
        ->where('customer_id', $clienteId)
        ->where('type', 'payment')
        ->first();

    expect($movimiento)->not->toBeNull()
        ->and((string) $movimiento->amount)->toBe('-400.0000')
        ->and((string) DB::table('customer_stores')->where('customer_id', $clienteId)->value('due'))->toBe('600.0000');

    // 3. EL ASIENTO: el debe de la caja y el haber de la cartera.
    $asiento = DB::table('ledger_entries')
        ->join('ledger_entry_types', 'ledger_entry_types.id', '=', 'ledger_entries.entry_type_id')
        ->where('ledger_entries.reference_type', 'customer_payment')
        ->where('ledger_entries.reference_id', (int) $movimiento->id)
        ->first(['ledger_entries.*', 'ledger_entry_types.code as type_code']);

    expect($asiento)->not->toBeNull()
        ->and((string) $asiento->type_code)->toBe('sale_payment');

    $roles = (new ChartOfAccounts(DB::connection()))->roles($storeId);

    $lineas = DB::table('ledger_lines')->where('ledger_entry_id', (int) $asiento->id)->orderBy('id')->get();

    expect((string) $lineas[0]->account_code)->toBe($roles['cash'])
        ->and((string) $lineas[0]->debit)->toBe('400.0000')
        ->and((string) $lineas[1]->account_code)->toBe($roles['receivable'])
        ->and((string) $lineas[1]->credit)->toBe('400.0000');

    // 4. Y LAS CUOTAS: el pago se aplica a la MAS ANTIGUA primero, y la
    //    cuota queda cobrada cuando lo cobrado de ella es todo lo que debia.
    $cuotas = DB::table('loan_schedules')
        ->where('loan_id', $prestamo->loanId)
        ->orderBy('number')
        ->get();

    expect((string) $cuotas[0]->paid_amount)->toBe('400.0000')
        ->and((string) $cuotas[0]->status)->toBe('pending')
        ->and((string) $cuotas[1]->paid_amount)->toBe('0.0000');

    // 5. Y EL PRESTAMO sigue ACTIVO: todavia debe.
    expect($resultado->status)->toBe('active')
        ->and((string) DB::table('loans')->where('id', $prestamo->loanId)->value('status'))->toBe('active');
});

/**
 * Y EL PRESTAMO QUEDA SALDADO CUANDO NO QUEDA NADA PENDIENTE.
 *
 * REGLA que fija: *el prestamo pagado es un hecho cerrado*. Y el estado lo
 * dice el propio prestamo, no un contador aparte.
 */
test('test_el_prestamo_queda_pagado_cuando_no_queda_nada_pendiente', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];
    $usuario = PosFixture::usuario($storeId);

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = LoanFixture::servicio();

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '0.0000',
        installmentCount: 2,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $negocio = new DateTimeImmutable(PosFixture::businessDate($storeId));
    $cuentas = (new PosContext(DB::connection()))->accounts();

    $servicio->activate(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
        actorId: $usuario->id,
    );

    $servicio->collect(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        amount: '500.0000',
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
        actorId: $usuario->id,
    );

    // Y EL ULTIMO PAGO SALDA el prestamo.
    $resultado = $servicio->collect(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        amount: '500.0000',
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
        actorId: $usuario->id,
    );

    expect($resultado->status)->toBe('paid')
        ->and((string) DB::table('loans')->where('id', $prestamo->loanId)->value('status'))->toBe('paid')
        ->and((string) $resultado->due)->toBe('0.0000');

    // Y LAS CUOTAS: las dos cobradas.
    $cuotas = DB::table('loan_schedules')->where('loan_id', $prestamo->loanId)->get();

    expect($cuotas)->toHaveCount(2);

    foreach ($cuotas as $cuota) {
        expect((string) $cuota->status)->toBe('paid');
    }

    // Y UN PRESTAMO PAGADO NO SE COBRA OTRA VEZ.
    expect(fn () => $servicio->collect(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        amount: '10.0000',
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
    ))->toThrow(DomainException::class);
});

/**
 * Y EL PAGO NO PUEDE SER MAS QUE LO QUE EL PRESTAMO DEBE.
 *
 * REGLA que fija: *no se cobra de mas*. El legacy comparaba contra un saldo
 * leido ANTES y sin transaccion, asi que dos cajas cobrando a la vez cobraban
 * de mas (su P0 #19). Aqui el prestamo se BLOQUEA y el pendiente se lee
 * DENTRO de la transaccion del cobro.
 */
test('test_el_pago_del_prestamo_no_puede_exceder_lo_que_debe', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];
    $usuario = PosFixture::usuario($storeId);

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = LoanFixture::servicio();

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '0.0000',
        installmentCount: 2,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $negocio = new DateTimeImmutable(PosFixture::businessDate($storeId));
    $cuentas = (new PosContext(DB::connection()))->accounts();

    $servicio->activate(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
        actorId: $usuario->id,
    );

    // Y EL COBRO DE MAS NO SE ACEPTA.
    expect(fn () => $servicio->collect(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        amount: '1000.0001',
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
    ))->toThrow(DomainException::class);

    // Y NO SE ESCRIBE NADA: ni cobro, ni movimiento, ni cuota cobrada.
    expect(DB::table('loan_payments')->count())->toBe(0)
        ->and(DB::table('customer_ledger_entries')->where('type', 'payment')->count())->toBe(0)
        ->and((string) DB::table('loan_schedules')->where('loan_id', $prestamo->loanId)->value('paid_amount'))->toBe('0.0000');
});
