<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Loan\LoanInput;
use App\Domain\Loan\LoanService;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;

/**
 * F3-68-b — EL PRESTAMO SE CONCEDE: SU NUMERO DE CUOTAS, SU CALENDARIO Y SU
 * BORRADOR.
 *
 * REGLA que fija: *un prestamo se ACUERDA antes de que el dinero salga*. El
 * alta es el pacto (el principal, el interes, el numero de cuotas y el
 * calendario), y el dinero sale de la caja cuando el prestamo se ACTIVA, que
 * es un acto aparte.
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - EL PRESTAMO NACE EN BORRADOR y con su CALENDARIO: el numero de cuotas
 *    pactadas reparte el total, y la ultima cuota absorbe la diferencia de
 *    redondeo.
 *  - EL DINERO NO SE MUEVE en el alta: ni la caja, ni el libro del cliente, ni
 *    el asiento. Un acuerdo no es un hecho contable.
 *  - EL PRESTAMO ES DE UN CLIENTE DE LA TIENDA: el credito del cliente es por
 *    tienda, y un prestamo que no se puede cobrar no sirve de nada.
 *  - UN PRESTAMO SIN PRINCIPAL POSITIVO O SIN CUOTAS NO SE CONCEDE: y lo que
 *    falla, falla ANTES de escribir nada.
 */

/**
 * EL PRESTAMO SE CONCEDE: con su total, sus cuotas y su calendario.
 *
 * REGLA que fija: *el interes del prestamo es SIMPLE y se calcula en el
 * servidor*. El total es el principal mas su interes, y el numero de cuotas
 * pactadas lo reparte.
 */
test('test_el_prestamo_se_concede_con_su_total_y_su_calendario_de_cuotas', function () {
    $storeId = CreditFixture::store();
    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = new LoanService(DB::connection());

    $resultado = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '1000.0000',
        interestPercentage: '10.0000',
        installmentCount: 3,
        businessDate: '2026-12-28',
        grantedAt: new DateTimeImmutable('2026-12-28T09:00:00-04:00'),
        actorId: null,
    ));

    // 1. EL TOTAL: el principal mas el interes SIMPLE (1000 + 100 = 1100).
    expect($resultado->total)->toBe('1100.0000')
        ->and($resultado->interest)->toBe('100.0000')
        ->and($resultado->principal)->toBe('1000.0000')
        ->and($resultado->installmentCount)->toBe(3)
        ->and($resultado->quota)->toBe('366.6667');

    // 2. EL CALENDARIO: las tres cuotas, con su importe y su vencimiento
    //    (mensual, y sin desbordarse).
    $cuotas = DB::table('loan_schedules')
        ->where('loan_id', $resultado->loanId)
        ->orderBy('number')
        ->get();

    expect($cuotas)->toHaveCount(3)
        ->and((string) $cuotas[0]->amount)->toBe('366.6667')
        ->and((string) $cuotas[1]->amount)->toBe('366.6667')
        // La ultima absorbe la diferencia de redondeo: la suma es el total.
        ->and((string) $cuotas[2]->amount)->toBe('366.6666')
        ->and((string) $cuotas[0]->due_date)->toBe('2027-01-28')
        ->and((string) $cuotas[1]->due_date)->toBe('2027-02-28')
        ->and((string) $cuotas[2]->due_date)->toBe('2027-03-28');

    // 3. Y LA CABECERA: el prestamo, con su estado y su cliente.
    $prestamo = DB::table('loans')->where('id', $resultado->loanId)->first();

    expect((string) $prestamo->status)->toBe('draft')
        ->and((int) $prestamo->customer_id)->toBe($clienteId)
        ->and((int) $prestamo->store_id)->toBe($storeId)
        ->and((string) $prestamo->principal)->toBe('1000.0000')
        ->and((string) $prestamo->interest_percentage)->toBe('10.0000')
        ->and((int) $prestamo->installment_count)->toBe(3);
});

