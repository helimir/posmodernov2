<?php

namespace App\Domain\Pos;

use DateTimeImmutable;

/**
 * El PEDIDO EN ESPERA que se guarda: el carrito, su cliente y su tienda.
 *
 * REGLA que fija esta clase: *el pedido en espera se guarda con lo que el
 * cajero vio, no con lo que la base dice*.
 *
 * Y POR QUE `holdingId` EXISTE: recuperar un pedido NO crea uno nuevo. Volver
 * a apartar el mismo carrito ACTUALIZA el pedido que se recupero, y por eso
 * una compra a medias tiene UN pedido y no dos. Sin ese id, "apartar" y
 * "recuperar y volver a apartar" serian dos hechos distintos, y el mismo
 * pedido tendria dos filas: la segunda con el precio nuevo y la primera con
 * el viejo, y nadie sabria cual manda.
 *
 * Y EL `expiryDays` es DATO, no una regla del codigo: quien configura el
 * negocio decide cuanto aguanta un pedido en espera (`pos.holding_expiry_days`).
 */
final readonly class HoldingInput
{
    /**
     * @param  list<HoldingLineInput>  $lines
     */
    public function __construct(
        public int $storeId,
        /** El cliente del pedido; `null` si el cliente todavia no ha dado su nombre. */
        public ?int $customerId,
        /** La etiqueta que el cajero escribe ("vuelvo en un momento"). */
        public ?string $title,
        /** @var list<HoldingLineInput> */
        public array $lines,
        /** Quien aparta el pedido. */
        public ?int $actorId,
        /** El dia de NEGOCIO de la tienda: el reloj del mostrador es el suyo. */
        public DateTimeImmutable $businessDate,
        /** Cuantos dias de negocio vive el pedido en espera. */
        public int $expiryDays,
        /** El pedido que se vuelve a apartar, si es que se vuelve a apartar. */
        public ?int $holdingId = null,
    ) {}
}
