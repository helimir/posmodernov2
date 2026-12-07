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
 * Y LOS CINCO SON LA VIDA DE UNA TARJETA, y ninguno mas:
 *
 *  - `Issued`: la EMISION. La tarjeta nace. En la venta de la F3-34 la
 *    emision y la venta son el MISMO hecho, y por eso este movimiento lleva
 *    el valor concedido; en una CAMPANA son dos hechos, y la emision no
 *    concede nada: la promesa de la tienda empieza cuando la tarjeta se
 *    vende.
 *  - `TopUp`: la RECARGA. El valor concedido crece, y el dinero entra.
 *  - `Sold`: la VENTA de una tarjeta que ya estaba emitida. El valor
 *    concedido nace aqui, con lo pagado y la promocion.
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

    /** La VENTA: la tarjeta ya emitida concede su valor. */
    case Sold = 'sold';

    /** El GASTO: la tarjeta paga una venta. */
    case Spent = 'spent';

    /** La CANCELACION: la tarjeta deja de valer y su saldo tiene destino. */
    case Cancelled = 'cancelled';

    /**
     * ¿Este movimiento CONCEDE valor (suma) o lo EXIGE (resta)?
     *
     * Y POR QUE EL SIGNO NO ESTA EN EL TIPO: el tipo ya dice lo que paso, y
     * el signo lo dice el importe. Un tipo con el signo dentro (`credit` y
     * `debit` para cada caso) multiplica los casos por dos y ninguna verdad.
     */
    public function concede(): bool
    {
        return $this === self::Issued || $this === self::TopUp || $this === self::Sold;
    }
}
