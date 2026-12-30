<?php

namespace App\Domain\Sms;

use DateTimeImmutable;

/**
 * LO QUE RESPONDIÓ EL TRANSPORTE.
 *
 * REGLA que fija esta clase: *la respuesta dice si lo acepto y por que no*.
 * El `detalle` es lo que se escribe en la fila del mensaje: si lo acepto, es
 * su identificador (el numero de envio del transporte, que es lo que se puede
 * auditar); si no, es su motivo.
 *
 * Y EL INSTANTE es el de la RESPUESTA, no el del envio: es lo que el
 * transporte dice, y no lo que el sistema cree.
 *
 * Y NO HAY UN "ENTREGADO": nadie confirma que el SMS llegara al telefono. Un
 * estado que afirma una entrega que nadie ha confirmado obliga a MENTIR (el
 * mismo criterio que el acuse de la entrega).
 */
final readonly class SmsRespuesta
{
    public function __construct(
        public bool $aceptado,
        public string $detalle,
        public DateTimeImmutable $instante,
    ) {}

    /**
     * EL TRANSPORTE LO ACEPTO: el detalle es su identificador.
     */
    public static function aceptada(string $detalle): self
    {
        return new self(true, $detalle, new DateTimeImmutable);
    }

    /**
     * EL TRANSPORTE LO RECHAZO: el detalle es su motivo.
     */
    public static function rechazada(string $motivo): self
    {
        return new self(false, $motivo, new DateTimeImmutable);
    }
}
