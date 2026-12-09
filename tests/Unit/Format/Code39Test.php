<?php

use App\Support\Format\Code39;
use Tests\Support\Code39Decoder;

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
 * (ANSI MH10.8M) esta en `Tests\Support\Code39Decoder`, aparte de la de la
 * clase, y el test DECODIFICA lo que la clase imprime con la tabla de ahi.
 * Si las dos tablas no coinciden, el test se cae.
 *
 * Este test es de `tests/Unit`: la regla es pura, sin base de datos.
 */

/**
 * LO QUE SE IMPRIME SE DECODIFICA: el SVG de un numero de tarjeta devuelve
 * ese mismo numero.
 */
test('test_el_codigo_de_barras_impreso_se_decodifica_vuelta_a_su_numero', function () {
    $numero = 'GC-7KQX4M2W9B';

    $svg = Code39::svg($numero);

    expect(Code39Decoder::decode($svg))->toBe($numero);
});

/**
 * LA TABLA ENTERA: cada caracter del alfabeto del CODE 39 se codifica y se
 * vuelve a leer igual. La tabla de la clase y la de la especificacion no
 * pueden discrepar en NI UN caracter.
 */
test('test_la_tabla_del_codigo_39_codifica_y_decodifica_todos_sus_caracteres', function () {
    foreach (array_keys(Code39Decoder::specification()) as $caracter) {
        // LAS CLAVES NUMERICAS de PHP son enteras: el caracter se vuelve a
        // su texto, que es lo que se codifica.
        $caracter = (string) $caracter;

        if ($caracter === '*') {
            continue;
        }

        expect(Code39Decoder::decode(Code39::svg($caracter)))->toBe($caracter);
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
 * escaner encuentre el inicio) y un elemento por cada elemento del codigo.
 */
test('test_el_codigo_de_barras_deja_la_zona_quieta_que_pide_la_especificacion', function () {
    $svg = Code39::svg('GC-7KQX4M2W9B');

    $dom = new DOMDocument();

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
