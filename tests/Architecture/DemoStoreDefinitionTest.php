<?php

/**
 * F3-61-T — LA TIENDA DE DEMOSTRACION SE DEFINE EN UN SOLO SITIO.
 *
 * REGLA que fija: *la tienda de demostracion se define en un solo sitio*.
 *
 * EL PORQUE: el codigo natural de la tienda de demostracion (`DEMO`) es un
 * DATO que se escribe, y que se LEE en dos papeles: la tienda que se siembra
 * y la regla que dice que esa tienda no es una tienda del negocio. Con dos
 * copias del literal, un cambio de nombre deja la puerta contando una tienda
 * de mentira (o deja la sembradora sembrando una tienda que la puerta
 * cuenta), y el mecanismo vuelve a mentir sin que nadie lo note.
 *
 * Y EL GUARDIAN: el codigo vive en `BusinessStores::DEMO_CODE_NAME`, y este
 * test vigila que no aparezca en ningun otro sitio del codigo de la
 * aplicacion (`app/`) ni de las sembradoras (`database/seeders/`). Un literal
 * repetido no es una preferencia: es una regla con dos verdades.
 *
 * Y LA PRUEBA NO ESTA VACIA: si el escaner no encontrara el literal del
 * codigo de la aplicacion, el test pasaria en verde sin vigilar nada.
 */
test('test_la_tienda_de_demostracion_se_define_en_un_solo_sitio', function () {
    $raiz = base_path();

    // El LITERAL del codigo natural: entre comillas, y solo el (ni un
    // prefijo como `DEMO-COLA-500`, ni una palabra dentro de una frase).
    $literal = '/([\'"])DEMO\1/';

    $donde = [];

    foreach (['app', 'database/seeders'] as $directorio) {
        $iterador = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($raiz.'/'.$directorio, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterador as $fichero) {
            if (! $fichero instanceof SplFileInfo || ! $fichero->isFile()) {
                continue;
            }

            if (strtolower($fichero->getExtension()) !== 'php') {
                continue;
            }

            $contenido = (string) file_get_contents($fichero->getPathname());

            if (preg_match_all($literal, $contenido) === 0) {
                continue;
            }

            $donde[] = str_replace('\\', '/', str_replace($raiz.'/', '', $fichero->getPathname()));
        }
    }

    sort($donde);

    $mensaje = 'El codigo natural de la tienda de demostracion se escribe en mas de un sitio: '
        .implode(', ', $donde)
        .'. Vive en BusinessStores::DEMO_CODE_NAME, y el resto lo apunta.';

    expect($donde)->toBe(['app/Domain/Stores/BusinessStores.php'], $mensaje);

    // Y EL ESCANER NO ESTA VACIO: el literal se ve en la definicion.
    $definicion = (string) file_get_contents($raiz.'/app/Domain/Stores/BusinessStores.php');

    expect(preg_match_all($literal, $definicion))->toBe(1)
        ->and($definicion)->toContain('DEMO_CODE_NAME');
});
