<?php

namespace App\Domain\Inventory;

/**
 * EL STOCK EN CAMINO: lo que esta de camino y lo que vale.
 *
 * REGLA que fija esta clase: *un traslado EN TRANSITO es un stock que no esta
 * en ningun sitio*. Ni en el almacen origen (ya salio) ni en el almacen
 * destino (todavia no llego): esta en el camino. Y mientras dura el camino, su
 * VALOR falta del inventario valorado (que se deriva de los lotes), porque no
 * esta en ninguna capa.
 *
 * Y POR QUE ESTO ES DATO DEL DOMINIO Y NO DE LA PANTALLA: el valor del stock
 * en camino es una verdad de las EXISTENCIAS (el coste de las existencias que
 * van de camino), y la verdad de las existencias la tienen los lotes. La
 * pantalla no lo deduce: lo lee.
 *
 * Y CUANDO NO HAY NADA EN CAMINO, el valor es CERO: no hay stock en el camino
 * si el traslado no ha salido, si ya llego o si se anulo antes de salir.
 *
 * Y LA MISMA CLASE SIRVE PARA UN TRASLADO Y PARA UN AMBITO: un informe no
 * puede decir una cifra y la ficha otra, asi que los dos leen ESTO
 * (`TransferService::transit()` y `TransferService::transitOf()`).
 *
 * El importe viaja como TEXTO decimal (`'120.0000'`), nunca como float.
 */
final readonly class TransferTransit
{
    /**
     * @param  bool  $inTransit  Si el stock esta ahora mismo en el camino.
     * @param  string  $value  El valor de la mercaderia en camino (texto decimal).
     */
    public function __construct(
        public bool $inTransit,
        public string $value,
    ) {}
}
