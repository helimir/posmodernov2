<?php

use Tests\Support\InterfaceCopyScanner;

/**
 * F3-13c — el COPY de la INTERFAZ es DATO, y el escaner lo ata.
 *
 * REGLA que fija: *la pantalla no escribe su copy en el codigo*. El texto que
 * ve la persona delante de la pantalla sale del CATALOGO (la tabla
 * `language_translations`), que el servidor resuelve y manda en la prop
 * compartida `i18n`. Un literal escrito en una pantalla es un texto que
 * nadie traduce, nadie revisa y nadie sabe que existe.
 *
 * EL PROBLEMA que esta regla cierra: cuando el copy pasa de codigo a dato,
 * NADA lo ata. El escaner de CLAVES (F3-13a) ata las dos direcciones de las
 * claves; el de MENSAJES DEL BORDE (F3-13b) ata los mensajes que el servidor
 * escribe al usuario. Este ata la DIRECCION que ninguno de los dos cubre: el
 * TEXTO que la propia pantalla escribe. Sin el, el backoffice entero puede
 * seguir en ingles hardcodeado y la suite sigue en VERDE: nadie mira la
 * pantalla, y el catalogo no sabe que ese texto existe.
 *
 * Y EL ESCANER TIENE QUE VER LAS CUATRO FORMAS, y solo cuatro:
 *
 *  1. El nodo de texto del JSX (`>Cart<`).
 *  2. El literal en un atributo de copy (`placeholder="..."`).
 *  3. El literal pasado a una funcion `set...Error`.
 *  4. El literal en la propiedad `title`/`label`/`description` de un objeto de
 *     configuracion (los titulos del menu viven ahi, no en un atributo).
 *
 * Y LA LISTA DE ATRIBUTOS DE COPY ES POSITIVA: lo que el escaner EXAMINA es
 * lo que lleva copy en este repositorio. Los atributos TECNICOS
 * (`className`, `href`, `type`, `id`, `value`, `key`, `data-*`, `role`,
 * `method`, `action`, `autoComplete`...) y los del SVG no se examinan, y por
 * eso NO pueden dar falsos positivos.
 *
 * Y EL ESCANER NO ES VACIO: el fixture `tests/Fixtures/InterfaceCopyFixture.tsx`
 * lleva, a proposito, un caso de CADA forma, y este test comprueba que las ve
 * todas. Sin esa prueba, un escaner roto pasaria en verde.
 *
 * Y EL ALCANCE es `resources/js/**`: las paginas y los componentes del
 * navegador.
 */
test('test_el_copy_de_la_interfaz_no_vive_en_el_codigo_sino_en_el_catalogo', function () {
    // 1. El NAVEGADOR se escanea, y no se escanea NADA: no hay copy a pelo.
    $hallazgos = InterfaceCopyScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(InterfaceCopyScanner::mensajeDeFallo($hallazgos));

    // 2. Y EL ESCANER NO ES VACIO: el fixture lleva un caso de CADA forma, y
    //    el escaner las ve todas. Sin esto, un escaner que no escanea (o que
    //    escanea una sola forma) pasaria en verde.
    $delFixture = array_values(array_filter(
        InterfaceCopyScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], 'tests/Fixtures/InterfaceCopyFixture.tsx')
    ));

    $tipos = array_values(array_unique(array_map(
        static fn (array $hallazgo): string => $hallazgo['tipo'],
        $delFixture
    )));

    expect($delFixture)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and($tipos)->toContain(
            'texto-jsx-a-pelo',
            'atributo-a-pelo',
            'set-error-a-pelo',
            'titulo-de-objeto-a-pelo'
        );

    // 3. Y EL ESCANER VE LAS CUATRO FORMAS, Y SOLO CUATRO: una forma que no
    //    esta en la lista es una forma que el escaner no conoce, y el
    //    contrato del escaner esta cerrado.
    $esperadas = InterfaceCopyScanner::TIPOS;

    sort($esperadas);
    sort($tipos);

    expect($tipos)->toBe($esperadas);

    // 4. Y LOS ATRIBUTOS TECNICOS NO SON COPY: el fixture los trae, y el
    //    escaner no los marca. La lista de atributos de copy es POSITIVA, y
    //    por eso lo tecnico no puede dar falsos positivos.
    $delFixtureSinCopy = array_values(array_filter(
        $delFixture,
        static fn (array $hallazgo): bool => in_array($hallazgo['texto'], [
            'fixture',
            'post',
            '/fixture',
            'none',
            'currentColor',
            'M4 4h16v16H4z',
        ], true)
    ));

    expect($delFixtureSinCopy)->toBeEmpty();
});
