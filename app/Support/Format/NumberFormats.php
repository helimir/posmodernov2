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
 * codigo: dos campos que signifique lo mismo, dos verdades.
 *
 * Y EL RESPALDO ESTA ESCRITO, NO ESCONDIDO: si la fila no declara formato,
 * el papel imprime `d/m/Y` y `h.i.s` con su marcador a.m/p.m, que es lo que
 * imprimia antes. El respaldo es el COMPORTAMIENTO ACTUAL, y esta en el
 * codigo, a proposito, en estas constantes.
 *
 * Y EL MARCADOR SIGUE AL FORMATO: un reloj de 12 HORAS (un formato con `h`
 * o con `g`) lleva su marcador a.m/p.m, y un reloj de 24 HORAS (un formato
 * con `H` o con `G`) NO. Asi la palanca es UN cambio y no dos: cambiar el
 * `time_format` a `H:i:s` quita el marcador, y el estado intermedio
 * (`H:i:s` con la fila sin declarar el marcador) deja de imprimir
 * `15:30:45 a.m`.
 *
 * Y EL `am_pm` DECLARA EL ESTILO del marcador (`a.m` -> `a.m`/`p.m`,
 * `AM/PM` -> `AM`/`PM`; sin declarar, el estilo por defecto), NO si se
 * imprime: eso lo decide el formato.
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
     * El ESTILO POR DEFECTO del marcador: el comportamiento actual.
     */
    public const ESTILO_POR_DEFECTO = 'a.m';

    /**
     * Los ESTILOS que la fila puede declarar: el estilo, y los dos
     * marcadores que produce (el de la manana y el de la tarde).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const ESTILOS = [
        'a.m' => ['a.m', 'p.m'],
        'AM/PM' => ['AM', 'PM'],
    ];

    /**
     * @param  string  $dateFormat  El formato de `date()` de la fecha.
     * @param  string  $timeFormat  El formato de `date()` de la hora.
     * @param  string|null  $meridiem  El ESTILO del marcador que declara
     *                                 la fila. `null` es "no declarado", y
     *                                 el estilo por defecto es el de
     *                                 siempre.
     */
    public function __construct(
        public string $dateFormat,
        public string $timeFormat,
        public ?string $meridiem = null,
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
        return new self(self::FALLBACK_DATE, self::FALLBACK_TIME, null);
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
     * @param  string|null  $amPm  El `am_pm` de la fila: el ESTILO del
     *                             marcador. `null` (o vacio) es "no
     *                             declarado", y el estilo por defecto
     *                             es el de siempre.
     */
    public static function fromRow(?string $dateFormat, ?string $timeFormat, ?string $amPm): self
    {
        return new self(
            dateFormat: self::oElRespaldo($dateFormat, self::FALLBACK_DATE),
            timeFormat: self::oElRespaldo($timeFormat, self::FALLBACK_TIME),
            meridiem: self::oElEstiloPorDefecto($amPm),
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
     * La HORA con el formato de la fila, y con su marcador a.m/p.m cuando el
     * RELOJ es de 12 horas.
     */
    public function clock(DateTimeInterface $instant): string
    {
        $hora = $instant->format($this->timeFormat);

        if (! $this->llevaMarcador()) {
            return $hora;
        }

        return $hora.' '.$this->marcador($instant);
    }

    /**
     * ¿El reloj lleva marcador?
     *
     * REGLA que fija este metodo: *el marcador sigue al FORMATO*. Un formato
     * de 12 horas (`h`, `g`) lleva marcador; uno de 24 horas (`H`, `G`) no.
     */
    public function llevaMarcador(): bool
    {
        return self::esRelojDeDoceHoras($this->timeFormat);
    }

    /**
     * El MARCADOR de este instante, con el ESTILO que declara la fila.
     */
    public function marcador(DateTimeInterface $instant): string
    {
        $estilo = self::ESTILOS[$this->meridiem ?? self::ESTILO_POR_DEFECTO]
            ?? self::ESTILOS[self::ESTILO_POR_DEFECTO];

        return (int) $instant->format('G') < 12 ? $estilo[0] : $estilo[1];
    }

    /**
     * ¿El formato declara un reloj de DOCE horas?
     *
     * `h` y `g` son de 12 horas; `H` y `G` son de 24. Un formato con los dos
     * es de 24 (el reloj de 24 horas gana): un papel con las dos horas
     * writing dos veces es un papel que no dice la hora.
     */
    private static function esRelojDeDoceHoras(string $formato): bool
    {
        if (str_contains($formato, 'H') || str_contains($formato, 'G')) {
            return false;
        }

        return str_contains($formato, 'h') || str_contains($formato, 'g');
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

    /**
     * El ESTILO declarado, o el por defecto.
     */
    private static function oElEstiloPorDefecto(?string $declarado): ?string
    {
        if ($declarado === null) {
            return null;
        }

        $valor = trim($declarado);

        return $valor === '' ? null : $valor;
    }
}
