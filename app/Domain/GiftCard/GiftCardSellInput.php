<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La VENTA de una tarjeta de regalo: el precio que paga el cliente y el valor
 * que la tarjeta concede.
 *
 * REGLA que fija esta clase: *vender una tarjeta es una VENTA*. El dinero
 * entra en la caja (el debito del asiento es de la caja) y lo que la tarjeta
 * concede es un PASIVO (la tienda lo debe hasta que se gaste).
 *
 * Y EL VALOR CONCEDEDO PUEDE SER MAYOR QUE EL PAGADO: esa diferencia es la
 * PROMOCION (una campana que da mas de lo que cobra), y es un GASTO de
 * marketing de la tienda, NO un descuento. Un descuento bajaria el ingreso de
 * la venta y descuadraria el pasivo de la tarjeta: el descuento es del
 * CARRIJO, y aqui no hay carrito.
 *
 * Los importes viajan como TEXTO decimal (`'40.0000'`), nunca como `float`.
 */
final readonly class GiftCardSellInput
{
    /**
     * @param  array<string, string>  $accounts  Rol => codigo de cuenta.
     */
    public function __construct(
        public int $storeId,
        /** El cliente de la tarjeta; `null` si la tarjeta es ANONIMA. */
        public ?int $customerId,
        /** Lo que PAGA el cliente, como texto decimal. */
        public string $paidAmount,
        /** Lo que CONCEDE la tarjeta, como texto decimal. */
        public string $grantedAmount,
        /** La FECHA DE CADUCIDAD (`Y-m-d`); `null` si no caduca. */
        public ?string $expiresAt,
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
