<?php

use App\Domain\Sms\SmsStatus;

/**
 * F3-79-a — EL SMS ES UN OUTBOX, Y SUS ESTADOS SON CINCO.
 *
 * REGLA que fija: *un SMS esta PENDIENTE, EN CURSO, ENVIADO, FALLIDO o MUERTO*.
 * Y son cinco, ni uno mas: un estado que no esta aqui no existe.
 *
 * Y LA MAQUINA DE ESTADOS ES DEL SMS:
 *
 * ```
 *   pending ──el trabajo lo reclama──► sending ──el transporte lo acepta──► sent
 *      ▲                                   │
 *      │                                   └──el transporte lo rechaza──► failed
 *      │                                                                    │
 *      └────────el reproductor lo re-arma (quedan intentos)────────────────┘
 *                                                                           (se agotan) ──► dead
 * ```
 *
 * Y EL ESTADO DICE LO QUE SE PUEDE HACER: lo PENDIENTE y lo FALLIDO son lo que
 * el reproductor reclama, lo ENVIADO y lo MUERTO son TERMINALES (un envio
 * aceptado es un hecho, y uno que agoto sus intentos no se reintenta solo), y lo
 * EN CURSO tiene un trabajo encima (que lo suelta con su lease vencido).
 *
 * Y POR QUE HAY UN ESTADO MUERTO: un SMS que falla una y otra vez no se
 * reintenta PARA SIEMPRE. Al tope queda `dead`, con su motivo escrito, y a la
 * vista: un envio que se pierde en silencio es un envio que nadie sabe que
 * fallo. Reenviarlo es un ACTO HUMANO, no una mania del sistema.
 *
 * Y POR QUE EL SMS NO SE ENVIA DENTRO DE LA PETICION: el envio es de SEGUNDO
 * PLANO (el trabajador de la cola, y el comando que la reprise). Un mostrador
 * que espera a Twilio es un mostrador que se cuelga cuando Twilio se cae.
 */
test('test_el_sms_tiene_cinco_estados_y_cada_uno_dice_lo_que_se_puede_hacer', function () {
    expect(SmsStatus::cases())->toHaveCount(5);

    // EL PENDIENTE: el mensaje esta escrito y el transporte aun no lo ha visto.
    expect(SmsStatus::Pending->esTerminal())->toBeFalse()
        ->and(SmsStatus::Pending->esPendiente())->toBeTrue();

    // EL EN CURSO: un trabajo lo tiene encima.
    expect(SmsStatus::Sending->esTerminal())->toBeFalse()
        ->and(SmsStatus::Sending->esPendiente())->toBeFalse();

    // EL ENVIADO: el transporte lo acepto. Es un HECHO, y es TERMINAL.
    expect(SmsStatus::Sent->esTerminal())->toBeTrue()
        ->and(SmsStatus::Sent->esPendiente())->toBeFalse();

    // EL FALLIDO: el transporte lo rechazo. El reproductor lo re-arma.
    expect(SmsStatus::Failed->esTerminal())->toBeFalse()
        ->and(SmsStatus::Failed->esPendiente())->toBeTrue();

    // EL MUERTO: se agotaron los intentos. TERMINAL, y a la vista.
    expect(SmsStatus::Dead->esTerminal())->toBeTrue()
        ->and(SmsStatus::Dead->esPendiente())->toBeFalse();
});

/**
 * Y LOS ESTADOS SON LOS DEL ESQUEMA: el filtro del informe y el estado que se
 * guarda son el MISMO conjunto.
 *
 * REGLA que fija: *el informe filtra por los estados del SMS*. Y son los cinco,
 * porque los cinco cuentan: un SMS que nunca salio (pending) y uno que se
 * agoto (dead) son cosas distintas que el operador tiene que poder separar.
 */
test('test_los_filtros_del_informe_son_los_estados_del_sms', function () {
    expect(SmsStatus::filtros())->toBe(['pending', 'sending', 'sent', 'failed', 'dead']);
});
