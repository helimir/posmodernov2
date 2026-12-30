<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Loan\LoanInput;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\LoanFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-68-f — LA FICHA DEL PRESTAMO Y SU LISTA: EL CALENDARIO, LOS COBROS Y LO
 * QUE DEBE.
 *
 * REGLA que fija: *el prestamo se lee con SU CALENDARIO*. Lo pendiente se
 * DERIVA de sus cuotas (nunca de un contador guardado), y los prestamos
 * cancelados tambien se ven: un prestamo cancelado es un hecho, y un hecho
 * que no se puede consultar no se puede defender.
 *
 * Y LAS TRES REGLAS DE ESTE TEST:
 *
 *  - LA FICHA trae el calendario, los cobros y las tres cifras (el total, lo
 *    cobrado y lo que debe).
 *  - LA LISTA trae el pendiente de cada prestamo y se acota por el estado.
 *  - UN PRESTAMO SE CANCELA, NO SE BORRA: y solo en borrador, y con motivo.
 */

/**
 * LA FICHA DEL PRESTAMO: su calendario, sus cobros y lo que debe.
 *
 * REGLA que fija: *lo pendiente se DERIVA de las cuotas*. El total es la suma
 * de sus cuotas, lo cobrado es la suma de lo cobrado de cada una, y lo que
 * debe es la diferencia.
 */
test('test_el_prestamo_se_lee_con_su_calendario_sus_cobros_y_lo_que_debe', function () {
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

    $ficha = $servicio->read($prestamo->loanId, $storeId);

    // 1. LAS CIFRAS: el total, lo cobrado y lo que debe.
    expect($ficha['total'])->toBe('1000.0000')
        ->and($ficha['paid'])->toBe('500.0000')
        ->and($ficha['due'])->toBe('500.0000')
        ->and($ficha['status'])->toBe('active')
        ->and($ficha['customer_name'])->toBe('Cliente del prestamo');

    // 2. EL CALENDARIO: las dos cuotas, con lo cobrado de cada una.
    expect($ficha['quotas'])->toHaveCount(2)
        ->and($ficha['quotas'][0]['number'])->toBe(1)
        ->and($ficha['quotas'][0]['amount'])->toBe('500.0000')
        ->and($ficha['quotas'][0]['paid_amount'])->toBe('500.0000')
        ->and($ficha['quotas'][0]['status'])->toBe('paid')
        ->and($ficha['quotas'][1]['paid_amount'])->toBe('0.0000');

    // 3. Y LOS COBROS: el dinero que ha entrado.
    expect($ficha['payments'])->toHaveCount(1)
        ->and($ficha['payments'][0]['amount'])->toBe('500.0000');
});

/**
 * Y LA LISTA: con el pendiente de cada prestamo, y acota por el estado.
 *
 * REGLA que fija: *la lista trae TODOS los prestamos, tambien los
 * cancelados*. Lo que acota es el filtro por estado (que es el conjunto
 * cerrado que declara el esquema).
 */
test('test_la_lista_de_prestamos_trae_el_pendiente_y_filtra_por_estado', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = LoanFixture::servicio();

    $borrador = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '0.0000',
        installmentCount: 2,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $otro = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '200.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    // 1. LA LISTA trae los dos, con su pendiente DERIVADO.
    $lista = $servicio->loans($storeId);

    expect($lista)->toHaveCount(2);

    foreach ($lista as $fila) {
        expect(in_array($fila['total'], ['1000.0000', '200.0000'], true))->toBeTrue()
            // Y LO QUE DEBE un prestamo en BORRADOR es cero: el dinero todavia
            // no ha salido de la caja, y nadie debe nada.
            ->and($fila['due'])->toBe('0.0000');
    }

    // 2. Y EL FILTRO acota por el estado.
    $enBorrador = $servicio->loans($storeId, 'draft');

    expect($enBorrador)->toHaveCount(2)
        ->and($servicio->loans($storeId, 'active'))->toHaveCount(0)
        ->and($servicio->loans($storeId, 'paid'))->toHaveCount(0);
});

/**
 * Y UN PRESTAMO SE CANCELA, NO SE BORRA: y solo en borrador, y con motivo.
 *
 * REGLA que fija: *un hecho no se borra*. Un prestamo activo ya tiene el
 * dinero fuera de la caja, y ese hecho no se cierra, se cobra.
 */
test('test_un_prestamo_se_cancela_con_motivo_y_solo_en_borrador', function () {
    $escenario = PosFixture::escenario();
    $storeId = $escenario['store_id'];
    $usuario = PosFixture::usuario($storeId);

    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = LoanFixture::servicio();

    $prestamo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '100.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    // 1. LA CANCELACION EXIGE MOTIVO.
    expect(fn () => $servicio->cancel($prestamo->loanId, $storeId, '  ', $usuario->id))->toThrow(DomainException::class);

    // 2. Y CON MOTIVO, EL PRESTAMO QUEDA CANCELADO, con su motivo y con quien
    //    lo cancelo. Y NO SE BORRA: la fila sigue ahi.
    $servicio->cancel($prestamo->loanId, $storeId, 'El cliente ya no lo quiere', $usuario->id);

    $fila = DB::table('loans')->where('id', $prestamo->loanId)->first();

    expect((string) $fila->status)->toBe('cancelled')
        ->and((string) $fila->cancel_reason)->toBe('El cliente ya no lo quiere')
        ->and((int) $fila->cancelled_by)->toBe((int) $usuario->id);

    // 3. Y UN PRESTAMO ACTIVO NO SE CANCELA: el dinero ya salio de la caja.
    $activo = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '100.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
        businessDate: PosFixture::businessDate($storeId),
        grantedAt: new DateTimeImmutable('now'),
    ));

    $negocio = new DateTimeImmutable(PosFixture::businessDate($storeId));

    $servicio->activate(
        loanId: $activo->loanId,
        storeId: $storeId,
        businessDate: $negocio,
        occurredAt: new DateTimeImmutable('now'),
        accounts: (new PosContext(DB::connection()))->accounts(),
        actorId: $usuario->id,
    );

    expect(fn () => $servicio->cancel($activo->loanId, $storeId, 'Ya no', $usuario->id))->toThrow(DomainException::class)
        ->and((string) DB::table('loans')->where('id', $activo->loanId)->value('status'))->toBe('active');
});
