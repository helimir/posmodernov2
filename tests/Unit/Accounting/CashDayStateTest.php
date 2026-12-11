<?php

use App\Domain\Accounting\Enums\CashDayState;

/**
 * EL ESTADO del dia de caja: los TRES estados de la misma pantalla.
 *
 * REGLA que fija este fichero: *la caja tiene DOS estados y el dia tiene
 * TRES*. El tercero no es un estado de la caja: es la AUSENCIA de la caja.
 *
 * Y SIN EL TERCERO, "no abierta" y "cerrada" son la MISMA palabra: el
 * mostrador no puede distinguirlas y le dice a la persona lo mismo en los dos
 * casos, que es como un mostrador acaba prometiendo una accion que no se
 * puede hacer.
 *
 * Y EL ESTADO LO DICE EL DOMINIO: el enum es el sitio donde viven los tres,
 * y las dos pantallas que los enseñan (la del dia y la del mostrador) los
 * leen de aqui y no los escriben por su cuenta.
 */

/**
 * Los TRES estados del dia: sin caja, abierta y cerrada.
 *
 * REGLA que fija: *el dia tiene tres estados y cada uno se dice*. Un estado
 * que no se distingue de otro es un estado que no existe.
 */
test('test_el_estado_del_dia_distingue_el_dia_sin_caja_del_abierta_y_del_cerrada', function () {
    expect(CashDayState::fromRegisterStatus(null)->value)->toBe('not_opened')
        ->and(CashDayState::fromRegisterStatus('open')->value)->toBe('open')
        ->and(CashDayState::fromRegisterStatus('closed')->value)->toBe('closed');
});

/**
 * Y LOS TRES VALORES son los del CONTRATO del prop: la pantalla los lee, y
 * un valor que no sea este no es un estado del dia.
 */
test('test_los_tres_estados_del_dia_son_los_del_contrato_del_prop', function () {
    expect(array_map(
        static fn (CashDayState $estado): string => $estado->value,
        CashDayState::cases(),
    ))->toBe(['not_opened', 'open', 'closed']);
});

/**
 * Un estado que la base NO admite no abre la caja de nadie.
 *
 * REGLA que fija: *el estado que no se puede leer es un dia que NO esta
 * abierto*. El lado conservador: una caja con un estado imposible no es una
 * caja, y un mostrador que la da por abierta deja cobrar sin un arqueo que
 * contrastar.
 */
test('test_un_estado_que_la_base_no_admite_es_un_dia_que_no_esta_abierto', function () {
    expect(CashDayState::fromRegisterStatus('inventado')->value)->toBe('not_opened');
});
