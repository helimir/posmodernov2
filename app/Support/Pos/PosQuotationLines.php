<?php

namespace App\Support\Pos;

use App\Domain\Checkout\CheckoutLineInput;

/**
 * Las LINEAS de una cotizacion, tal como las cobra el dominio.
 *
 * REGLA que fija esta clase: *el precio de la linea de una cotizacion es el
 * PRECIO COTIZADO*. La linea sale de la cotizacion con su precio congelado, y
 * aqui se convierte en la linea de cobro que el motor de impuestos entiende:
 * el mismo objeto que el cobro construye cuando el precio viene del
 * navegador.
 *
 * Y POR QUE ES UNA CLASE Y NO UN METODO EN UN CONTROLADOR: la conversion de
 * una cotizacion (la caja) y la lectura de su total (la pantalla) necesitan
 * las MISMAS lineas, y una linea de cobro que se construye en dos sitios es
 * una linea que un dia se construira de una manera y otro dia de otra.
 */
final class PosQuotationLines
{
    /**
     * Las lineas de una cotizacion como lineas de COBRO.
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
                // El PRECIO COTIZADO: el comprometido, no el de catalogo.
                unitPrice: (string) $linea['unit_price'],
                discount: (string) $linea['discount'],
            );
        }

        return $cobro;
    }
}
