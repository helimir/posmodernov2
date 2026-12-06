<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La RECARGA de una tarjeta de regalo: mas valor para la misma tarjeta.
 *
 * REGLA que fija esta clase: *recargar una tarjeta es OTRA VENTA*. El dinero
 * entra en la caja y el pasivo de la tienda sube: no es un movimiento del
 * saldo del cliente, es dinero nuevo en la gaveta.
 *
 * Y LA TARJETA ES LA MISMA: una recarga no crea una tarjeta nueva, y el
 * numero de la tarjeta no cambia. El libro de la tarjeta es UNO, y la recarga
 * es un movimiento MAS de ese libro.
 *
 * Y LA PROMOCION (lo concedido menos lo pagado) tambien se puede dar en una
 * recarga: es el mismo criterio que en la emision, y la diferencia es el
 * mismo gasto de marketing.
 *
 * Los importes viajan como TEXTO decimal (`'50.0000'`), nunca como `float`.
 */
final readonly class GiftCardTopUpInput
{
    /**
     * @param  array<string, string>  $accounts  Rol => codigo de cuenta.
     */
    public function __construct(
        public int $storeId,
        /** El NUMERO de la tarjeta que se recarga. */
        public string $cardNo,
        /** Lo que PAGA el cliente, como texto decimal. */
        public string $paidAmount,
        /** Lo que CONCEDE la recarga, como texto decimal. */
        public string $grantedAmount,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** El INSTANTE en que ocurre el hecho. */
        public DateTimeImmutable $issuedAt,
        /** El plan de cuentas de la tienda: rol => codigo. */
        public array $accounts,
        /** Quien registra la operacion. */
        public ?int $actorId = null,
    ) {}
}
