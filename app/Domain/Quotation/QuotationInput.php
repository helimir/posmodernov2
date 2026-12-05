<?php

namespace App\Domain\Quotation;

use DateTimeImmutable;

/**
 * La cotizacion completa, tal como la pide la caja.
 *
 * `seriesId` es la serie de las COTIZACIONES (el papel `quotation`), y NUNCA
 * la del documento: el dominio comprueba el papel antes de reservar, porque
 * una cotizacion que quemara el correlativo FISCAL seria un numero fiscal
 * quemado por un documento que no es una venta.
 *
 * `validUntil` es LA FECHA DE VALIDEZ, y se DECLARA al crear la cotizacion:
 * es la fecha en la que la oferta deja de valer, y se declara aqui, no se
 * deduce.
 *
 * Y `businessDate` y `issuedAt` son DATOS, no calculos: el dominio no pide la
 * hora al reloj. La fecha de negocio es la que manda la caja, y puede no ser
 * el dia de emision.
 */
final readonly class QuotationInput
{
    /**
     * @param  list<QuotationLineInput>  $lines
     */
    public function __construct(
        public int $storeId,
        /** El cliente de la cotizacion: un documento es PARA el cliente. */
        public ?int $customerId,
        /** La serie que reparte el numero de la cotizacion. */
        public int $seriesId,
        public array $lines,
        /** LA FECHA DE VALIDEZ, declarada al crear la cotizacion. */
        public string $validUntil,
        /** El instante de emision de la oferta. */
        public DateTimeImmutable $issuedAt,
        /** La FECHA DE NEGOCIO: la que manda la caja. */
        public DateTimeImmutable $businessDate,
        /** Quien registra la operacion. */
        public ?int $actorId = null,
        /** La nota que escribe el cajero. */
        public ?string $notes = null,
    ) {}
}
