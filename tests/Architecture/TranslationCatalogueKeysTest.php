<?php

use Tests\Support\TranslationKeyScanner;

/**
 * F3-13a — el CATALOGO y el CODIGO se hablan.
 *
 * Regla que fija: *toda clave que el codigo pide esta sembrada, toda clave
 * sembrada la pide alguien, y ninguna clave se calcula*.
 *
 * EL PROBLEMA que esta regla cierra: cuando el copy pasa de codigo a dato,
 * NADA lo ata. Si el seeder pierde `common.print.queued`, la caja enseña
 * `common.print.queued` en vez del texto, y la suite sigue en VERDE: nadie
 * mira la pantalla, y el seeder no sabe quien lo lee. Un catalogo y un codigo
 * que no se hablan son dos verdades, y la segunda no la mira nadie.
 *
 * LAS TRES DIRECCIONES:
 *
 *  - `usada-no-sembrada`: el codigo pide una clave que el catalogo no tiene.
 *    La pantalla enseñaria la clave en crudo.
 *  - `sembrada-no-usada`: el catalogo tiene una clave que nadie pide. Es copy
 *    muerto, que se acumula en silencio y que nadie mantiene.
 *  - `clave-dinamica`: el codigo pide una clave que CALCULA. El escaner solo
 *    ve literales, y una clave que escapa del escaner es una clave que nadie
 *    comprueba.
 *
 * Y ES UN ESCANER, NO UNA LISTA: el test no lleva el catalogo dentro. Crece
 * solo cuando F3-13b extraiga mas pantallas, y la garantia sigue valiendo
 * sin tocarlo.
 *
 * Y EL ESCANER NO ES VACIO: el fixture `tests/Fixtures/TranslationKeyFixture.ts`
 * lleva, a proposito, una clave que no esta en el catalogo y un catalogo con
 * una clave muerta, y este test comprueba que el escaner las ve. Sin esa
 * prueba, un escaner que no escanea pasaria en verde y no probaria nada.
 */
test('test_toda_clave_que_pide_el_codigo_esta_sembrada_y_ninguna_clave_sobra', function () {
    // 1. El catalogo DECLARADO se lee y no esta vacio: un escaner que no
    //    lee el catalogo pasaria en verde sin comprobar nada.
    $catalogo = TranslationKeyScanner::clavesDelCatalogo();

    expect($catalogo)->not->toBeEmpty('El escaner no lee el catalogo: no escanea.')
        ->and(count($catalogo))->toBeGreaterThan(100);

    // 2. Y el codigo del NAVEGADOR usa claves: un escaner que no ve el
    //    codigo tampoco comprueba nada.
    $usadas = TranslationKeyScanner::clavesUsadas();

    expect($usadas)->not->toBeEmpty('El escaner no ve el codigo del navegador: no escanea.');

    // 3. Ninguna clave usada falta en el catalogo, y ninguna clave calculada
    //    se escapa del escaner.
    $hallazgosDeUso = TranslationKeyScanner::hallazgosDeUso();

    expect($hallazgosDeUso)->toBeEmpty(TranslationKeyScanner::mensajeDeFallo($hallazgosDeUso));

    // 4. Y ninguna clave sembrada sobra: el copy muerto se acumula en
    //    silencio si nadie lo dice.
    $hallazgosDeCatalogo = TranslationKeyScanner::hallazgosDeCatalogo();

    expect($hallazgosDeCatalogo)->toBeEmpty(TranslationKeyScanner::mensajeDeFallo($hallazgosDeCatalogo));

    // 5. Y EL ESCANER NO ES VACIO: el fixture con una clave ausente SE
    //    DETECTA, con su tipo y con su clave. Sin esto, un escaner roto
    //    pasaria en verde.
    $detectados = TranslationKeyScanner::hallazgosDeUso(base_path('tests/Fixtures'), base_path('tests/Fixtures'));

    $delFixture = array_values(array_filter(
        $detectados,
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], 'tests/Fixtures/TranslationKeyFixture.ts')
            && $hallazgo['clave'] === 'prueba.clave.ausente'
    ));

    expect($detectados)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and($delFixture)->not->toBeEmpty('El escaner no detecta la clave ausente del fixture.')
        ->and($delFixture[0]['tipo'])->toBe('usada-no-sembrada');

    // 6. Y LA DIRECCION CONTRARIA TAMBIEN SE DETECTA: el catalogo del
    //    fixture tiene una clave sembrada que nadie pide.
    $muertas = TranslationKeyScanner::hallazgosDeCatalogo(base_path('tests/Fixtures/TranslationKeyFixture.ts'));

    $delCatalogo = array_values(array_filter(
        $muertas,
        static fn (array $hallazgo): bool => $hallazgo['clave'] === 'prueba.clave.muerta'
    ));

    expect($muertas)->not->toBeEmpty('El escaner no lee el catalogo del fixture.')
        ->and($delCatalogo)->not->toBeEmpty('El escaner no detecta la clave muerta del fixture.')
        ->and($delCatalogo[0]['tipo'])->toBe('sembrada-no-usada');
});
