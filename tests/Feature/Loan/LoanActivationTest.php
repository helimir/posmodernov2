<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\LedgerWriter;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Exceptions\DomainException;
use App\Domain\Loan\LoanInput;
use App\Domain\Loan\LoanService;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-68-d — EL DINERO DEL PRESTAMO SALE: LA CAJA BAJA, LA CARTERA SUBE Y EL
 * CLIENTE DEBE.
 *
 * REGLA que fija: *un prestamo es dinero que SALE de la caja*. Y lo que sale,
 * sale con traza: la caja del dia baja, la cartera sube con el total, los
 * ingresos se llevan el interes y el LIBRO DEL CLIENTE registra la deuda que
 * nace.
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - LA CAJA DEL DIA TIENE QUE ESTAR ABIERTA: el dinero sale de ella, y un
 *    movimiento de una caja que no existe mueve un saldo que no hay.
 *  - EL ASIENTO es de tipo `loan` y tiene TRES lineas: la cartera debita el
 *    total, la caja acredita el principal y los ingresos acreditan el interes.
 *  - EL LIBRO DEL CLIENTE registra el total con su propio tipo (`loan`): el
 *    cliente ahora debe ese dinero, y su saldo lo dice.
 *  - SOLO SE ACTIVA UN PRESTAMO EN BORRADOR, y una sola vez: dos personas que
 *    activen el mismo prestamo no pueden dar el dinero dos veces.
 */

/**
 * EL PRESTAMO ACTIVADO: la caja baja, la cartera sube y el cliente debe.
 *
 * REGLA que fija: *el dinero del prestamo sale de la caja y entra en la
 * cartera*. Y el cliente lo debe: el libro del cliente sube el TOTAL (el
 * principal mas el interes), porque el prestamo es una deuda que nace.
 */
test('test_el_prestamo_activado_mueve_el_dinero_en_la_caja_y_en_el_libro_del_cliente', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];
    $usuario = PosFixture::usuario($storeId);

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = new LoanService(
        DB::connection(),
        new CustomerBalanceService(DB::connection()),
        new LedgerWriter(DB::connection()),
    );

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '10.0000',
        installmentCount: 3,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $servicio->activate(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        businessDate: new DateTimeImmutable(PosFixture::businessDate($storeId)),
        occurredAt: new DateTimeImmutable(PosFixture::businessDate($storeId).' 10:00:00'),
        accounts: (new PosContext(DB::connection()))->accounts(),
        actorId: $usuario->id,
    );

    // 1. EL PRESTAMO queda ACTIVO, con quien dio el dinero.
    $fila = DB::table('loans')->where('id', $prestamo->loanId)->first();

    expect((string) $fila->status)->toBe('active')
        ->and((int) $fila->activated_by)->toBe((int) $usuario->id)
        ->and($fila->activated_at)->not->toBeNull();

    // 2. EL LIBRO DEL CLIENTE: el cliente debe el TOTAL (1100), con su propio
    //    tipo, y su cache lo dice.
    $movimiento = DB::table('customer_ledger_entries')->where('customer_id', $clienteId)->first();

    expect((string) $movimiento->type)->toBe('loan')
        ->and((string) $movimiento->amount)->toBe('1100.0000')
        ->and((string) DB::table('customer_stores')
            ->where('customer_id', $clienteId)
            ->value('due'))->toBe('1100.0000');

    // 3. EL ASIENTO: la cartera debita el total, la caja acredita el
    //    principal y los ingresos acreditan el interes.
    $asiento = DB::table('ledger_entries')
        ->join('ledger_entry_types', 'ledger_entry_types.id', '=', 'ledger_entries.entry_type_id')
        ->where('ledger_entries.reference_type', 'loan')
        ->where('ledger_entries.reference_id', $prestamo->loanId)
        ->first(['ledger_entries.*', 'ledger_entry_types.code as type_code']);

    expect($asiento)->not->toBeNull()
        ->and((string) $asiento->type_code)->toBe('loan')
        ->and((int) $asiento->store_id)->toBe($storeId);

    $lineas = DB::table('ledger_lines')->where('ledger_entry_id', (int) $asiento->id)->orderBy('id')->get();

    expect($lineas)->toHaveCount(3);

    $roles = (new ChartOfAccounts(DB::connection()))->roles($storeId);

    // Y LA CAJA acredita el PRINCIPAL (lo que salio de ella), no el total: el
    // interes no es efectivo, es ingreso.
    expect((string) $lineas[1]->account_code)->toBe($roles['cash'])
        ->and((string) $lineas[1]->debit)->toBe('0.0000')
        ->and((string) $lineas[1]->credit)->toBe('1000.0000')
        ->and((string) $lineas[2]->account_code)->toBe($roles['revenue'])
        ->and((string) $lineas[2]->credit)->toBe('100.0000');

    // Y EL ASIENTO CUADRA: lo que entra es lo que sale.
    $debe = '0';
    $haber = '0';

    foreach ($lineas as $linea) {
        $debe = bcadd($debe, (string) $linea->debit, 4);
        $haber = bcadd($haber, (string) $linea->credit, 4);
    }

    expect(bcsub($debe, $haber, 4))->toBe('0.0000')
        ->and(bcadd($debe, '0', 4))->toBe('1100.0000');
});

