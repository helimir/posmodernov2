<?php

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * El DECODIFICADOR de CODE 39: el ORACULO de la prueba.
 *
 * REGLA que fija esta clase: *la prueba DECODIFICA lo que se imprime*. Un
 * codigo de barras que se parece a uno pero que no se decodifica es un
 * dibujo, y el cajero escanea un dibujo: la unica prueba que vale es la que
 * lee el DIBUJO (los anchos de las barras y de los espacios) y devuelve el
 * numero.
 *
 * Y POR QUE LA TABLA ESTA AQUI Y NO EN LA CLASE: para que el oraculo sea
 * INDEPENDIENTE. La clase (`App\Support\Format\Code39`) tiene su propia tabla
 * (la que usa para codificar); esta es la que se lee para DESCODIFICAR. Son
 * dos copias a proposito: una copia que se compara consigo misma no prueba
 * nada, y las dos son la misma tabla de la especificacion (ANSI MH10.8M).
 *
 * Y NO USA EL ATRIBUTO `data-barcode`: el decodificador no lee lo que el
 * dibujo dice de si mismo, lee el dibujo.
 */
final class Code39Decoder
{
    /**
     * La TABLA de la especificacion del CODE 39 (ANSI MH10.8M): cada caracter
     * son NUEVE elementos (cinco barras y cuatro espacios, que alternan) y
     * TRES de ellos son anchos.
     *
     * @return array<string, string>
     */
    public static function specification(): array
    {
        return [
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
    }

    /**
     * DECODIFICA el SVG: lee los rectangulos, mide lo que miden y devuelve el
     * TEXTO que codifican.
     *
     * @throws RuntimeException Cuando el dibujo no es un codigo de barras
     *                          legible.
     */
    public static function decode(string $svg): string
    {
        $dom = new DOMDocument;

        if (! $dom->loadXML($svg)) {
            throw new RuntimeException('El SVG del codigo de barras no es XML valido.');
        }

        $xpath = new DOMXPath($dom);

        // El SVG vive en su espacio de nombres, y el XPath lo tiene que
        // conocer: sin esto, la consulta no encuentra nada y el decodificador
        // no lee nada.
        $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');

        $rectangulos = $xpath->query('//svg:g[@class="barcode__body"]/svg:rect');

        if ($rectangulos === false || $rectangulos->length === 0) {
            throw new RuntimeException('El codigo de barras no tiene barras que leer.');
        }

        // 1. LOS ELEMENTOS: cada rectangulo es un elemento del codigo, y su
        //    ANCHO dice si es estrecho o ancho. El estrecho es el MAS
        //    estrecho: la medida sale de ahi, y no de una constante escrita
        //    aqui.
        $anchos = [];
        $barras = [];

        foreach ($rectangulos as $rectangulo) {
            /** @var DOMElement $rectangulo */
            $anchos[] = (float) $rectangulo->getAttribute('width');
            $barras[] = $rectangulo->getAttribute('fill') === '#000000';
        }

        $estrecho = min($anchos);

        $elementos = [];

        foreach ($anchos as $indice => $ancho) {
            $elementos[] = [
                'ancho' => $ancho > $estrecho * 1.5 ? 'w' : 'n',
                'barra' => $barras[$indice],
            ];
        }

        // 2. LA ALTERNANCIA: las barras y los espacios se turnan, y el
        //    codigo empieza con una barra.
        foreach ($elementos as $indice => $elemento) {
            if ($elemento['barra'] !== ($indice % 2 === 0)) {
                throw new RuntimeException('Las barras y los espacios del codigo no alternan.');
            }
        }

        // 3. LOS CARACTERES: cada uno son nueve elementos, y entre uno y otro
        //    hay un espacio estrecho (el separador de la especificacion).
        $caracteres = [];
        $indice = 0;
        $total = count($elementos);

        while ($indice < $total) {
            $grupo = array_slice($elementos, $indice, 9);

            if (count($grupo) !== 9) {
                throw new RuntimeException('Un caracter del codigo de barras no tiene nueve elementos.');
            }

            $patron = '';

            foreach ($grupo as $elemento) {
                $patron .= $elemento['ancho'];
            }

            $caracteres[] = $patron;

            $indice += 9;

            if ($indice < $total) {
                if ($elementos[$indice]['barra'] || $elementos[$indice]['ancho'] !== 'n') {
                    throw new RuntimeException('El separador entre caracteres no es un espacio estrecho.');
                }

                $indice++;
            }
        }

        // 4. LA TABLA: el patron se busca con la tabla de la ESPECIFICACION
        //    (la de esta clase), no con la de la que dibuja.
        $tabla = array_flip(self::specification());

        $texto = '';

        foreach ($caracteres as $patron) {
            if (! array_key_exists($patron, $tabla)) {
                throw new RuntimeException('Un patron del codigo de barras no es de la especificacion.');
            }

            $texto .= (string) $tabla[$patron];
        }

        // 5. Y EL CODIGO EMPIEZA Y TERMINA CON EL CARACTER DE INICIO Y FIN.
        if (strlen($texto) < 2 || $texto[0] !== '*' || $texto[strlen($texto) - 1] !== '*') {
            throw new RuntimeException('El codigo de barras no empieza y termina con el caracter de inicio.');
        }

        return substr($texto, 1, -1);
    }
}
