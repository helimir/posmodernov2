<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La VENTA de una tarjeta que pertenece a una CAMPANA.
 *
 * REGLA que fija esta clase: *vender una tarjeta de campana es la venta de la
 * F3-34*: el dinero entra en la caja, la promocion es un gasto y el pasivo
 * nace. Lo que cambia es de donde sale el valor que concede la tarjeta (la
 * campana) y donde se carga su promocion (la categoria que declara la
 * campana).
 *
 * Y LO PAGADO lo dice el que cobra, y el VALOR CONCEDIDO lo dice la campana:
 * por eso aqui no viaja el valor concedido. El que lo pone es el dominio, que
 * lo lee de la campana de la tarjeta.
 *
 * Y LOS IMPORTES viajan como TEXTO decimal (`'80.0000'`), nunca como `float`.
 */
final readonly class GiftCardCampaignSellInput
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
