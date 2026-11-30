<?php

namespace App\Domain\Fiscal\ValueObjects;

/**
 * El RESULTADO de decidir una entrega del comprobante.
 *
 * REGLA que fija este objeto: *un resultado que no describe ninguna entrega
 * es peor que un error*. Por eso el resultado dice SI se ha encolado, si no
 * habia destinatario, o si el comprobante todavia no estaba emitido: nunca un
 * "hecho" que no ocurrio.
 *
 * Y TODO RESULTADO LLEVA SU MOTIVO: quien lo lee (el mostrador, el
 * reproductor) tiene que saber POR QUE no se envio el correo, y "no se pudo
 * entregar" no es un motivo.
 *
 * Y LOS ESTADOS SON GENERICOS: el canal los decide el transporte, y el
 * `sent` de la base de datos es el mismo `sent` que dice aqui.
 */
final readonly class DeliveryOutcome
{
    /**
     * La entrega esta ENCOLADA: el acuse va a `sent`.
     */
    public const ENCOLADO = 'scheduled';

    /**
     * No habia DESTINATARIO: el comprobante no tiene a quien entregarlo.
     */
    public const SIN_DESTINATARIO = 'no_recipient';

    /**
     * La entrega ya estaba HECHA: no se repite.
     */
    public const YA_ENVIADO = 'already_sent';

    /**
     * La entrega esta EN CURSO: un trabajo la tiene y esta enviando.
     */
    public const EN_CURSO = 'in_flight';

    /**
     * El comprobante NO ESTA EMITIDO: un borrador no se entrega.
     */
    public const NO_EMITIDO = 'not_issued';

    /**
     * La entrega esta APAGADA: el interruptor de la entrega esta en off.
     */
    public const APAGADO = 'disabled';

    /**
     * Se AGOTARON los intentos: el acuse quedo muerto y no se reintenta.
     */
    public const MUERTO = 'dead';

    public function __construct(
        public string $status,
        public ?string $channel = null,
        public ?string $address = null,
        public ?int $deliveryId = null,
        public ?string $message = null,
    ) {}

    /**
     * El resultado de una entrega que NO se ha encolado.
     */
    public static function sinEntrega(string $status, string $message): self
    {
        return new self(status: $status, message: $message);
    }

    /**
     * El resultado de una entrega ENCOLADA.
     */
    public static function encolado(string $channel, string $address, int $deliveryId): self
    {
        return new self(
            status: self::ENCOLADO,
            channel: $channel,
            address: $address,
            deliveryId: $deliveryId,
            message: 'El correo queda encolado: el transporte lo acepta en cuanto lo toma el trabajador.',
        );
    }

    /**
     * El resultado de una entrega que YA estaba hecha.
     */
    public static function yaEnviado(string $channel, string $address, int $deliveryId, string $message): self
    {
        return new self(
            status: self::YA_ENVIADO,
            channel: $channel,
            address: $address,
            deliveryId: $deliveryId,
            message: $message,
        );
    }

    /**
     * El resultado de una entrega que YA esta en camino.
     */
    public static function enCurso(string $channel, string $address, int $deliveryId, string $message): self
    {
        return new self(
            status: self::EN_CURSO,
            channel: $channel,
            address: $address,
            deliveryId: $deliveryId,
            message: $message,
        );
    }
}