/**
 * Y LA CAJA DEL DIA TIENE QUE ESTAR ABIERTA.
 *
 * REGLA que fija: *el dinero sale de la caja del dia*. Y la caja del dia se
 * comprueba ANTES de escribir nada: sin caja para esa fecha, el saldo en
 * curso del dia se moveria con un saldo que no existe (el mismo criterio que
 * el gasto en efectivo).
 */
test('test_el_prestamo_no_se_activa_sin_caja_del_dia_abierta', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = new LoanService(
        DB::connection(),
        new CustomerBalanceService(DB::connection()),
        new LedgerWriter(DB::connection()),
    );

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '100.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    // Y LA CAJA DEL DIA NO ESTA ABIERTA: el escenario no la abre.
    expect(DB::table('cash_registers')->where('store_id', $storeId)->count())->toBe(0);

    // Y EL PRESTAMO NO SE ACTIVA: no hay caja de la que salga el dinero.
    expect(fn () => $servicio->activate(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        businessDate: new DateTimeImmutable(PosFixture::businessDate($storeId)),
        occurredAt: new DateTimeImmutable('now'),
        accounts: (new PosContext(DB::connection()))->accounts(),
    ))->toThrow(DomainException::class);

    // Y NO SE ESCRIBE NADA: el prestamo sigue en borrador, sin deuda y sin
    // asiento.
    expect((string) DB::table('loans')->where('id', $prestamo->loanId)->value('status'))->toBe('draft')
        ->and(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('customer_ledger_entries')->count())->toBe(0);
});

/**
 * Y SOLO SE ACTIVA UN PRESTAMO EN BORRADOR, Y UNA SOLA VEZ.
 *
 * REGLA que fija: *el dinero sale una vez*. Un prestamo ya activo no se
 * vuelve a activar (el dinero ya salio), y un prestamo que no esta en
 * borrador no se activa.
 */
test('test_un_prestamo_solo_se_activa_una_vez_y_solo_desde_el_borrador', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];
    $usuario = PosFixture::usuario($storeId);

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = new LoanService(
        DB::connection(),
        new CustomerBalanceService(DB::connection()),
        new LedgerWriter(DB::connection()),
    );

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '100.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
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

    // Y LA SEGUNDA VEZ NO SE DA EL DINERO OTRA VEZ.
    expect(fn () => $servicio->activate(
        loanId: $prestamo->loanId,
        storeId: $storeId,
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: $cuentas,
    ))->toThrow(DomainException::class);

    // Y SOLO HAY UN ASIENTO, y una sola deuda en el libro del cliente.
    expect(DB::table('ledger_entries')->count())->toBe(1)
        ->and(DB::table('customer_ledger_entries')->count())->toBe(1);
});
