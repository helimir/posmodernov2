<?php

use Tests\Support\DomainErrorBoundaryScanner;

/**
 * F3-21 - El BORDE captura el fallo del DOMINIO antes que el GENERICO.
 *
 * REGLA que fija: *el `catch` de la excepcion TIPADA del dominio va ANTES del
 * `catch` de `RuntimeException`*, y el `errorMsg` del 422 sale del catalogo.
 *
 * EL PROBLEMA que esta regla cierra: PHP comprueba los `catch` en orden. Con
 * el orden equivocado, la excepcion tipada cae en el `catch` generico, el
 * codigo se pierde y el usuario vuelve a leer el mensaje en crudo. Y el
 * fallo es SILENCIOSO: la suite sigue en verde, porque el `catch` generico
 * funciona.
 *
 * Y EL NUMERO: los sitios que reenvian el fallo del dominio al `errorMsg` del
 * 422 son los 55 de la deuda, y tienen que SEGUIR SIENDO 55. El numero es la
 * medida del alcance de la unidad: si crece, hay un sitio nuevo que nadie ha
 * mirado; si mengua, hay un sitio que ha dejado de reenviar el fallo.
 *
 * Y LA F3-38 (las campanas de tarjetas) SUMO DOS: la declaracion de la
 * campana (en el controlador de las campanas) y la venta de una tarjeta de
 * campana (en el de las tarjetas). Los dos reenvian el fallo del dominio con
 * su codigo, como los demas.
 *
 * Y LA F3-40 (el papel del saldo de la tarjeta) SUMO UNO: el papel de la
 * tarjeta (en el controlador de las tarjetas). Un papel que sale con el
 * `errorMsg` del dominio en vez de con su codigo, es un papel que ensena un
 * texto en crudo.
 *
 * Y LA F3-44 (el backoffice de las tarjetas sueltas) SUMO UNO: la lista de las
 * tarjetas (en el controlador de las tarjetas). El backoffice tambien
 * reenvia el fallo del dominio con su codigo, como los demas.
 */
test('test_el_borde_captura_el_fallo_del_dominio_antes_que_el_generico', function () {
    // 1. El ESCANER se lee y no escanea NADA: no hay un `catch` generico
    //    delante del tipado.
    $hallazgos = DomainErrorBoundaryScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(DomainErrorBoundaryScanner::mensajeDeFallo($hallazgos));

    // 2. Y los SITIOS que reenvian el fallo al `errorMsg` son los 56: el
    //    numero del alcance, ni mas ni menos.
    $sitios = DomainErrorBoundaryScanner::sitiosDelErrorMsg();

    expect(count($sitios))->toBe(56)
        ->and($sitios)->not->toBeEmpty('El escaner no encuentra los sitios del errorMsg: no escanea.');
});
