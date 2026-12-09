<?php

use App\Support\Format\Code39;

/**
 * El CODIGO DE BARRAS de la tarjeta de regalo: CODE 39, y lo que se imprime
 * se decodifica.
 *
 * REGLA que fija este test: *el codigo de barras que lleva el papel de la
 * tarjeta se DECODIFICA*: lo que sale del dibujo es el numero de la tarjeta,
 * leido barra por barra. Un codigo de barras que se parece a uno pero que no
 * se decodifica es un dibujo, y el cajero escanea un dibujo.
 *
 * Y POR QUE CODE 39: es el simbolo del legacy, es lo que acepta el escaner de
 * mostrador (que va como teclado), y su alfabeto (MAYUSCULAS, DIGITOS y el
 * guion) admite SIN PROBLEMA el numero de la tarjeta (`GC-` y diez letras o
 * digitos). Y POR QUE SE IMPLEMENTA AQUI y no con una libreria: el generador
 * del legacy es una libreria de TERCEROS vendorizada cuya licencia no es
 * nuestra, y el papel es NUESTRO: el codigo de barras va dentro de un SVG que
 * se imprime en un papel de 80 mm.
 *
 * Y EL TEST ES UN ORACULO, NO UN ESPEJO: la tabla de la especificacion
 * (ANSI MH10.8M) esta escrita aqui, aparte de la de la clase, y el test
 * DECODIFICA lo que la clase imprime con la tabla de aqui. Si las dos
 * tablas no coinciden, el test se cae: y si coincidieran por un error
 * comun, el dibujo se caeria en el escaner.
 *
 * Este test es de `tests/Unit`: la regla es pura, sin base de datos.
 */

/**
 * La TABLA de la especificacion del CODE 39 (ANSI MH10.8M): cada caracter
 * son NUEVE elementos (cinco barras y cuatro espacios, que alternan) y tres
 * de ellos son anchos.
 *
 * Y POR QUE ESTA AQUI Y NO EN LA CLASE: para que el test sea un ORACULO. La
 * clase tiene su propia tabla (la que usa para codificar); esta es la que se
 * lee para DESCODIFICAR. Son dos copias a proposito: una copia que se
 * compara consigo misma no prueba nada.
 *
 * @return array<string, string>
 */
function code39_tabla_de_la_especificacion(): array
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
 * DECODIFICA el SVG que imprime la clase: lee los rectangulos, mide lo que
 * miden y devuelve el TEXTO que codifican.
 *
 * Y ES UN DECODIFICADOR DE VERDAD, no una lectura del atributo
 * `data-barcode`: mira el DIBUJO (los anchos de las barras y de los
 * espacios), que es lo que mira el escaner. Si el dibujo no lleva el numero,
 * el numero no esta.
 *
 * @return string El numero decodificado.
 */
function code39_decodifica(string $svg): string
{
    $dom = new DOMDocument;

    expect($dom->loadXML($svg))->toBeTrue('El SVG del codigo de barras no es XML valido.');

    $xpath = new DOMXPath($dom);

    // EL SVG vive en su espacio de nombres, y el XPath lo tiene que conocer:
    // sin esto, la consulta no encuentra nada y el test pasa sin leer.
    $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');

    $rectangulos = $xpath->query('//svg:g[@class="barcode__body"]/svg:rect');

    expect($rectangulos)->not->toBeFalse();

    // 1. LOS ELEMENTOS: cada rectangulo es un elemento del codigo, y su
    //    ANCHO dice si es estrecho o ancho.
    $anchos = [];
    $barras = [];

    foreach ($rectangulos as $rectangulo) {
        /** @var DOMElement $rectangulo */
        $anchos[] = (float) $rectangulo->getAttribute('width');
        $barras[] = $rectangulo->getAttribute('fill') === '#000000';
    }

    expect($anchos)->not->toBeEmpty('El codigo de barras no tiene barras que leer.');

    // 2. EL ELEMENTO ESTRECHO es el mas estrecho: el ANCHO sale de ahi, y no
    //    de una constante escrita en el test.
    $estrecho = min($anchos);

    $elementos = [];

    foreach ($anchos as $indice => $ancho) {
        $elementos[] = [
            'ancho' => $ancho > $estrecho * 1.5 ? 'w' : 'n',
            'barra' => $barras[$indice],
        ];
    }

    // 3. LA ALTERNANCIA: las barras y los espacios se turnan, y el codigo
    //    empieza y termina con una barra.
    foreach ($elementos as $indice => $elemento) {
        expect($elemento['barra'])->toBe($indice % 2 === 0, 'Las barras y los espacios no alternan.');
    }

    // 4. LOS CARACTERES: cada uno son nueve elementos, y entre uno y otro hay
    //    un espacio estrecho (el separador de la especificacion).
    $caracteres = [];
    $indice = 0;
    $total = count($elementos);

    while ($indice < $total) {
        $grupo = array_slice($elementos, $indice, 9);

        expect($grupo)->toHaveCount(9, 'Un caracter del codigo de barras no tiene nueve elementos.');

        $patron = '';

        foreach ($grupo as $elemento) {
            $patron .= $elemento['ancho'];
        }

        $caracteres[] = $patron;

        $indice += 9;

        if ($indice < $total) {
            // EL SEPARADOR: un espacio estrecho, y nada mas.
            expect($elementos[$indice]['barra'])->toBeFalse('El separador entre caracteres no es un espacio.')
                ->and($elementos[$indice]['ancho'])->toBe('n', 'El separador entre caracteres no es estrecho.');

            $indice++;
        }
    }

    // 5. LA TABLA: el patron se busca con la tabla de la ESPECIFICACION (la
    //    de este test), no con la de la clase.
    $tabla = array_flip(code39_tabla_de_la_especificacion());

    $texto = '';

    foreach ($caracteres as $patron) {
        expect($tabla)->toHaveKey($patron);

        $texto .= $tabla[$patron];
    }

    // 6. Y EL CODIGO EMPIEZA Y TERMINA CON EL CARACTER DE INICIO Y FIN.
    expect($texto[0])->toBe('*')
        ->and($texto[strlen($texto) - 1])->toBe('*');

    return substr($texto, 1, -1);
}

