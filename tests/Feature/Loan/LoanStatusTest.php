<?php

use App\Domain\Loan\LoanStatus;

/**
 * F3-68-a — LOS ESTADOS DEL PRESTAMO: CUATRO, Y CADA UNO DICE LO QUE SE
 * PUEDE HACER.
 *
 * REGLA que fija: *un prestamo esta EN BORRADOR, ACTIVO, PAGADO o CANCELADO*.
 * Y son cuatro, ni uno mas: un estado que no esta aqui no existe.
 *
 * Y LA MAQUINA DE ESTADOS ES DEL PRESTAMO:
 *
 * ```
 *   draft ──dar el dinero──► active ──cobrarlo──► paid
 *      │
 *      └──cancelar──────────► cancelled
 * ```
 *
 * Y EL ESTADO DICE QUE SE PUEDE HACER: solo el `draft` se activa (el dinero
 * sale de la caja), solo el `active` se cobra (el dinero entra en la caja), y
 * solo el `draft` se cancela (antes de que el dinero salga, cerrar el papel no
 * cuesta nada). El `paid` y el `cancelled` son TERMINALES.
 *
 * Y POR QUE UN PRESTAMO ACTIVO NO SE CANCELA: el dinero ya salio de la caja,
 * y un prestamo que ya salio no se cierra, se COBRA. Si el cliente devuelve
 * el dinero, eso es un PAGO (y la deuda baja), y si la tienda condona la
 * deuda, eso es OTRO hecho (la condonacion), que no es este modulo.
 */
test('test_el_prestamo_tiene_cuatro_estados_y_cada_uno_dice_lo_que_se_puede_hacer', function () {
    expect(LoanStatus::cases())->toHaveCount(4);

    // EL BORRADOR: el prestamo esta acordado y el dinero AUN NO ha salido.
    expect(LoanStatus::Draft->esActivable())->toBeTrue()
        ->and(LoanStatus::Draft->esCobrable())->toBeFalse()
        ->and(LoanStatus::Draft->esCancelable())->toBeTrue()
        ->and(LoanStatus::Draft->esTerminal())->toBeFalse();

    // EL ACTIVO: el dinero salio de la caja, y la deuda del cliente subio.
    expect(LoanStatus::Active->esActivable())->toBeFalse()
        ->and(LoanStatus::Active->esCobrable())->toBeTrue()
        ->and(LoanStatus::Active->esCancelable())->toBeFalse()
        ->and(LoanStatus::Active->esTerminal())->toBeFalse();

    // EL PAGADO: la deuda esta saldada. Es TERMINAL.
    expect(LoanStatus::Paid->esCobrable())->toBeFalse()
        ->and(LoanStatus::Paid->esActivable())->toBeFalse()
        ->and(LoanStatus::Paid->esCancelable())->toBeFalse()
        ->and(LoanStatus::Paid->esTerminal())->toBeTrue();

    // EL CANCELADO: el papel se cerro antes de que el dinero saliera. Es
    // TERMINAL.
    expect(LoanStatus::Cancelled->esCobrable())->toBeFalse()
        ->and(LoanStatus::Cancelled->esActivable())->toBeFalse()
        ->and(LoanStatus::Cancelled->esCancelable())->toBeFalse()
        ->and(LoanStatus::Cancelled->esTerminal())->toBeTrue();
});

/**
 * Y LOS ESTADOS SON LOS DEL ESQUEMA: el filtro de la lista y el estado que se
 * guarda son el MISMO conjunto.
 *
 * REGLA que fija: *la lista filtra por los estados del prestamo*. El filtro
 * `due` del legacy (los prestamos que el cliente DEBE) es el estado `active`
 * del v2, y el `paid` del legacy es el estado `paid`: el v2 no repite los
 * nombres del legacy, repite el negocio.
 */
test('test_los_filtros_de_la_lista_son_los_estados_del_prestamo', function () {
    expect(LoanStatus::filtros())->toBe(['draft', 'active', 'paid', 'cancelled']);
});
