<?php

namespace App\Domain\Accounting;

/**
 * El RESULTADO de aplicar los saldos certificados de una tienda.
 *
 * Es un DTO, no un calculo: el comando lo imprime y el test lo comprueba. Y
 * sus tres listas son las tres COSAS que pasan en la aplicacion:
 *
 *  - `aplicados`: los saldos que esta corrida ha llevado al estado
 *    operativo (el lote de apertura, el movimiento del mini-libro del
 *    cliente, el movimiento del libro del proveedor, el asiento de la cuenta
 *    de efectivo);
 *  - `yaAplicados`: los que ya estaban (la aplicacion es IDEMPOTENTE, y el
 *    dia del corte se puede correr dos veces);
 *  - `sinCertificar`: los saldos que existen pero sin firma: la firma es de
 *    una persona, y un saldo sin firmar no se aplica.
 *
 * Y `asientos` lleva el estado de cada asiento de apertura: `escrito` (lo
 * acaba de escribir la corrida), `ya_escrito` (ya estaba, y los asientos de la
 * familia suman su linea neta) o `desfasado` (ya estaban, pero su suma YA NO
 * es la linea neta: el estado operativo tiene la cifra nueva y el libro
 * contable la anterior).
 *
 * Y `amount` es el TOTAL DE LA FAMILIA en el libro (la suma de su asiento de
 * apertura y de SUS correcciones) y `neto` es la linea neta que la familia
 * tiene AHORA: las dos cifras son las que se comparan, y por eso el desfase
 * se puede ver.
 *
 * Y `estado` es el ESTADO OPERATIVO de las certificaciones: que certificacion
 * tiene su hecho (el lote, el movimiento) y cual no. El desfase del ESTADO
 * OPERATIVO y el del LIBRO son DOS desplazamientos distintos, y el comando los
 * dice por separado: uno se mira en los lotes y los mini-libros, y el otro en
 * los asientos.
 *
 * Y NO HAY SALDOS "SIN CAMINO": las cuatro familias de saldos certificados
 * tienen camino al estado operativo, y el que no lo tendria se veria en el
 * hueco de la familia, no en una lista aparte.
 */
final readonly class OpeningBalanceApplication
{
    /**
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $aplicados
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $yaAplicados
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $sinCertificar
     * @param  list<array{familia: string, entry_id: int|null, amount: string, neto: string, estado: string}>  $asientos
     */
    public function __construct(
        public array $aplicados,
        public array $yaAplicados,
        public array $sinCertificar,
        public array $asientos,
        public OpeningBalanceState $estado,
    ) {}
}
