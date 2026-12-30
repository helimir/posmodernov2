<?php

namespace App\Domain\Credit;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * La ARITMETICA del credito: el total con interes simple y el reparto en
 * cuotas.
 *
 * REGLA que fija esta clase: *el interes es SIMPLE y se calcula en el
 * SERVIDOR*. La interfaz no decide cuanto paga el cliente: dice el principal y
 * el porcentaje, y el servidor responde con el total y con las cuotas.
 *
 * Y EL INTERES va sobre el PRINCIPAL: `total = principal + principal x
 * porcentaje / 100`. El total NO es una columna: se CALCULA, porque almacenar
 * un importe derivado es duplicar un dato que se desincroniza del que lo
 * produce (lo mismo que `loans.payable` en el legacy, que se guardaba y
 * luego ya no cuadraba con el interes que lo producia).
 *
 * Y EL REPARTO declara su REDONDEO: la cuota nominal es `total / numero de
 * cuotas` a escala 4 con `HALF_UP`, y la ULTIMA cuota ABSORBE la diferencia
 * de redondeo. Asi la suma de las cuotas reproduce el total EXACTAMENTE, y no
 * hay un centimo que aparece ni que desaparece.
 *
 * Y LA CLASE ES UNA, porque la REGLA es una: el plan de cuotas de una venta a
 * credito y el prestamo que concede la tienda reparten el MISMO dinero con el
 * MISMO redondeo. Dos copias de la misma formula son dos verdades, y las dos
 * se desincronizan.
 *
 * Y SUS PRECONDICIONES son las de quien la llama: el numero de cuotas tiene
 * que ser mayor que cero y los dos importes tienen que ser decimales. Esta
 * clase NO lanza: las validaciones son del dominio que la usa, porque cada
 * uno tiene su codigo y su mensaje (el plan dice `CREDITO_PLAN_SIN_CUOTAS` y
 * el prestamo el suyo).
 *
 * Los importes viajan como TEXTO decimal (`'1100.0000'`), nunca como float.
 */
final readonly class QuotaSchedule
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    /**
     * @param  list<string>  $quotas  El importe de cada cuota, en orden.
     */
    private function __construct(
        private string $principal,
        private string $interestPercentage,
        private int $count,
        private string $total,
        private string $interest,
        private array $quotas,
    ) {}

    /**
     * CALCULA el total y el reparto de un credito.
     *
     * @param  string  $principal  El principal, como texto decimal.
     * @param  string  $interestPercentage  El porcentaje de interes, como texto decimal.
     * @param  int  $count  El numero de cuotas. Tiene que ser mayor que cero.
     */
    public static function of(string $principal, string $interestPercentage, int $count): self
    {
        $p = BigDecimal::of($principal);
        $porcentaje = BigDecimal::of($interestPercentage);

        // El interes SIMPLE sobre el payable, redondeado a la escala de la
        // columna: el total a financiar es el principal MAS el interes.
        $interes = $p
            ->multipliedBy($porcentaje)
            ->dividedBy('100', self::SCALE, RoundingMode::HALF_UP);

        $total = $p->plus($interes)->toScale(self::SCALE, RoundingMode::HALF_UP);

        // La cuota NOMINAL: el total repartido en partes iguales, con el
        // redondeo DECLARADO.
        $nominal = $total->dividedBy((string) $count, self::SCALE, RoundingMode::HALF_UP);

        $quotas = [];

        for ($numero = 1; $numero <= $count; $numero++) {
            // La ultima cuota ABSORBE la diferencia de redondeo: la suma de
            // las cuotas es exactamente el total.
            $importe = $numero === $count
                ? $total->minus($nominal->multipliedBy($count - 1))->toScale(self::SCALE, RoundingMode::HALF_UP)
                : $nominal;

            $quotas[] = (string) $importe;
        }

        return new self(
            (string) $p->toScale(self::SCALE, RoundingMode::HALF_UP),
            (string) $porcentaje->toScale(self::SCALE, RoundingMode::HALF_UP),
            $count,
            (string) $total,
            (string) $interes->toScale(self::SCALE, RoundingMode::HALF_UP),
            $quotas,
        );
    }

    /** El PRINCIPAL del credito. */
    public function principal(): string
    {
        return $this->principal;
    }

    /** El PORCENTAJE de interes pactado. */
    public function interestPercentage(): string
    {
        return $this->interestPercentage;
    }

    /** El NUMERO de cuotas pactadas. */
    public function count(): int
    {
        return $this->count;
    }

    /** El TOTAL: lo que el cliente paga, principal e interes. */
    public function total(): string
    {
        return $this->total;
    }

    /** El INTERES: lo que el cliente paga de mas. */
    public function interest(): string
    {
        return $this->interest;
    }

    /**
     * La CUOTA NOMINAL: el total repartido en partes iguales.
     *
     * Y NO ES LA ULTIMA CUOTA: la ultima absorbe la diferencia de redondeo, y
     * esa diferencia es la que hace que la cuota nominal no siempre sea la
     * que se cobra. El REPARTO es el de `quotas()`.
     */
    public function quota(): string
    {
        return $this->quotas[0] ?? '0.0000';
    }

    /**
     * El REPARTO: el importe de cada cuota, en orden.
     *
     * @return list<string>
     */
    public function quotas(): array
    {
        return $this->quotas;
    }
}
