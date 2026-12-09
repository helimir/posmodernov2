<?php

namespace App\Support\Format;

use InvalidArgumentException;

/**
 * El CODIGO DE BARRAS CODE 39: la tabla de la especificacion y el SVG que se
 * imprime en el papel.
 *
 * REGLA que fija esta clase: *el codigo de barras de la tarjeta de regalo es
 * CODE 39* (ANSI MH10.8M), y lo que se imprime se DECODIFICA: el dibujo
 * lleva el numero de la tarjeta, leido barra por barra.
 *
 * Y POR QUE CODE 39: es el simbolo del legacy, es lo que acepta el escaner de
 * mostrador (que va como teclado y escribe el numero), y su alfabeto
 * (MAYUSCULAS, DIGITOS, el guion y tres signos mas) admite sin problema el
 * numero de la tarjeta (`GC-` y diez caracteres).
 *
 * Y POR QUE SE IMPLEMENTA AQUI y no con una libreria: el generador del
 * legacy es una libreria de TERCEROS vendorizada cuya licencia no es
 * nuestra, y el papel es NUESTRO: el codigo va dentro de un SVG que se
 * imprime en un papel de 80 mm, con la zona quieta y la proporcion que pide
 * la especificacion. Una libreria de codigos de barras resuelve ademas
 * setenta simbolos que esta aplicacion no usa.
 *
 * Y LA ESTRUCTURA del simbolo, que es lo que la especificacion fija:
 *
 *  - cada CARACTER son NUEVE elementos (cinco barras y cuatro espacios, que
 *    alternan, empezando y terminando en barra), y TRES de ellos son anchos;
 *  - el numero va ENVUELTO en el caracter de inicio y fin (`*`);
 *  - entre un caracter y otro hay un ESPACIO ESTRECHO (el separador);
 *  - a cada lado hay una ZONA QUIETA de diez elementos estrechos, que es lo
 *    que necesita el escaner para encontrar el inicio.
 *
 * Y LOS ANCHOS: el estrecho y el ancho son DOS medidas, y el dibujo las
 * declara. El ancho es el DOBLE del estrecho (la proporcion que admiten los
 * escaneres va de 2:1 a 3:1).
 *
 * Y EL DIBUJO se mide en unidades propias y se escala al imprimir: el SVG
 * lleva su `viewBox` y el papel lo estira al ancho util. Asi el mismo codigo
 * sirve para el papel de 80 mm del mostrador y para la hoja A4 de la campana.
 */
final class Code39
{
    /**
     * La TABLA de la especificacion: caracter => los nueve anchos.
     *
     * Y POR QUE UNA TABLA Y NO UN CALCULO: los anchos de cada caracter son
     * un DATO de la especificacion (ANSI MH10.8M), no una formula: no hay
     * ningun patron que los calcule, y un dato del estandar se escribe como
     * lo que es.
     *
     * @var array<string, string>
     */
    private const PATTERNS = [
        '0' => 'nnnwwnwnn',
        '1' => 'wnnwnnnnw',
        '2' => 'nnwwnnnnw',
        '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw',
        '5' => 'wnnwwnnnn',
        '6' => 'nnwwwnnnn',
        '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn',
        '9' => 'nnwwnnwnn',
        'A' => 'wnnnnwnnw',
        'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn',
        'D' => 'nnnnwwnnw',
        'E' => 'wnnnwwnnn',
        'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw',
        'H' => 'wnnnnwwnn',
        'I' => 'nnwnnwwnn',
        'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww',
        'L' => 'nnwnnnnww',
        'M' => 'wnwnnnnwn',
        'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn',
        'P' => 'nnwnwnnwn',
        'Q' => 'nnnnnnwww',
        'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn',
        'T' => 'nnnnwnwwn',
        'U' => 'wwnnnnnnw',
        'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn',
        'X' => 'nwnnwnnnw',
        'Y' => 'wwnnwnnnn',
        'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw',
        '.' => 'wwnnnnwnn',
        ' ' => 'nwwnnnwnn',
        '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn',
        '+' => 'nwnnnwnwn',
        '%' => 'nnnwnwnwn',
        '*' => 'nwnnwnwnn',
    ];

    /**
     * El CARACTER de inicio y de fin: el que envuelve al numero.
     */
    private const START_STOP = '*';

    /**
     * El SEPARADOR entre caracteres: un espacio estrecho.
     */
    private const SEPARATOR = 'n';

