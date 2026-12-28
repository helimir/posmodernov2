<?php

namespace App\Domain\Order;

use DateTimeImmutable;

/**
 * El pedido completo, tal como lo pide quien lo recibe.
 *
 * `seriesId` es la serie de los PEDIDOS (el papel `order`), y NUNCA la del
 * documento: el dominio comprueba el papel antes de reservar, porque un
 * pedido que quemara el correlativo FISCAL seria un numero fiscal quemado por
 * un documento que no es una venta (ADR-0001, ADR-0007).
 *
 * Y `businessDate` es el dia de NEGOCIO de la tienda, y `placedAt` el instante
 * en que se recibio: son DATOS, no calculos. El dominio no pide la hora al
 * reloj.
 */
final readonly class OrderInput
{
    /**
     * @param  list<OrderLineInput>  $lines
     */
    public function __construct(
        public int $storeId,
        /** El cliente del pedido: un compromiso es CON alguien. */
        public ?int $customerId,
        /** La serie que reparte el numero del pedido. */
        public int $seriesId,
        public array $lines,
        /** El dia de NEGOCIO de la tienda, como texto `Y-m-d`. */
        public string $businessDate,
        /** El instante en que se recibio el pedido. */
        public DateTimeImmutable $placedAt,
        /** Quien registra el pedido. */
        public ?int $actorId = null,
        /** La nota que escribe quien lo recibe. */
        public ?string $notes = null,
    ) {}
}
