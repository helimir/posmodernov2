<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\InputDefinition;

/**
 * La DEFINICION GLOBAL de la consola: las opciones que tiene CUALQUIER
 * comando (`--quiet`, `--no-interaction`…), que no son de un comando pero que
 * también se pueden teclear. Vive en un metodo protegido del kernel, asi que
 * se lee con reflexion: lo que se busca son las OPCIONES, no el comportamiento.
 */
function definicion_global_de_la_consola(): InputDefinition
{
    $kernel = app(ConsoleKernel::class);
    $metodo = new ReflectionMethod($kernel, 'getArtisan');
    $metodo->setAccessible(true);

    return $metodo->invoke($kernel)->getDefinition();
}

/**
 * F3-60-T — LA GUIA DEL ENSAYO ES EJECUTABLE: su guion se puede teclear.
 *
 * REGLA que fija: *el guion de la guía del ensayo se puede ejecutar*. Una guía
 * que nombra una opción que el comando no tiene, o que se calla una opción que
 * el comando exige, no es una guía: es un texto, y el operador lo teclea y el
 * comando le contesta que no.
 *
 * Y EL CODIGO ES LA VERDAD: la guía no dice lo que el comando puede hacer, el
 * comando dice lo que puede hacer, y la guía lo cuenta. Por eso esta prueba
 * compara las dos cosas y no el texto de la guía con una copia de si mismo.
 *
 * Y ES BARATA: no toca la base de datos. Compara ficheros con definiciones de
 * comandos: los COMANDOS que la guía nombra existen, las OPCIONES que la guía
 * documenta existen, la guía documenta TODAS las opciones del ensayo, y la
 * guía nombra los DOS comandos que hacen la EVIDENCIA.
 */
test('test_la_guia_del_ensayo_nombra_las_opciones_que_el_comando_tiene', function () {
    $fichero = base_path('docs/guia-del-ensayo.md');

    expect(file_exists($fichero))->toBeTrue('La guia del ensayo no existe: docs/guia-del-ensayo.md.');

    $contenido = (string) file_get_contents($fichero);

    // 1. Los COMANDOS que la guía nombra.
    preg_match_all('/\bops:[a-z0-9-]+/', $contenido, $coincidencias);

    $nombrados = array_values(array_unique($coincidencias[0]));
    $comandos = Artisan::all();

    expect($nombrados)->not->toBeEmpty('La guia del ensayo no nombra ningun comando.');

    $inexistentes = [];

    foreach ($nombrados as $comando) {
        if (! array_key_exists($comando, $comandos)) {
            $inexistentes[] = $comando;
        }
    }

    expect($inexistentes)->toBe([], 'La guia nombra comandos que no existen en la aplicacion.');

    // 2. Las OPCIONES que la guía documenta: las de las tablas y las de los
    //    comandos que la guía escribe. Todas tienen que existir.
    preg_match_all('/--([a-z][a-z0-9-]*)/', $contenido, $coincidencias);

    $documentadas = array_values(array_unique($coincidencias[1]));

    // Las opciones de TODOS los comandos de la aplicacion, mas las globales.
    $existentes = [];

    foreach ($comandos as $comando) {
        foreach (array_keys($comando->getDefinition()->getOptions()) as $opcion) {
            $existentes[] = $opcion;
        }
    }

    // Las opciones GLOBALES (las de cualquier comando): las que no son de un
    // comando, pero que tambien se pueden teclear.
    $globales = array_keys(definicion_global_de_la_consola()->getOptions());

    $existentes = array_values(array_unique(array_merge($existentes, $globales)));

    $inventadas = array_values(array_diff($documentadas, $existentes));

    expect($inventadas)->toBe([], 'La guia documenta opciones que ningun comando de la aplicacion tiene.');

    // 3. Y la guía documenta TODAS las opciones del comando del ensayo.
    $opcionesDelEnsayo = array_keys($comandos['ops:cutover-dry-run']->getDefinition()->getOptions());

    $calladas = array_values(array_diff($opcionesDelEnsayo, $documentadas));

    expect($calladas)->toBe([], 'La guia no nombra alguna opcion que el comando del ensayo tiene.');

    // 4. Y los DOS comandos que hacen la evidencia, con el modo JSON del
    //    checklist: eso es lo que se archiva con el acta.
    expect($nombrados)->toContain('ops:cutover-dry-run')
        ->and($nombrados)->toContain('ops:opening-balances-checklist')
        ->and($documentadas)->toContain('json');
});
