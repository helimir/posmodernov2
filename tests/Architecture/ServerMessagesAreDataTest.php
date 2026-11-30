<?php

use Tests\Support\HardcodedMessageScanner;

/**
 * F3-13b - El COPY del BORDE es DATO, y el escaner lo ata.
 *
 * REGLA que fija: *el servidor no escribe sus mensajes en el codigo*. El
 * `errorMsg` del contrato de la API sale del CATALOGO (F3-13a), y un literal
 * escrito en un controlador es un mensaje que nadie traduce y nadie revisa.
 *
 * EL PROBLEMA que esta regla cierra: cuando el copy pasa de codigo a dato,
 * NADA lo ata. Si alguien escribe un mensaje en castellano dentro de un
 * controlador, la suite sigue en VERDE: nadie mira la pantalla, y el
 * catalogo no sabe que ese texto existe. El escaner de CLAVES (F3-13a) ata
 * las dos direcciones de las claves; este ata la DIRECCION que aquel no
 * cubre: el mensaje que NO LLEGA al catalogo.
 *
 * Y EL ESCANER NO ES VACIO: el fixture `tests/Fixtures/ServerMessageFixture`
 * lleva, a proposito, un `errorMsg` escrito a mano, y este test comprueba
 * que el escaner lo ve. Sin esa prueba, un escaner roto pasaria en verde.
 *
 * Y EL BORDE ES `app/Http/**`: los controladores y el middleware. El
 * DOMINIO queda fuera, y es la DEUDA con nombre: el dominio lanza
 * `RuntimeException` pelada y el borde la reenvia (101 sitios de `catch`).
 * Traducir eso exige dar al dominio EXCEPCIONES TIPADAS con clave, y es
 * otra unidad.
 */
test('test_el_mensaje_del_borde_no_vive_en_el_codigo_sino_en_el_catalogo', function () {
    // 1. El BORDE se escanea, y no se escanea NADA: no hay copy a pelo.
    $hallazgos = HardcodedMessageScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(HardcodedMessageScanner::mensajeDeFallo($hallazgos));

    // 2. Y EL ESCANER NO ES VACIO: el fixture con un mensaje a mano SE
    //    DETECTA, con su tipo y su texto. Sin esto, un escaner que no
    //    escanea pasaria en verde.
    $delFixture = HardcodedMessageScanner::hallazgos(base_path('tests/Fixtures'));

    $detectados = array_values(array_filter(
        $delFixture,
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], 'tests/Fixtures/ServerMessageFixture.php')
    ));

    expect($detectados)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and($detectados[0]['tipo'])->toBe('errorMsg-a-pelo')
        ->and($detectados[0]['texto'])->toContain('escrito en el codigo');
});
