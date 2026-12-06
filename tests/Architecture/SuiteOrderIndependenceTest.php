<?php

use Tests\Support\SuiteHelpers;

/**
 * F3-33 — LA SUITE NO DEPENDE DEL ORDEN EN QUE CORREN LAS PRUEBAS.
 *
 * EL DEFECTO que esta unidad cierra: *la suite era verde por el orden
 * alfabetico de las carpetas, y no por otra cosa*. Dos fallos, verificados
 * identicos en `main`:
 *
 *  - `CatalogHttpJourneyTest` usaba `token_csrf_de()`, que solo existia en
 *    `PosHttpJourneyTest`: aislado, el fichero reventaba con "Call to
 *    undefined function";
 *  - `tests/Feature/I18n` (y `tests/Feature/Domain`) antes de
 *    `tests/Feature/Accounting` dejaban el catalogo de cuentas sembrado FUERA
 *    de la transaccion que envuelve cada prueba, y los tests de saldos de
 *    apertura morian con `accounts_code_unique`.
 *
 * En la CI no se sufria porque `Accounting` corria antes que `I18n`: NADIE LO
 * DECIDIO, PASO. Y una bomba de relojería es exactamente eso: un fallo que
 * no duele hasta el dia que alguien reordena.
 *
 * LAS REGLAS que fija este fichero:
 *
 *  - **un ayudante que usan dos pruebas vive en `tests/Support/`**: un
 *    ayudante declarado en un fichero de pruebas y usado en otro solo
 *    funciona si el primero se carga antes que el segundo, y eso es un
 *    accidente, no un contrato;
 *  - **los dos ordenes de la suite son la MISMA suite**: las dos
 *    configuraciones declaran el mismo entorno y cubren exactamente los
 *    mismos ficheros, y el orden inverso esta escrito (si no, su verde es
 *    falso: no probaria nada);
 *  - **la puerta de la CI corre los DOS**: un verde que solo se ha visto en
 *    un orden no es un verde;
 *  - **el E2E no depende del estado que dejo la suite**: tiene su propia base
 *    y su propia siembra.
 *
 * Y LO QUE ESTA FUERA: esta comprobacion mira el CODIGO y la CONFIGURACION,
 * no ejecuta la suite. La EJECUCION en los dos ordenes la hace la CI, y sus
 * dos verdes son la prueba de que las reglas de aqui se cumplen.
 */
test('test_ninguna_prueba_usa_un_ayudante_que_esta_declarado_en_otra_prueba', function () {
    $prestados = SuiteHelpers::ayudantesPrestados();

    $mensaje = 'Un ayudante declarado en una prueba y usado en otra solo funciona si la primera se carga antes que la segunda: eso es un accidente, no un contrato. El ayudante vive en tests/Support/.';

    foreach ($prestados as $prestamo) {
        $mensaje .= "\n  ".$prestamo;
    }

    expect($prestados)->toBe([], $mensaje);
});

/**
 * LOS DOS ORDENES SON LA MISMA SUITE.
 */
test('test_los_dos_ordenes_de_la_suite_declaran_el_mismo_entorno_y_los_mismos_ficheros', function () {
    // 1. Las DOS configuraciones existen: el orden de siempre y el inverso.
    foreach (SuiteHelpers::CONFIGURACIONES as $configuracion) {
        expect(file_exists(base_path($configuracion)))->toBeTrue(
            "La suite no tiene la configuracion {$configuracion}."
        );
    }

    // 2. El ENTORNO es el MISMO: una base de datos distinta en el segundo
    //    orden probaria OTRA suite, no la misma en otro orden.
    expect(SuiteHelpers::entornoDe('phpunit.xml'))->toBe(
        SuiteHelpers::entornoDe('phpunit.inverso.xml')
    );

    // 3. Y los FICHEROS son los MISMOS, y son los que existen: el orden
    //    inverso tiene que cubrir la suite ENTERA. Una carpeta de pruebas
    //    nueva que no esta en la configuracion inversa sale aqui.
    $deLaSuite = SuiteHelpers::ficherosDePrueba();

    expect(SuiteHelpers::ficherosDeLaConfiguracion('phpunit.xml'))->toBe($deLaSuite)
        ->and(SuiteHelpers::ficherosDeLaConfiguracion('phpunit.inverso.xml'))->toBe($deLaSuite);

    // 4. Y la suite no esta vacia: un orden que no cubre nada no prueba nada.
    expect($deLaSuite)->not->toBe([])
        ->and(count($deLaSuite))->toBeGreaterThan(100);
});

/**
 * LA PUERTA CORRE LOS DOS ORDENES.
 */
test('test_la_puerta_de_la_ci_corre_los_dos_ordenes_de_la_suite', function () {
    $workflow = base_path('.github/workflows/tests.yml');

    expect(file_exists($workflow))->toBeTrue('El repositorio no tiene el workflow de la puerta.');

    $contenido = (string) file_get_contents($workflow);

    // 1. La suite corre con la configuracion de siempre.
    expect($contenido)->toContain('./vendor/bin/pest');

    // 2. Y TAMBIEN con la del orden inverso: un verde que solo se ha visto en
    //    un orden no es un verde, es una loteria con buena suerte.
    expect($contenido)->toContain('phpunit.inverso.xml');
});

/**
 * EL E2E NO DEPENDE DEL ESTADO QUE DEJO LA SUITE.
 */
test('test_el_e2e_tiene_su_propia_base_y_no_depende_del_estado_que_dejo_la_suite', function () {
    $entorno = (string) file_get_contents(base_path('e2e/support/env.ts'));
    $base = (string) file_get_contents(base_path('e2e/support/database.ts'));
    $workflow = (string) file_get_contents(base_path('.github/workflows/tests.yml'));

    // 1. LA BASE DEL E2E TIENE SU PROPIO NOMBRE, y el nombre lo dice.
    preg_match("/E2E_DATABASE \?\? '([^']+)'/", $entorno, $coincidencia);

    $nombre = $coincidencia[1] ?? '';

    expect($nombre)->not->toBe('')
        ->and($nombre)->toEndWith('_e2e');

    // 2. Y ES DISTINTA de la de la suite: si compartieran base, el E2E
    //    encontraria lo que la suite dejo, y su verde dependeria del orden.
    $deLaSuite = SuiteHelpers::entornoDe('phpunit.xml')['env:DB_DATABASE'] ?? '';

    expect($deLaSuite)->not->toBe('')
        ->and($nombre)->not->toBe($deLaSuite);

    // 3. Y EL E2E SE SIEMBRA SU PROPIA BASE, y se RECHAZA a tocar una que no
    //    sea suya: sin ese `exit(2)`, una variable mal puesta borraria el
    //    trabajo del dia.
    expect($base)->toContain('migrate:fresh')
        ->and($base)->toContain('_e2e');

    // 4. Y LA CI le da su propia base, en su propio job.
    expect($workflow)->toContain('pos_moderno_v2_e2e');
});
