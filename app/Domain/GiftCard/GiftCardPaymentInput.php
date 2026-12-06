<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * El PAGO de una venta con una tarjeta de regalo.
 *
 * REGLA que fija esta clase: *el saldo de una tarjeta es un PASIVO, no
 * efectivo*. Pagar con una tarjeta NO mete dinero nuevo en la caja: el dinero
 * esta en la gaveta desde que la tarjeta se vendio, y aqui se convierte en
 * ingreso de la venta.
 *
 * Y LA TARJETA ES DE LA TIENDA: una tarjeta de otra tienda no existe (para
 * quien pregunta, no hay ninguna), y una tarjeta de un cliente no es el
 * credito del cliente: el libro de la tarjeta es SUYO.
 *
 * Y EL IMPORTE es lo que la tarjeta CUBRE de la venta: una tarjeta no da
 * cambio, y el cobro lo comprueba (el error lo dice).
 */
final readonly class GiftCardPaymentInput
{
    public function __construct(
        public int $storeId,
        /** El NUMERO de la tarjeta que paga. */
        public string $cardNo,
        /** Lo que la tarjeta CUBRE de la venta, como texto decimal. */
        public string $amount,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** La VENTA que la tarjeta paga; `null` si todavia no se ha escrito. */
        public ?int $saleId = null,
        /** El COMPROBANTE de la venta que la tarjeta paga. */
        public ?string $referenceNo = null,
        /** Quien cobra. */
        public ?int $actorId = null,
    ) {}
}
