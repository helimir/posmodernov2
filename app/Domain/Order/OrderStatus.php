<?php

namespace App\Domain\Order;

/**
 * El CONJUNTO CERRADO de los estados de un pedido.
 *
 * REGLA que fija este enum: *un pedido esta RECIBIDO, CONFIRMADO, CONVERTIDO
 * o CANCELADO*. Y son cuatro, ni uno mas: un estado que no esta aqui no existe.
 *
 * Y LA MAQUINA DE ESTADOS ES DEL PEDIDO, Y NO DE LA COTIZACION (ADR-0007):
 *
 * ```
 *   placed ──confirmar──► confirmed ──facturar──► converted
 *      │                      │
 *      └──cancelar───────────┴──cancelar──► cancelled
 * ```
 *
 * Y EL ESTADO DICE QUE SE PUEDE HACER: solo el `placed` se confirma, el
 * `placed` y el `confirmed` se cancelan, y solo el `confirmed` se convierte en
 * venta. El `converted` y el `cancelled` son TERMINALES: un pedido convertido
 * ES una venta (y se anula como una venta, por su propio camino), y un pedido
 * cancelado es un hecho cerrado.
 *
 * Y POR QUE NO ESTA EL `sent` DEL LEGACY: el `sent` del legacy era un estado
 * de COTIZACION reutilizado ("enviado al cliente"), y el v2 no tiene modulo de
 * despacho ni de transporte. Un estado sin funcion es un estado que nadie sabe
 * mover.
 */
enum OrderStatus: string
{
    /** RECIBIDO: el cliente lo pidio, y el negocio todavia no se lo ha compro. */
    case Placed = 'placed';

    /** CONFIRMADO: el negocio se compro el compromiso. De aqui se factura. */
    case Confirmed = 'confirmed';

    /** CONVERTIDO: el pedido es una VENTA. */
    case Converted = 'converted';

    /** CANCELADO: el pedido se cerro, con su motivo. */
    case Cancelled = 'cancelled';

    /**
     * ¿Se puede CONFIRMAR en este estado?
     *
     * REGLA que fija este metodo: *solo el recibido*. El confirmado ya esta
     * compro, y el cancelado ya esta cerrado.
     */
    public function esConfirmable(): bool
    {
        return $this === self::Placed;
    }

    /**
     * ¿Se puede CANCELAR en este estado?
     *
     * REGLA que fija este metodo: *el recibido y el confirmado*. El convertido
     * ya es una venta (se anula como una venta), y el cancelado ya esta
     * cerrado (se cancela dos veces no es una cancelacion).
     */
    public function esCancelable(): bool
    {
        return $this === self::Placed || $this === self::Confirmed;
    }

    /**
     * ¿Se puede CONVERTIR en venta en este estado?
     *
     * REGLA que fija este metodo: *solo el confirmado*. Un pedido sin
     * confirmar es una intencion, y una intencion no se cobra.
     */
    public function esConvertible(): bool
    {
        return $this === self::Confirmed;
    }

    /**
     * Los ESTADOS que la pantalla puede filtrar.
     *
     * @return list<string>
     */
    public static function filtros(): array
    {
        return [
            self::Placed->value,
            self::Confirmed->value,
            self::Converted->value,
            self::Cancelled->value,
        ];
    }
}
