<?php

namespace App\Domain\Pos;

/**
 * UNA LINEA del pedido en espera: el producto, la cantidad y el PRECIO
 * CONGELADO.
 *
 * REGLA que fija esta clase: *el precio unitario de una linea es el del
 * momento de apartar, y no vuelve a cambiar solo*.
 *
 * Y POR QUE ES DATO Y NO UN CALCULO: apartar un pedido en espera no calcula
 * ningun total. El total con impuesto lo calcula el motor en el cobro, y el
 * precio que se COBRA es el que el carrito traia, que es el que el cajero
 * vio. Congelar el precio aqui es lo que hace que "cobrar lo recuperado"
 * cobre lo que el cliente acepto, y no lo que el catalogo diga despues.
 */
final readonly class HoldingLineInput
{
    public function __construct(
        public int $productId,
        /** La cantidad, como texto decimal. */
        public string $quantity,
        /** El PRECIO UNITARIO CONGELADO, como texto decimal. */
        public string $unitPrice,
        /** El descuento de la linea, como texto decimal. */
        public string $discount,
    ) {}
}
