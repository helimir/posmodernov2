<?php

namespace App\Domain\Fiscal\ValueObjects;

use DateTimeImmutable;

/**
 * Acuse de la entrega del comprobante al destinatario.
 *
 * Y EL `sentAt` ES EL INSTANTE EN QUE EL TRANSPORTE ACEPTO EL ENVIO, y el
 * `deliveredAt` es la entrega REAL: no la hay. El transporte por defecto es el
 * registro, y nadie confirma que el correo llegara, asi que `deliveredAt` es
 * `null` y la columna `delivered_at` de la base de datos tambien (su `CHECK`
 * lo prohibe).
 *
 * Y POR QUE EL `deliveredAt` ES NULLABLE Y NO OBLIGATORIO: un objeto que
 * obliga a rellenar el instante de una entrega que nadie ha confirmado
 * obliga a MENTIR. Nullable es la forma honesta de decir "no lo se".
 */
final readonly class DeliveryReceipt
{
    public function __construct(
        public string $channel,
        public string $address,
        public ProviderStatus $status,
        public DateTimeImmutable $sentAt,
        public ?DateTimeImmutable $deliveredAt = null,
    ) {}
}