/**
 * Y EL DINERO NO SE MUEVE EN EL ALTA.
 *
 * REGLA que fija: *un prestamo en borrador no ha movido un peso*. El dinero
 * sale de la caja cuando el prestamo se ACTIVA (un acto aparte, con su
 * permiso y su asiento), y hasta entonces no hay caja que mover, ni libro del
 * cliente que mover, ni asiento que escribir.
 */
test('test_el_prestamo_nace_en_borrador_y_el_dinero_aun_no_ha_salido', function () {
    $storeId = CreditFixture::store();
    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = new LoanService(DB::connection());

    $resultado = $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '500.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
        businessDate: '2026-12-28',
        grantedAt: new DateTimeImmutable('2026-12-28T09:00:00-04:00'),
    ));

    expect($resultado->status)->toBe('draft');

    // Y NO HAY DINERO MOVIDO: ni la caja, ni el libro del cliente, ni el
    // asiento contable.
    expect(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('customer_ledger_entries')->count())->toBe(0)
        ->and(DB::table('loan_payments')->count())->toBe(0);

    // Y EL SALDO del cliente es el de siempre: un prestamo en borrador no es
    // una deuda todavia.
    expect((string) DB::table('customer_stores')
        ->where('customer_id', $clienteId)
        ->value('balance'))->toBe('0.0000');
});

/**
 * Y EL PRESTAMO ES DE UN CLIENTE DE LA TIENDA.
 *
 * REGLA que fija: *el credito del cliente es por tienda*. Un prestamo a un
 * cliente que no tiene ficha en la tienda no se puede cobrar, y por eso no se
 * concede.
 */
test('test_un_prestamo_a_un_cliente_de_otra_tienda_no_se_concede', function () {
    $storeId = CreditFixture::store();
    $otraTienda = CreditFixture::store();
    $clienteId = CreditFixture::customer($otraTienda, 'Cliente de otra tienda');

    $servicio = new LoanService(DB::connection());

    expect(fn () => $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: '100.0000',
        interestPercentage: '0.0000',
        installmentCount: 1,
        businessDate: '2026-12-28',
        grantedAt: new DateTimeImmutable('2026-12-28T09:00:00-04:00'),
    )))->toThrow(DomainException::class);

    // Y NO SE ESCRIBE NADA: un prestamo que no se puede cobrar no se concede.
    expect(DB::table('loans')->count())->toBe(0)
        ->and(DB::table('loan_schedules')->count())->toBe(0);
});

/**
 * Y UN PRESTAMO SIN PRINCIPAL POSITIVO O SIN CUOTAS NO SE CONCEDE.
 *
 * REGLA que fija: *un prestamo de cero no es un prestamo, y un prestamo sin
 * cuotas no tiene calendario que repartir*. Y lo que falla, falla ANTES de
 * escribir nada.
 */
test('test_un_prestamo_sin_principal_positivo_o_sin_cuotas_no_se_concede', function () {
    $storeId = CreditFixture::store();
    $clienteId = CreditFixture::customer($storeId, 'Cliente del prestamo');

    $servicio = new LoanService(DB::connection());

    $concede = fn (string $principal, int $cuotas) => $servicio->grant(new LoanInput(
        storeId: $storeId,
        customerId: $clienteId,
        principal: $principal,
        interestPercentage: '10.0000',
        installmentCount: $cuotas,
        businessDate: '2026-12-28',
        grantedAt: new DateTimeImmutable('2026-12-28T09:00:00-04:00'),
    ));

    // 1. EL PRINCIPAL tiene que ser POSITIVO.
    expect(fn () => $concede('0.0000', 3))->toThrow(DomainException::class)
        ->and(fn () => $concede('-100.0000', 3))->toThrow(DomainException::class);

    // 2. Y LAS CUOTAS tienen que ser al menos UNA.
    expect(fn () => $concede('100.0000', 0))->toThrow(DomainException::class);

    // 3. Y NO SE ESCRIBE NADA.
    expect(DB::table('loans')->count())->toBe(0)
        ->and(DB::table('loan_schedules')->count())->toBe(0);
});
