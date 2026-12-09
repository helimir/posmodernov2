<?php

namespace App\Domain\Accounting;

/**
 * El RESULTADO de corregir el desfase de los asientos de apertura.
 *
 * Es un DTO, no un calculo: el comando lo imprime y el test lo comprueba.
 *
 * Y `correcciones` son las correcciones ESCRITAS: cada una dice la familia
 * que corrige, el asiento de apertura al que corrige, el total que la familia
 * tenia en el libro, la linea neta de ahora, el DELTA que se ha escrito y el
 * id del asiento de correccion.
 *
 * Y UNA CORRECCION SIN DELTA NO EXISTE: si los asientos de la familia ya
 * cuadran con la linea neta, no hay nada que corregir, y la lista esta vacia.
 *
 * Y `hechos` son los HECHOS DEL ESTADO OPERATIVO que la correccion ha
 * escrito: el lote de apertura o el movimiento de mini-libro de las
 * certificaciones que aun no lo tenian. Van en la MISMA transaccion que los
 * asientos, porque un estado operativo corregido con un libro sin corregir es
 * LA MITAD DE LA VERDAD.
 *
 * Y `ajustes` son los AJUSTES del estado operativo: los HECHOS NUEVOS (el
 * delta, con su signo) que dejan al mini-libro diciendo lo que dice el acta,
 * cuando la carga se corrigio y el estado operativo se quedaba con la cifra
 * vieja. Van en la MISMA transaccion que los asientos, por la misma razon.
 *
 * Y `desfasadas` son las certificaciones cuyo hecho NO dice lo que dice el
 * acta: la carga se corrigio y el estado operativo se quedo con la cifra
 * vieja. Las que tienen ajuste quedan corregidas con el hecho nuevo; las que
 * no (el stock, que es un LOTE y no un LIBRO) siguen desfasadas, y eso se
 * DICE.
 *
 * Y `familiasSinAplicar` son las familias que tienen saldos certificados pero
 * NO tienen asiento de apertura: la tienda no esta aplicada para ellas, y eso
 * lo hace el aplicador (que escribe el hecho y el asiento en su propia
 * transaccion).
 */
final readonly class OpeningBalanceCorrection
{
    /**
     * @param  list<array{familia: string, entry_id: int, total: string, neto: string, delta: string, correction_id: int|null}>  $correcciones
     * @param  string  $motivo  Por que se corrige: una correccion sin motivo
     *                          es un cambio de hecho sin explicacion.
     * @param  list<array<string, mixed>>  $hechos  Los hechos del estado
     *                                              operativo escritos.
     * @param  list<array<string, mixed>>  $ajustes  Los ajustes del estado
     *                                               operativo escritos.
     * @param  list<array<string, mixed>>  $desfasadas  Las certificaciones
     *                                                  que siguen desfasadas.
     * @param  list<string>  $familiasSinAplicar  Las familias sin asiento de
     *                                            apertura.
     */
    public function __construct(
        public array $correcciones,
        public string $motivo,
        public array $hechos = [],
        public array $ajustes = [],
        public array $desfasadas = [],
        public array $familiasSinAplicar = [],
    ) {}
}
