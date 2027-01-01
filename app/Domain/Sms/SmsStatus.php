<?php

namespace App\Domain\Sms;

/**
 * El CONJUNTO CERRADO de los estados de un SMS.
 *
 * REGLA que fija este enum: *un SMS esta PENDIENTE, EN CURSO, ENVIADO, FALLIDO
 * o MUERTO*. Y son cinco, ni uno mas: un estado que no esta aqui no existe.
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
 * Y EL ESTADO DICE QUE SE PUEDE HACER:
 *
 *  - lo `pending` y lo `failed` son lo que el REPRODUCTOR reclama: el primero
 *    nunca salio, y el segundo lo rechazo el transporte (con intentos
 *    todavia disponibles);
 *  - lo `sending` tiene un trabajo encima: no se toca, salvo que el proceso
 *    muera y su lease caduque (y entonces lo vuelve a reclamar el mismo
 *    reclamo atomico);
 *  - lo `sent` y lo `dead` son TERMINALES: un envio que el transporte acepto es
 *    un HECHO, y uno que agoto sus intentos no se reintenta solo.
 *
 * Y POR QUE HAY UN ESTADO MUERTO: un SMS que falla una y otra vez no se
 * reintenta PARA SIEMPRE. Al tope queda `dead`, con su motivo escrito y a la
 * vista: un envio que se pierde en silencio es un envio que nadie sabe que
 * fallo. Reenviarlo es un ACTO HUMANO, no una mania del sistema.
 *
 * Y POR QUE NO HAY UN ESTADO "ENTREGADO": el transporte dice que lo ACEPTO, y
 * nadie confirma que llegara al telefono. Un estado que afirma una entrega que
 * nadie ha confirmado obliga a MENTIR.
 *
 * Y EL SMS NO SE ENVIA DENTRO DE LA PETICION: el envio es de SEGUNDO PLANO (el
 * trabajador de la cola, y el comando que la reprise). Un mostrador que espera
 * a Twilio es un mostrador que se cuelga cuando Twilio se cae.
 */
enum SmsStatus: string
{
    /** PENDIENTE: el mensaje esta escrito y el transporte aun no lo ha visto. */
    case Pending = 'pending';

    /** EN CURSO: un trabajo lo ha reclamado y esta enviando. */
    case Sending = 'sending';

    /** ENVIADO: el transporte lo acepto. Es un hecho. Terminal. */
    case Sent = 'sent';

    /** FALLIDO: el transporte lo rechazo, y el motivo quedo escrito. */
    case Failed = 'failed';

    /** MUERTO: se agotaron los intentos. No se reintenta y no se pierde en silencio. Terminal. */
    case Dead = 'dead';

    /**
     * ¿Este estado es TERMINAL?
     *
     * REGLA que fija este metodo: *el enviado y el muerto*. Un envio que el
     * transporte acepto no se vuelve a mover, y uno que agoto sus intentos se
     * queda a la vista: reenviarlo es un acto humano, no automatico.
     */
    public function esTerminal(): bool
    {
        return $this === self::Sent || $this === self::Dead;
    }

    /**
     * ¿Este mensaje lo tiene que reclamar el REPRODUCTOR?
     *
     * REGLA que fija este metodo: *el pendiente y el fallido*. El pendiente
     * nunca salio (o el trabajo no llego a encolarse), y el fallido lo rechazo
     * el transporte. El que esta EN CURSO no se reclama: lo tiene un trabajo,
     * y el que esta RESUELTO no se reclama nunca.
     */
    public function esPendiente(): bool
    {
        return $this === self::Pending || $this === self::Failed;
    }

    /**
     * ¿Este mensaje se puede REENVIAR?
     *
     * REGLA que fija este metodo: *solo lo que fallo o se agoto*. Un mensaje
     * `sent` es un HECHO (el transporte lo acepto) y no se reenvia; uno
     * `pending` todavia no ha salido y no necesita que nadie lo mande otra vez.
     *
     * Y EL REENVIO ES UN ACTO HUMANO: el que lo pide sabe por que lo pide (el
     * numero estaba mal, la credencial ya esta, el cliente se lo pide).
     */
    public function esReenviable(): bool
    {
        return $this === self::Failed || $this === self::Dead;
    }

    /**
     * Los ESTADOS que el informe puede filtrar.
     *
     * @return list<string>
     */
    public static function filtros(): array
    {
        return [
            self::Pending->value,
            self::Sending->value,
            self::Sent->value,
            self::Failed->value,
            self::Dead->value,
        ];
    }
}
