<?php

namespace App\Domain\Order;

/**
 * Una linea del pedido, tal como se le pide al cliente.
 *
 * `unitPrice` es el PRECIO PEDIDO, no el de catalogo: un pedido es un
 * COMPROMISO de precio, y ese precio se queda congelado en el momento de
 * pedir. Si el precio de la tienda cambia despues, al pedido se le cobra lo
 * pedido.
 *
 * Los importes son TEXTO decimal: las columnas son `numeric(25,4)` y un
 * `float` no es un dinero.
 */
final readonly class OrderLineInput
{
    public function __construct(
        public int $productId,
        /** La cantidad, como texto decimal. */
        public string $quantity,
        /** El PRECIO PEDIDO, como texto decimal. */
        public string $unitPrice,
        /** El descuento de la linea, como texto decimal. */
        public string $discount = '0.0000',
    ) {}
}
