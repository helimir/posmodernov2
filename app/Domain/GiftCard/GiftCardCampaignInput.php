<?php

namespace App\Domain\GiftCard;

use DateTimeImmutable;

/**
 * La CAMPANA de tarjetas de regalo: el LOTE DECLARADO por la tienda.
 *
 * REGLA que fija esta clase: *una campana es un lote DECLARADO*. La tienda
 * declara su nombre, cuantas tarjetas, el saldo que concede cada una, la
 * caducidad y la categoria donde se carga su promocion. Y la campana EMITE las
 * tarjetas: un codigo por tarjeta, en el libro de cada una, como `issued`.
 *
 * Y LO QUE LA CAMPANA NO DECLARA: el PRECIO. Lo que el cliente paga en el
 * mostrador es un hecho del mostrador (lo dice el que cobra), y la campana
 * declara el VALOR que concede y donde se carga su promocion. Una campana
 * que declarase tambien el precio seria otra cosa: el precio de una
 * promocion cambia con el cliente.
 *
 * Y LA CATEGORIA DE LA PROMOCION es un DATO (una fila de
 * `expense_categories`), no un literal: la cuenta en la que se carga un gasto
 * la decide el negocio, y por eso la declara la campana y no el codigo.
 */
final readonly class GiftCardCampaignInput
{
    public function __construct(
        public int $storeId,
        /** El NOMBRE de la campana: como la llama el negocio. */
        public string $name,
        /** CUANTAS tarjetas emite la campana. */
        public int $cardCount,
        /** El SALDO que concede cada tarjeta, como texto decimal. */
        public string $grantedAmount,
        /** La FECHA DE CADUCIDAD (`Y-m-d`); `null` si no caduca. */
        public ?string $expiresAt,
        /** La CATEGORIA de gasto donde se carga la promocion de la campana. */
        public int $promotionCategoryId,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** El INSTANTE en que ocurre el hecho. */
        public DateTimeImmutable $issuedAt,
        /** Quien declara la campana. */
        public ?int $actorId = null,
    ) {}
}