    /**
     * El ANCHO del elemento ESTRECHO, en unidades del dibujo.
     */
    public const NARROW_WIDTH = 2;

    /**
     * El ANCHO del elemento ANCHO, en unidades del dibujo.
     *
     * Y POR QUE EL DOBLE: la proporcion que admiten los escaneres de code 39
     * va de 2:1 a 3:1, y con la misma unidad el elemento estrecho sale mas
     * fino (que es lo que hace legible el codigo en un papel de 80 mm).
     */
    public const WIDE_WIDTH = 4;

    /**
     * El ALTO del codigo, en unidades del dibujo.
     */
    public const HEIGHT = 40;

    /**
     * La ZONA QUIETA, en elementos estrechos: diez a cada lado, que es lo que
     * pide la especificacion para que el escaner encuentre el inicio.
     */
    public const QUIET_MODULES = 10;

    /**
     * ¿El VALOR cabe en un code 39?
     *
     * Y SOLO EL ALFABETO DE LA ESPECIFICACION: las minusculas son code 39
     * EXTENDIDO (otra cosa, con otra tabla), y el numero de la tarjeta es
     * siempre en mayusculas.
     */
    public static function supports(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        foreach (str_split($value) as $caracter) {
            if (! isset(self::PATTERNS[$caracter])) {
                return false;
            }
        }

        return true;
    }

    /**
     * La SECUENCIA DE ANCHOS del codigo: un caracter por elemento, en orden.
     *
     * Y LA ALTERNANCIA la fija la especificacion: las barras y los espacios se
     * turnan, y el primero es siempre una barra. Por eso la secuencia no
     * dice que es cada elemento: lo dice su posicion.
     *
     * @throws InvalidArgumentException Cuando el valor no cabe en un code 39.
     */
    public static function pattern(string $value): string
    {
        if (! self::supports($value)) {
            throw new InvalidArgumentException('El valor no se puede codificar en code 39.');
        }

        $caracteres = str_split(self::START_STOP.$value.self::START_STOP);

        $elementos = [];

        foreach ($caracteres as $indice => $caracter) {
            if ($indice > 0) {
                // EL SEPARADOR: un espacio estrecho entre un caracter y otro.
                $elementos[] = self::SEPARATOR;
            }

            foreach (str_split(self::PATTERNS[$caracter]) as $ancho) {
                $elementos[] = $ancho;
            }
        }

        return implode('', $elementos);
    }

    /**
     * El SVG del codigo de barras: el dibujo que se imprime en el papel.
     *
     * Y EL DIBUJO ES EXPLICITO: un rectangulo por elemento, y su ANCHO dice
     * si es estrecho o ancho. Los espacios tambien se dibujan (en blanco): un
     * dibujo donde el blanco se deduce de la geometria obliga a quien lo lee
     * a hacer cuentas, y el escaner no hace cuentas.
     *
     * @throws InvalidArgumentException Cuando el valor no cabe en un code 39.
     */
    public static function svg(string $value): string
    {
        $elementos = str_split(self::pattern($value));

        $zona = self::QUIET_MODULES * self::NARROW_WIDTH;

        $x = $zona;

        $rectangulos = [];

        foreach ($elementos as $indice => $ancho) {
            $medida = $ancho === 'w' ? self::WIDE_WIDTH : self::NARROW_WIDTH;

            // Las barras y los espacios ALTERNAN: la barra es el elemento par.
            $color = $indice % 2 === 0 ? '#000000' : '#ffffff';

            $rectangulos[] = sprintf(
                '<rect x="%d" y="0" width="%d" height="%d" fill="%s"/>',
                $x,
                $medida,
                self::HEIGHT,
                $color
            );

            $x += $medida;
        }

        $ancho = $x + $zona;

        $etiqueta = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" class="barcode" data-barcode="'.$etiqueta.'"'
            .' viewBox="0 0 '.$ancho.' '.self::HEIGHT.'" width="'.$ancho.'" height="'.self::HEIGHT.'"'
            .' role="img" aria-label="'.$etiqueta.'">'
            .'<rect class="barcode__quiet" x="0" y="0" width="'.$zona.'" height="'.self::HEIGHT.'" fill="#ffffff"/>'
            .'<g class="barcode__body">'.implode('', $rectangulos).'</g>'
            .'<rect class="barcode__quiet" x="'.($ancho - $zona).'" y="0" width="'.$zona.'" height="'.self::HEIGHT.'" fill="#ffffff"/>'
            .'</svg>';
    }
}
