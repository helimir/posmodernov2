<?php

namespace App\Support\Format;

use DateTimeInterface;

/**
 * LOS FORMATOS de la fecha y de la hora de un PAPEL: el DATO, no la
 * constante.
 *
 * REGLA que fija esta clase: *el formato que el papel imprime es el que
 * DECLARA la fila* (`number_formats`), y la fila se busca por el PAIS de la
 * TIENDA (`stores.country_id` -> `number_formats.country_id`).
 *
 * EL PROBLEMA que esta clase cierra: el renderer escribia `d/m/Y` y `h.i.s`
 * a pelo, en cinco ficheros y en dos mas. Cambiar el formato de un pais era
 * editar el codigo, y el codigo no es donde se cambian las reglas: es donde
 * se ejecutan. El formato es DATO (P6), como el correlativo y la tasa.
 *
 * Y EL VALOR DE LA FILA es el FORMATO QUE EL CODIGO APLICA: un formato de
 * `date()` (`d/m/Y`), no un patron de presentacion (`DD/MM/YYYY`). Un patron
 * de presentacion hay que interpretarlo, y quien lo interpretara seria el
 * codigo: dosCampos que signifique lo mismo, dos verdades.
 *
 * Y EL RESPALDO ESTA ESCRITO, NO ESCONDIDO: si la fila no declara formato,
 * el papel imprime `d/m/Y` y `h.i.s` con su marcador a.m/p.m, que es lo que
 * imprimia antes. El respaldo es el COMPORTAMIENTO ACTUAL, y esta en el
 * codigo, a proposito, en estas constantes.
 *
 * Y EL `am_pm` DECIDE SI EL MARCADOR SE IMPRIME: `null` significa "no
 * declarado", y el respaldo es el comportamiento actual (se imprime). Una
 * cadena VACIA significa "declarado, y sin marcador".
 */
final readonly class NumberFormats
{
    /**
     * El formato de RESPALDO de la FECHA: el comportamiento actual.
     */
    public const FALLBACK_DATE = 'd/m/Y';

    /**
     * El formato de RESPALDO de la HORA: el comportamiento actual, con el
     * reloj de 12 HORAS.
     */
    public const FALLBACK_TIME = 'h.i.s';

    /**
     * @param  string  $dateFormat  El formato de `date()` de la fecha.
     * @param  string  $timeFormat  El formato de `date()` de la hora.
     * @param  bool  $meridiem  Si el reloj lleva el marcador a.m/p.m.
     */
    public function __construct(
        public string $dateFormat,
        public string $timeFormat,
        public bool $meridiem,
    ) {}

    /**
     * El RESPALDO: el comportamiento actual, escrito.
     *
     * REGLA que fija este metodo: *el respaldo es el COMPORTAMIENTO ACTUAL*.
     * `d/m/Y` y `h.i.s` con su marcador a.m/p.m: lo que el papel imprimia
     * antes de que el formato fuera un dato.
     */
    public static function fallback(): self
    {
        return new self(self::FALLBACK_DATE, self::FALLBACK_TIME, true);
    }

    /**
     * Los formatos que DECLARA una fila de `number_formats`.
     *
     * REGLA que fija este metodo: *lo que la fila no declara, el respaldo lo
     * pone*. Una fila a medias (la fecha si y la hora no) no es una fila sin
     * formato: es una fila con el formato declarado y el respaldo en lo que
     * no declara.
     *
     * @param  string|null  $dateFormat  El `date_format` de la fila.
     * @param  string|null  $timeFormat  El `time_format` de la fila.
     * @param  string|null  $amPm  El `am_pm` de la fila: `null` es "no
     *                             declarado" (y el respaldo lo
     *                             imprime), y la cadena vacia es
     *                             "declarado, y sin marcador".
     */
    public static function fromRow(?string $dateFormat, ?string $timeFormat, ?string $amPm): self
    {
        return new self(
            dateFormat: self::oElRespaldo($dateFormat, self::FALLBACK_DATE),
            timeFormat: self::oElRespaldo($timeFormat, self::FALLBACK_TIME),
            // El marcador: `null` significa "NO DECLARADO", y el respaldo es
            // el comportamiento actual (que lo imprime). Una cadena VACIA
            // significa "declarado, y sin marcador".
            meridiem: $amPm !== '',
        );
    }

    /**
     * La FECHA con el formato de la fila.
     */
    public function date(DateTimeInterface $instant): string
    {
        return $instant->format($this->dateFormat);
    }

    /**
     * La HORA con el formato de la fila, y con su marcador a.m/p.m cuando la
     * fila lo declara (o cuando no declara nada: el respaldo lo imprime).
     */
    public function clock(DateTimeInterface $instant): string
    {
        $hora = $instant->format($this->timeFormat);

        if (! $this->meridiem) {
            return $hora;
        }

        return $hora.' '.((int) $instant->format('G') < 12 ? 'a.m' : 'p.m');
    }

    /**
     * Un valor declarado, o el respaldo.
     */
    private static function oElRespaldo(?string $declarado, string $respaldo): string
    {
        if ($declarado === null) {
            return $respaldo;
        }

        $valor = trim($declarado);

        return $valor === '' ? $respaldo : $valor;
    }
}
