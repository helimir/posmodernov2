<?php

namespace App\Domain\Quotation;

/**
 * El CONJUNTO CERRADO de los estados de una cotizacion.
 *
 * REGLA que fija este enum: *una cotizacion esta EMITIDA, CONVERTIDA en venta
 * o CANCELADA*. Y son tres, ni uno mas: un estado que no esta aqui no existe.
 *
 * Y LA CADUCIDAD NO ES UN ESTADO: es la FECHA DE VALIDEZ, que ya vive en la
 * fila. Una cotizacion cuya fecha ya paso se ve caducada sin que su estado
 * cambie, y por eso el filtro `expired` NO es un estado sino una CONDICION
 * (la fecha de validez ya pasada).
 *
 * Y EL ESTADO DICE QUE SE PUEDE HACER: solo la EMITIDA se puede cancelar, y
 * solo la EMITIDA se puede convertir en venta. La convertida ya es una venta
 * (y se ve en las ventas), y la cancelada es una oferta cerrada (y no se
 * cobra).
 */
enum QuotationStatus: string
{
    /** EMITIDA: la oferta esta en pie, esperando que el cliente la acepte. */
    case Issued = 'issued';

    /** CONVERTIDA: la oferta fue aceptada y ya es una VENTA. */
    case Accepted = 'accepted';

    /** CANCELADA: la oferta se cerro, con su motivo. */
    case Cancelled = 'cancelled';

    /**
     * El FILTRO de las CADUCADAS: no es un estado, es la fecha de validez ya
     * pasada.
     */
    public const FILTRO_CADUCADA = 'expired';

    /**
     * ¿Se puede CANCELAR en este estado?
     *
     * REGLA que fija este metodo: *solo la emitida*. La convertida ya es una
     * venta (se anula como una venta, por su propio camino) y la cancelada ya
     * esta cerrada (se cancela dos veces no es una cancelacion).
     */
    public function esCancelable(): bool
    {
        return $this === self::Issued;
    }

    /**
     * ¿Se puede CONVERTIR en venta en este estado?
     *
     * REGLA que fija este metodo: *solo la emitida*. Una oferta convertida ya
     * es una venta, y una cancelada es una oferta cerrada.
     */
    public function esConvertible(): bool
    {
        return $this === self::Issued;
    }

    /**
     * Los ESTADOS que la pantalla puede filtrar, y el derivado.
     *
     * @return list<string>
     */
    public static function filtros(): array
    {
        return [
            self::Issued->value,
            self::Accepted->value,
            self::Cancelled->value,
            self::FILTRO_CADUCADA,
        ];
    }
}
