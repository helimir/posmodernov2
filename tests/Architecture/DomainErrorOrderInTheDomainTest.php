<?php

use Tests\Support\DomainErrorBoundaryScanner;

/**
 * F3-24 - El DOMINIO captura el fallo del DOMINIO antes que el GENERICO.
 *
 * REGLA que fija: *el `catch` de la excepcion TIPADA va ANTES del `catch`
 * generico, tambien en el DOMINIO*.
 *
 * EL PROBLEMA que esta regla cierra: el escaner de la F3-21 mira el BORDE
 * (`app/Http/Controllers`), y el DOMINIO se queda fuera. Pero el corredor de
 * emision esta en el dominio, y su `catch (Throwable)` es el que se traga el
 * codigo: con el orden equivocado, la excepcion tipada cae en el generico, el
 * codigo se pierde y el cajero vuelve a leer la frase en castellano. Y el
 * fallo es SILENCIOSO: la suite sigue en verde, porque el `catch` generico
 * funciona.
 *
 * Y QUE MIRA: el `catch (Throwable)` que PROPAGA el fallo (lo re-lanza, o lee
 * su codigo o su mensaje). Un `catch (Throwable)` que se traga el fallo a
 * proposito no es un hallazgo: ahi no hay nada que propagar.
 *
 * Y EL ESCANER NO ES VACIO: el fixture `tests/Fixtures/DomainErrorOrderFixture`
 * lleva, a proposito, el orden MAL, y este test comprueba que el escaner lo
 * ve. Sin esa prueba, un escaner roto pasaria en verde.
 */
test('test_el_dominio_captura_el_fallo_tipado_antes_del_generico', function () {
    // 1. El DOMINIO se escanea, y no se escanea NADA: no hay un `catch`
    //    generico delante del tipado.
    $hallazgos = DomainErrorBoundaryScanner::hallazgosDelDominio();

    expect($hallazgos)->toBeEmpty(DomainErrorBoundaryScanner::mensajeDeFalloDelDominio($hallazgos));

    // 2. Y EL ESCANER NO ES VACIO: el fixture lleva el orden MAL, y el
    //    escaner lo ve, con su tipo.
    $delFixture = DomainErrorBoundaryScanner::hallazgosDelDominio(
        base_path('tests/Fixtures/DomainErrorOrderFixture')
    );

    expect($delFixture)->not->toBeEmpty('El escaner no encuentra el orden incorrecto: no escanea.')
        ->and($delFixture[0]['tipo'])->toBe('orden-incorrecto')
        ->and($delFixture[0]['ruta'])->toContain('OrdenIncorrecto.php');

    // 3. Y EL ALCANCE es el DOMINIO: el escaner mira `app/Domain`, que es
    //    donde vive el corredor de emision.
    expect(str_replace('\\', '/', DomainErrorBoundaryScanner::directorioDelDominioPorDefecto()))
        ->toContain('app/Domain');
});
