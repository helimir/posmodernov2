<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La CANCELACION de una tarjeta de regalo.
 *
 * REGLA que fija esta clase: *una tarjeta NO se borra: se cancela*. El
 * estado `cancelled` es el destino de la tarjeta, y su libro se queda: un
 * libro que se borra deja al pasivo sin rastro, y el pasivo sin rastro no
 * cuadra con la caja.
 *
 * Y EL MOTIVO ES OBLIGATORIO: una cancelacion sin motivo es una cancelacion
 * que nadie sabe defender despues (el mismo criterio que la anulacion de un
 * gasto).
 *
 * Y EL DESTINO DEL SALDO QUEDA ESCRITO: el saldo que la tarjeta tenia al
 * cancelarse no se devuelve al cliente (el dinero estaba en la gaveta desde
 * que se vendio la tarjeta), y no se pierde en silencio: se escribe en el
 * libro y en el asiento.
 *
 * @see GiftCardService::cancel() El asiento y el destino del saldo.
 */
final readonly class GiftCardCancelInput
{
    /**
     * @param  array<string, string>  $accounts  Rol => codigo de cuenta.
     */
    public function __construct(
        public int $storeId,
        /** El NUMERO de la tarjeta que se cancela. */
        public string $cardNo,
        /** POR QUE se cancela la tarjeta. Obligatorio. */
        public string $reason,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** El INSTANTE en que ocurre el hecho. */
        public DateTimeImmutable $issuedAt,
        /** El plan de cuentas de la tienda: rol => codigo. */
        public array $accounts,
        /** Quien cancela la tarjeta. */
        public ?int $actorId = null,
    ) {}
}