/**
 * LO QUE SE IMPRIME SE DECODIFICA: el SVG de un numero de tarjeta devuelve
 * ese mismo numero.
 */
test('test_el_codigo_de_barras_impreso_se_decodifica_vuelta_a_su_numero', function () {
    $numero = 'GC-7KQX4M2W9B';

    $svg = Code39::svg($numero);

    expect(code39_decodifica($svg))->toBe($numero);
});

/**
 * LA TABLA ENTERA: cada caracter del alfabeto del CODE 39 se codifica y se
 * vuelve a leer igual. La tabla de la clase y la de la especificacion no
 * pueden discrepar en NI UN caracter.
 */
test('test_la_tabla_del_codigo_39_codifica_y_decodifica_todos_sus_caracteres', function () {
    foreach (array_keys(code39_tabla_de_la_especificacion()) as $caracter) {
        // LAS CLAVES NUMERICAS de PHP son enteras: el caracter se vuelve a
        // su texto, que es lo que se codifica.
        $caracter = (string) $caracter;

        if ($caracter === '*') {
            continue;
        }

        expect(code39_decodifica(Code39::svg($caracter)))->toBe($caracter);
    }
});

/**
 * EL ALFABETO ES EL DEL CODE 39: mayusculas, digitos y los cuatro signos que
 * la especificacion admite. Las minusculas NO son code 39 (son code 39
 * extendido, otra cosa), y el numero de la tarjeta siempre es mayusculas.
 */
test('test_el_codigo_de_barras_solo_admite_el_alfabeto_del_code_39', function () {
    expect(Code39::supports('GC-7KQX4M2W9B'))->toBeTrue()
        ->and(Code39::supports('0123456789'))->toBeTrue()
        ->and(Code39::supports('ABCDEFGHIJKLMNOPQRSTUVWXYZ'))->toBeTrue()
        ->and(Code39::supports('-. $/+%'))->toBeTrue()
        // Y LO QUE NO ES:
        ->and(Code39::supports(''))->toBeFalse()
        ->and(Code39::supports('gc-7kqx4m2w9b'))->toBeFalse()
        ->and(Code39::supports('GC_7KQX4M2W9B'))->toBeFalse()
        ->and(Code39::supports('GC-ÑANDÚ'))->toBeFalse();
});

/**
 * EL NUMERO DE LA TARJETA CABE EN EL CODIGO: el formato es `GC-` y diez
 * caracteres del alfabeto que no confunde letras con digitos (la `O` con el
 * cero y la `I` con el uno), y todos son del CODE 39.
 */
test('test_el_numero_de_una_tarjeta_se_puede_codificar_en_code_39', function () {
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    for ($posicion = 0; $posicion < 10; $posicion++) {
        $numero = 'GC-'.str_repeat('A', $posicion).'7KQX4M2W9B';

        expect(Code39::supports($numero))->toBeTrue();
    }

    // Y EL ALFABETO ENTERO: ninguna letra ni digito del numero se sale del
    // code 39.
    foreach (str_split($alfabeto) as $caracter) {
        expect(Code39::supports($caracter))->toBeTrue();
    }
});

/**
 * EL DIBUJO TIENE LO QUE TIENE QUE TENER: la zona quieta (diez elementos
 * estrechos a cada lado, que es lo que pide la especificacion para que el
 * escaner encuentre el inicio) y una barra por cada elemento del codigo.
 */
test('test_el_codigo_de_barras_deja_la_zona_quieta_que_pide_la_especificacion', function () {
    $svg = Code39::svg('GC-7KQX4M2W9B');

    $dom = new DOMDocument;

    expect($dom->loadXML($svg))->toBeTrue();

    $xpath = new DOMXPath($dom);

    $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');

    // 1. LAS ZONAS QUIETAS: dos, y las dos del ancho de diez elementos
    //    estrechos.
    $quietas = $xpath->query('//svg:rect[@class="barcode__quiet"]');

    expect($quietas)->toHaveCount(2);

    foreach ($quietas as $quieta) {
        /** @var DOMElement $quieta */
        expect((float) $quieta->getAttribute('width'))->toBe(10.0 * Code39::NARROW_WIDTH);
    }

    // 2. Y EL CUERPO: quince caracteres (el de inicio, los trece del numero
    //    y el de fin) con nueve elementos cada uno, mas los catorce
    //    separadores.
    $cuerpo = $xpath->query('//svg:g[@class="barcode__body"]/svg:rect');

    expect($cuerpo)->toHaveCount(15 * 9 + 14);
});
