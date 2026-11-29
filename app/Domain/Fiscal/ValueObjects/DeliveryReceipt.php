<?php

namespace App\Domain\Fiscal\ValueObjects;

use DateTimeImmutable;

/**
 * Acuse de la entrega del comprobante al destinatario.
 *
 * Y EL `deliveredAt` ES EL INSTANTE DEL ACUSE, no una confirmacion de
 * entrega: no la hay (el transporte por defecto es el registro), asi que el
 * estado que lleva es `sent` (lo que el transporte acepto) y nunca
 * `delivered`. Por eso la columna `delivered_at` de la base de datos queda
 * en `null`, y el `CHECK` del esquema lo prohibe.
 */
final readonly class DeliveryReceipt
{
    public function __construct(
        public string $channel,
        public string $address,
        public ProviderStatus $status,
        public DateTimeImmutable $deliveredAt,
    ) {}
}
