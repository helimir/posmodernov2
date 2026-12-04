<?php

use Tests\Support\InterfaceCopyScanner;

/**
 * F3-13c, F3-25 — el COPY de la INTERFAZ es DATO, y el escaner lo ata.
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
 *  4. El literal en una PROP DE COPY de un objeto de JavaScript (los titulos
 *     del menu y las etiquetas de una configuracion viven ahi, no en un
 *     atributo).
 *
 * Y LA LISTA DE PROPS DE COPY ES POSITIVA: lo que el escaner EXAMINA es lo
 * que lleva copy en este repositorio. Los atributos TECNICOS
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
            'copy-de-objeto-a-pelo'
        );

    // 3. Y EL ESCANER VE LAS CUATRO FORMAS, Y SOLO CUATRO: una forma que no
    //    esta en la lista es una forma que el escaner no conoce, y el
    //    contrato del escaner esta cerrado.
    $esperadas = InterfaceCopyScanner::TIPOS;

    sort($esperadas);
    sort($tipos);

    expect($tipos)->toBe($esperadas);

    // 4. Y LOS ATRIBUTOS TECNICOS NO SON COPY: el fixture los trae, y el
    //    escaner no los marca. La lista de props de copy es POSITIVA, y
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
            'active',
            'GET',
        ], true)
    ));

    expect($delFixtureSinCopy)->toBeEmpty();
});

/**
 * F3-25 — D9: el escaner ve el COPY de las EXPRESIONES.
 *
 * REGLA que fija: *el copy de una pantalla no vive solo en los atributos del
 * JSX*. Una prop de copy escrita en un objeto de JavaScript (`{ label:
 * 'Cuentas por cobrar' }`) es copy a pelo, y antes de esta unidad NADA lo
 * veia: el escaner miraba el JSX y los objetos de configuracion, pero solo
 * con tres props (`title`, `label`, `description`).
 *
 * Y LA REGLA QUE LO HACE PRECISO: *en una prop de copy, un LITERAL es un
 * hallazgo*. El valor tiene que venir del catalogo (`t('...')`) o de una
 * variable: una variable no se puede juzgar, y por eso no es un hallazgo.
 *
 * Y LA LISTA DE PROPS es la MISMA que la de los atributos del JSX, y es
 * POSITIVA: `label`, `title`, `description`, `placeholder`, `heading`,
 * `tooltip`, `message`, `empty`, `caption` y `subtitle`. Las props TECNICAS
 * (`type`, `method`, `value`, `url`...) no se examinan, y por eso no pueden
 * dar falsos positivos.
 */
test('test_el_escaner_ve_el_copy_de_las_expresiones_de_javascript', function () {
    $ruta = 'tests/Fixtures/InterfaceCopyFixture.tsx';

    $delFixture = array_values(array_filter(
        InterfaceCopyScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], $ruta)
    ));

    // 1. El literal de una prop de copy que NO es un atributo del JSX se ve:
    //    es copy a pelo, y el escaner lo dice con el fichero y la linea.
    $expresiones = array_values(array_filter(
        $delFixture,
        static fn (array $hallazgo): bool => $hallazgo['tipo'] === 'copy-de-objeto-a-pelo'
            && $hallazgo['texto'] === 'Fixture message'
    ));

    expect($expresiones)->toHaveCount(1);

    // 2. Y la LINEA es la del literal: el hallazgo dice DONDE esta el copy.
    $codigo = (string) file_get_contents(base_path($ruta));

    $lineaEsperada = null;

    foreach (explode("\n", $codigo) as $indice => $linea) {
        if (str_contains($linea, "message: 'Fixture message'")) {
            $lineaEsperada = $indice + 1;

            break;
        }
    }

    expect($lineaEsperada)->not->toBeNull()
        ->and($expresiones[0]['ruta'])->toBe($ruta)
        ->and($expresiones[0]['linea'])->toBe($lineaEsperada);
});

/**
 * F3-25 — D9: el LIMITE del escaner, escrito.
 *
 * REGLA que fija: *un CONDICIONAL de JavaScript no se juzga*. Distinguir un
 * literal de copy de un token tecnico dentro de un `cond ? 'a' : 'b'` es
 * ADIVINAR (`'GET'` y `'POST'`, `'active'` y `'inactive'`, `'asc'` y
 * `'desc'` son tokens, no copy), y adivinar en un escaner es peor que no
 * mirar: un falso positivo en la CI es ruido, y el ruido apaga al guardian.
 *
 * Y POR ESO EL LIMITE ESTA ESCRITO, y no es un olvido: el escaner juzga un
 * literal DIRECTO, y solo un literal directo.
 */
test('test_el_escaner_no_juzga_un_condicional_de_javascript', function () {
    $ruta = 'tests/Fixtures/InterfaceCopyFixture.tsx';

    $delFixture = array_values(array_filter(
        InterfaceCopyScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], $ruta)
    ));

    $textos = array_map(static fn (array $hallazgo): string => $hallazgo['texto'], $delFixture);

    // 1. El condicional NO se marca: ni la rama verdadera ni la falsa.
    expect($textos)->not->toContain('Fixture uno')
        ->and($textos)->not->toContain('Fixture dos');

    // 2. Y la RESOLUCION del catalogo tampoco: `t('...')` es la clave que se
    //    pide al catalogo, no copy a pelo.
    expect($textos)->not->toContain('common.label');

    // 3. Y una VARIABLE tampoco: una variable no se puede juzgar, y el
    //    escaner no juzga lo que no puede ver.
    expect($textos)->not->toContain('Fixture variable');
});
