<?php

namespace App\Domain\GiftCard;

/**
 * Los MOVIMIENTOS del libro de una tarjeta de regalo.
 *
 * REGLA que fija este enum: *el signo del importe va en el importe, nunca en el
 * tipo*. Un movimiento POSITIVO CONCEDE valor (la emision y la recarga) y uno
 * NEGATIVO lo EXIGUE (el gasto y la cancelacion). El tipo dice QUE paso; el
 * signo, en que sentido. Es el mismo criterio del libro del cliente
 * (`customer_ledger_entries`), y por eso los dos libros se leen igual.
 *
 * Y LOS CUATRO SON LA VIDA DE UNA TARJETA, y ninguno mas:
 *
 *  - `Issued`: la EMISION. La tarjeta nace, y el valor concedido es un
 *    PASIVO (la tienda lo debe hasta que se gaste).
 *  - `TopUp`: la RECARGA. El valor concedido crece, y el dinero entra.
 *  - `Spent`: el GASTO. La tarjeta paga una venta, y su pasivo se convierte
 *    en ingreso.
 *  - `Cancelled`: la CANCELACION. La tarjeta no se borra: se cancela, y el
 *    destino de su saldo queda ESCRITO.
 */
enum GiftCardMovement: string
{
    /** La EMISION: la tarjeta nace con el valor concedido. */
    case Issued = 'issued';

    /** La RECARGA: la tarjeta vale mas. */
    case TopUp = 'topup';

    /** El GASTO: la tarjeta paga una venta. */
    case Spent = 'spent';

    /** La CANCELACION: la tarjeta deja de valer y su saldo tiene destino. */
    case Cancelled = 'cancelled';

    /**
     * ¿Este movimiento CONCEDE valor (suma) o lo EXIGUE (resta)?
     *
     * Y POR QUE EL SIGNO NO ESTA EN EL TIPO: el tipo ya dice lo que paso, y
     * el signo lo dice el importe. Un tipo con el signo dentro (`credit` y
     * `debit` para cada caso) multiplica los casos por dos y ninguna verdad.
     */
    public function concede(): bool
    {
        return $this === self::Issued || $this === self::TopUp;
    }
}
