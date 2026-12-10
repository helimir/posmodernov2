<?php

namespace App\Domain\Accounting\Enums;

/**
 * EL ESTADO del dia de caja: los TRES estados de la misma pantalla.
 *
 * REGLA que fija este enum: *la caja tiene DOS estados y el dia tiene TRES*.
 * El tercero no es un estado de la caja: es la AUSENCIA de la caja, y sin el
 * "no abierta" y "cerrada" son la MISMA palabra.
 *
 * Y ESO ES LO QUE ROMPIA EL MOSTRADOR: un dia que NUNCA se abrio y un dia que
 * YA se cerro enseñaban lo mismo, y el enlace llevaba a la pantalla del dia,
 * donde en el primer caso se puede abrir y en el segundo NO (reabrir es
 * `cash_day.reopen`, y es otro permiso). Un aviso que promete una accion que
 * no se puede hacer es una trampa, y una trampa en el mostrador cuesta una
 * venta.
 *
 * Y EL ESTADO LO DICE EL DOMINIO: este enum es el sitio donde viven los tres,
 * y las dos pantallas que los enseñan (la del dia y la del mostrador) los leen
 * de aqui. La pantalla no los deduce: los lee.
 *
 * Y LA CAJA ES POR TIENDA Y POR FECHA DE NEGOCIO: el estado es el de la caja
 * de ESA tienda en ESA fecha de negocio, y el de otra tienda no dice nada de
 * esta. Lo resuelve `CashRegisterService::stateFor()`, por la clave natural
 * `(store_id, business_date)`.
 */
enum CashDayState: string
{
    /** El dia que NUNCA se abrio: no hay caja para esa fecha de negocio. */
    case NotOpened = 'not_opened';

    /** La caja esta ABIERTA: se puede cobrar. */
    case Open = 'open';

    /** La caja esta CERRADA: ya se cerro, y reabrirla es otra operacion. */
    case Closed = 'closed';

    /**
     * EL ESTADO del dia, segun el estado de SU caja.
     *
     * REGLA que fija este metodo: *la caja ausente NO es una caja cerrada*.
     * `null` es un dia que nunca se abrio, y es un estado de verdad: sin el,
     * el mostrador no puede distinguir "no abierta" de "cerrada".
     *
     * Y UN ESTADO QUE LA BASE NO ADMITE NO ABRE LA CAJA DE NADIE: el lado
     * conservador. Una caja con un estado imposible no es una caja, y un
     * mostrador que la da por abierta deja cobrar sin un arqueo que contrastar.
     *
     * @param  string|null  $status  El estado de la caja: `open`, `closed`, o
     *                               `null` si no hay caja para esa fecha.
     */
    public static function fromRegisterStatus(?string $status): self
    {
        return match ($status) {
            'open' => self::Open,
            'closed' => self::Closed,
            default => self::NotOpened,
        };
    }
}
