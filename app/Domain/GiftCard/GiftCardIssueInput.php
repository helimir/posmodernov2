<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La EMISION de una tarjeta de regalo: la tarjeta nace y todavia NO concede
 * valor.
 *
 * REGLA que fija esta clase: *emitir una tarjeta NO es venderla*. La tarjeta
 * existe, tiene su numero y su libro (con su movimiento `issued`), pero NO
 * entra dinero, NO nace ningun pasivo y su saldo es CERO: la promesa de la
 * tienda empieza cuando la tarjeta se VENDE.
 *
 * Y POR QUE LA TARJETA TIENE UN ESTADO PROPIO (`issued`): su estado dice que
 * todavia no se vendio, y asi no se puede usar como forma de pago. Una
 * tarjeta sin vender es un papel con un numero, no un pasivo.
 *
 * Y LA CAMPANA es OPCIONAL: una tarjeta puede emitirla el mostrador (la de la
 * F3-34, que nace vendiendose) o una campana (que nace sin vender).
 */
final readonly class GiftCardIssueInput
{
    public function __construct(
        public int $storeId,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** El INSTANTE en que ocurre el hecho. */
        public DateTimeImmutable $issuedAt,
        /** La CAMPANA a la que pertenece la tarjeta; `null` si no es de ninguna. */
        public ?int $campaignId = null,
        /** La FECHA DE CADUCIDAD (`Y-m-d`); `null` si no caduca. */
        public ?string $expiresAt = null,
        /** Quien emite la tarjeta. */
        public ?int $actorId = null,
    ) {}
}
