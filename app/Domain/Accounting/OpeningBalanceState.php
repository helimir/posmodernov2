<?php

namespace App\Domain\Accounting;

/**
 * EL ESTADO OPERATIVO de las certificaciones de una tienda: el HECHO de cada
 * una.
 *
 * Es un DTO, no un calculo: el comando lo imprime y el test lo comprueba.
 *
 * Y SUS TRES ESTADOS son tres hechos distintos:
 *
 *  - `aplicado`: la certificacion tiene su hecho, y el hecho dice lo mismo
 *    que la certificacion;
 *  - `sin_aplicar`: la certificacion NO tiene hecho: esa es la que se aplica,
 *    y su valor es el DESFASE DEL ESTADO OPERATIVO;
 *  - `desfasado`: la certificacion tiene hecho, pero el hecho dice otra cosa:
 *    las cifras de una certificacion YA APLICADA cambiaron. Eso NO es una
 *    certificacion nueva (una certificacion no se re-certifica, y la carga no
 *    sobrescribe una cifra ya cargada), asi que el codigo no lo aplica en
 *    silencio: LO DICE.
 *
 * Y `desplazadas` son las certificaciones SIN hecho de las familias YA
 * APLICADAS: las que el estado operativo deberia tener y no tiene. Antes de
 * la primera aplicacion, una certificacion sin hecho no es un desplazamiento,
 * es PENDIENTE (y el aplicador la lleva).
 */
final readonly class OpeningBalanceState
{
    /**
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string, estado: string, hecho_id: int|null, hecho_cantidad: string|null, hecho_valor: string|null}>  $certificaciones
     * @param  list<array{id: int, kind: string, entity_id: int, entity_name: string, quantity: string|null, amount: string, as_of: string}>  $desplazadas
     * @param  string  $desfase  Lo que valen las certificaciones desplazadas.
     */
    public function __construct(
        public array $certificaciones,
        public array $desplazadas,
        public string $desfase,
    ) {}

    /**
     * LAS CERTIFICACIONES SIN HECHO de las familias ya aplicadas: las que hay
     * que corregir en el estado operativo.
     *
     * @return list<array<string, mixed>>
     */
    public function sinHecho(): array
    {
        return $this->desplazadas;
    }

    /**
     * LAS CERTIFICACIONES DESFASADAS: las que tienen hecho, pero el hecho no
     * dice lo mismo que ellas.
     *
     * @return list<array<string, mixed>>
     */
    public function desfasadas(): array
    {
        return array_values(array_filter(
            $this->certificaciones,
            static fn (array $certificacion): bool => $certificacion['estado'] === 'desfasado',
        ));
    }

    /**
     * HAY ALGO QUE CORREGIR: o falta un hecho, o hay una certificacion
     * desfasada.
     */
    public function hayDesfase(): bool
    {
        return $this->sinHecho() !== [] || $this->desfasadas() !== [];
    }
}
