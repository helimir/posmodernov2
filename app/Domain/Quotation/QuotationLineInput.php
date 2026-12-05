<?php

namespace App\Domain\Quotation;

/**
 * Una linea de la cotizacion, tal como se le ofrece al cliente.
 *
 * `unitPrice` es el PRECIO COTIZADO, no el de catalogo: una cotizacion es un
 * COMPROMISO de precio, y ese precio se queda congelado en el momento de
 * cotizar. Si el precio de la tienda cambia despues, a la cotizacion se le
 * cobra lo cotizado.
 *
 * Los importes son TEXTO decimal: las columnas son `numeric(25,4)` y un
 * `float` no es un dinero.
 */
final readonly class QuotationLineInput
{
    public function __construct(
        public int $productId,
        /** La cantidad, como texto decimal. */
        public string $quantity,
        /** El PRECIO COTIZADO, como texto decimal. */
        public string $unitPrice,
        /** El descuento de la linea, como texto decimal. */
        public string $discount = '0.0000',
    ) {}
}
