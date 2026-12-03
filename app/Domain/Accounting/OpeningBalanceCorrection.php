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
     * @param  list<string>  $familiasSinAplicar  Las familias sin asiento de
     *                                            apertura.
     */
    public function __construct(
        public array $correcciones,
        public string $motivo,
        public array $hechos = [],
        public array $familiasSinAplicar = [],
    ) {}
}
