<?php

namespace App\Support\Format;

use Illuminate\Database\Connection;

/**
 * El LECTOR de los FORMATOS de una TIENDA.
 *
 * REGLA que fija esta clase: *el formato de un papel sale del PAIS de la
 * tienda* (`stores.country_id` -> `number_formats.country_id`).
 *
 * Y LA CADENA es corta y es la unica: la tienda declara su pais, el pais
 * declara su formato, y el papel imprime el formato. Un literal en el
 * renderer cortaba esa cadena y hacia del formato una regla del codigo.
 *
 * Y SI LA CADENA NO ESTA: una tienda sin pais, o un pais sin fila de
 * formatos, no es un error. El papel imprime el RESPALDO, que es el
 * comportamiento actual (`d/m/Y` y `h.i.s` con su marcador a.m/p.m). Un
 * papel sin formato no sale mudo: sale como salia antes.
 */
final class StoreNumberFormats
{
    public function __construct(private readonly Connection $connection) {}

    /**
     * Los formatos de la TIENDA.
     */
    public function forStore(int $storeId): NumberFormats
    {
        $countryId = $this->connection->table('stores')
            ->where('id', $storeId)
            ->value('country_id');

        if ($countryId === null) {
            return NumberFormats::fallback();
        }

        $fila = $this->connection->table('number_formats')
            ->where('country_id', (int) $countryId)
            ->first();

        if ($fila === null) {
            return NumberFormats::fallback();
        }

        return NumberFormats::fromRow(
            $fila->date_format === null ? null : (string) $fila->date_format,
            $fila->time_format === null ? null : (string) $fila->time_format,
            $fila->am_pm === null ? null : (string) $fila->am_pm,
        );
    }
}
