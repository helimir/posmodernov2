<?php

namespace App\Support\Pos;

use App\Domain\Checkout\CheckoutLineInput;

/**
 * Las LINEAS de un DOCUMENTO COMERCIAL, tal como las cobra el dominio.
 *
 * REGLA que fija esta clase: *el precio de la linea de un documento comercial
 * es el PRECIO COMPROMETIDO*. La linea sale de la cotizacion con su precio
 * congelado, o del pedido con su precio pedido, y aqui se convierte en la
 * linea de cobro que el motor de impuestos entiende: el mismo objeto que el
 * cobro construye cuando el precio viene del navegador.
 *
 * Y POR QUE ES UNA CLASE Y NO UN METODO EN UN CONTROLADOR: la conversion de
 * un documento comercial (la caja) y la lectura de su total (la pantalla)
 * necesitan las MISMAS lineas, y una linea de cobro que se construye en dos
 * sitios es una linea que un dia se construira de una manera y otro dia de
 * otra.
 */
final class PosDocumentLines
{
    /**
     * Las lineas de un documento comercial como lineas de COBRO.
     *
     * @param  list<array{product_id: int, quantity: string, unit_price: string, discount: string}>  $lineas
     * @return list<CheckoutLineInput>
     */
    public static function deCobro(array $lineas): array
    {
        $cobro = [];

        foreach ($lineas as $linea) {
            $cobro[] = new CheckoutLineInput(
                productId: (int) $linea['product_id'],
                quantity: (string) $linea['quantity'],
                // El PRECIO COMPROMETIDO: el cotizado o el pedido, no el de
                // catalogo.
                unitPrice: (string) $linea['unit_price'],
                discount: (string) $linea['discount'],
            );
        }

        return $cobro;
    }
}
