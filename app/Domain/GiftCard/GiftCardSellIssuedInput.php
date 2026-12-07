<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La VENTA de una tarjeta que YA ESTA EMITIDA: la de una campana.
 *
 * REGLA que fija esta clase: *vender una tarjeta ya emitida es la misma venta
 * que la de la F3-34*. El dinero entra en la caja, lo que la tarjeta concede
 * es un PASIVO y la PROMOCION (lo concedido menos lo pagado) es un GASTO de
 * marketing.
 *
 * Y LA CATEGORIA DE LA PROMOCION la declara la CAMPANA, y por eso viaja aqui:
 * una campana y otra cargan su promocion en cuentas distintas, y la categoria
 * global es solo la de las tarjetas que se venden en el mostrador.
 *
 * Y LO PAGADO lo dice el que cobra (no la campana): lo que el cliente entrega
 * en el mostrador es un hecho del mostrador, y la campana declara el VALOR
 * que concede, no el precio que se cobra.
 *
 * Y LOS IMPORTES viajan como TEXTO decimal (`'80.0000'`), nunca como `float`.
 */
final readonly class GiftCardSellIssuedInput
{
    /**
     * @param  array<string, string>  $accounts  Rol => codigo de cuenta.
     */
    public function __construct(
        public int $storeId,
        /** El NUMERO de la tarjeta que se vende. */
        public string $cardNo,
        /** Lo que PAGA el cliente, como texto decimal. */
        public string $paidAmount,
        /** Lo que CONCEDE la tarjeta, como texto decimal. */
        public string $grantedAmount,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** El INSTANTE en que ocurre el hecho. */
        public DateTimeImmutable $issuedAt,
        /** El plan de cuentas de la tienda: rol => codigo. */
        public array $accounts,
        /** La CATEGORIA donde se carga la PROMOCION; `null` = la categoria global. */
        public ?string $promotionCategoryCode = null,
        /** Quien registra la operacion. */
        public ?int $actorId = null,
    ) {}
}
