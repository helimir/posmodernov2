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
 * Y EL ESCANER TIENE QUE VER TODAS LAS FORMAS: el borde escribe un mensaje
 * de muchas maneras (`errorMsg`, `abort`, `abort_if`, un `throw`, una clave
 * `message`, una clave `error` y un heredoc), y una regla que solo mira una
 * deja pasar el mensaje por la forma que nadie miraba.
 *
 * Y EL ESCANER NO ES VACIO: el fixture `tests/Fixtures/ServerMessageFixture`
 * lleva, a proposito, un caso de CADA forma, y este test comprueba que las
 * ve todas. Sin esa prueba, un escaner roto pasaria en verde.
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

    // 2. Y EL ESCANER NO ES VACIO: el fixture lleva un caso de CADA forma, y
    //    el escaner las ve todas. Sin esto, un escaner que no escanea (o que
    //    escanea una sola forma) pasaria en verde.
    $delFixture = array_values(array_filter(
        HardcodedMessageScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], 'tests/Fixtures/ServerMessageFixture.php')
    ));

    $tipos = array_values(array_unique(array_map(
        static fn (array $hallazgo): string => $hallazgo['tipo'],
        $delFixture
    )));

    expect($delFixture)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and($tipos)->toContain(
            'errorMsg-a-pelo',
            'abort-a-pelo',
            'abort_if-a-pelo',
            'throw-a-pelo',
            'message-a-pelo',
            'error-a-pelo',
            'heredoc-a-pelo'
        );
});
