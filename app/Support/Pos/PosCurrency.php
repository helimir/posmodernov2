<?php

namespace App\Support\Pos;

use Illuminate\Database\Connection;
use RuntimeException;

/**
 * La MONEDA de una serie (y del documento que sale de ella).
 *
 * REGLA que fija esta clase: *la moneda de un documento es la del PERFIL
 * FISCAL de su serie*, no la de la tienda activa. Una serie pertenece a un
 * perfil, y el perfil declara su moneda: asi el papel de una cotizacion de
 * otra tienda sale con la moneda de ESA cotizacion, y no con la de la tienda
 * donde esta abierta la pantalla.
 *
 * Y LA MONEDA ES UNA FILA ENTERA: el codigo solo no basta para enseñar un
 * importe. El simbolo, donde va el simbolo, los decimales y los dos
 * separadores son de la FILA, y un literal en la pantalla es un fork por pais.
 *
 * @return array{code: string, symbol: string|null, symbol_position: string|null, decimals: int, thousand_separator: string|null, decimal_separator: string|null}
 */
final readonly class PosCurrency
{
    public function __construct(private Connection $connection) {}

    /**
     * La MONEDA de la serie de un documento.
     *
     * @throws RuntimeException Cuando la serie no tiene perfil, o el perfil no
     *                          declara moneda: sin moneda no hay importe que
     *                          enseñar.
     */
    public function forSeries(int $seriesId): array
    {
        $currencyId = $this->connection->table('fiscal_series')
            ->join('fiscal_profiles', 'fiscal_profiles.id', '=', 'fiscal_series.fiscal_profile_id')
            ->where('fiscal_series.id', $seriesId)
            ->value('fiscal_profiles.default_currency_id');

        if ($currencyId === null) {
            throw new RuntimeException(
                "La serie {$seriesId} no declara perfil fiscal con moneda: no hay importe que enseñar."
            );
        }

        $row = $this->connection->table('currencies')->where('id', (int) $currencyId)->first();

        if ($row === null) {
            throw new RuntimeException("La moneda {$currencyId} de la serie {$seriesId} no existe.");
        }

        return [
            'code' => (string) $row->code,
            'symbol' => $row->symbol === null ? null : (string) $row->symbol,
            'symbol_position' => $row->symbol_position === null ? null : (string) $row->symbol_position,
            'decimals' => (int) $row->decimals,
            'thousand_separator' => $row->thousand_separator === null ? null : (string) $row->thousand_separator,
            'decimal_separator' => $row->decimal_separator === null ? null : (string) $row->decimal_separator,
        ];
    }
}
