<?php

use App\Domain\Stores\BusinessStores;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * F3-23 — la comprobacion del despliegue.
 *
 * REGLA que fija: *el despliegue se comprueba con un comando, y el comando
 * NOMBRA lo que falta*.
 *
 * Y NO ES UN LISTADO DE PENDIENTES: el codigo de salida es el veredicto, como
 * en `ops:check-opening-balances`. Un comando que dice "algo va mal" sin decir
 * QUE es un comando que obliga a otra ronda de busqueda.
 *
 * Y EL COMANDO NO FINGE: comprueba lo que se puede comprobar desde el propio
 * servidor (los ficheros, la configuracion, la base, Redis) y de lo que solo
 * se puede saber desde fuera (el trabajador de la cola y el planificador
 * CORRIENDO) solo dice que estan CONFIGUREDADOS, nunca que estan vivos.
 */
beforeEach(function () {
    // El CIFRADOR se resuelve ANTES de tocar la clave: el cifrador ya
    // construido no vuelve a mirar la configuracion, y una clave vacia lo
    // haria fallar al construirlo.
    app('encrypter');

    // Un MANIFIESTO de verdad, en un sitio de verdad: el comando comprueba
    // que el fichero existe, no que el build sea el de este commit.
    $this->manifiesto = storage_path('framework/testing/manifiesto-de-despliegue.json');

    file_put_contents($this->manifiesto, '{"resources/app.js":{"file":"assets/app.js"}}');

    config(['deployment.manifest_path' => $this->manifiesto]);
});

afterEach(function () {
    if (is_file((string) $this->manifiesto)) {
        unlink((string) $this->manifiesto);
    }
});

/**
 * F3-23 — el comando NOMBRA lo que falta, y sale con codigo distinto de cero.
 *
 * REGLA que fija: *el veredicto del despliegue es el codigo de salida, y el
 * comando dice QUE falta*. Un despliegue sin manifiesto no renderiza, sin
 * clave no cifra las cookies, y con la URL de ejemplo el QR del comprobante
 * lleva a ninguna parte: las tres cosas se DICEN, con su nombre.
 */
test('test_el_comando_de_despliegue_nombra_lo_que_falta_y_sale_con_codigo_distinto_de_cero', function () {
    // 1. El manifiesto que no esta.
    config(['deployment.manifest_path' => storage_path('framework/testing/manifiesto-que-no-existe.json')]);

    // 2. Y la clave que no esta puesta: la de `.env.example` esta vacia.
    config(['app.key' => '']);

    // 3. Y la URL que sigue siendo la de ejemplo.
    config(['app.url' => 'http://localhost']);

    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->not->toBe(0)
        ->and($salida)->toContain('manifiesto')
        ->and($salida)->toContain('APP_KEY')
        ->and($salida)->toContain('APP_URL');
});

/**
 * F3-23 — con la instalacion completa, el comando sale con codigo cero.
 *
 * REGLA que fija: *el comando no falla por hablar de mas*. Con el manifiesto
 * puesto, la clave puesta, la URL de despliegue, PostgreSQL migrado, Redis
 * vivo, las extensiones cargadas y el almacenamiento escribible, no hay nada
 * que ECHAR: el codigo de salida es cero.
 */
test('test_el_comando_de_despliegue_pasa_con_una_instalacion_completa', function () {
    config([
        'app.url' => 'https://pos.ejemplo.test',
        'queue.default' => 'redis',
    ]);

    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->toBe(0, $salida);
});

/**
 * F3-23 — un interruptor ENCENDIDO se avisa, y no se falla.
 *
 * REGLA que fija: *los interruptores de modulo se documentan y se avisan, no
 * se cambian*. La emision fiscal encendida no es un despliegue roto: es una
 * decision que el cliente tiene que revisar. El comando lo dice y sale con
 * codigo cero, porque quien decide es la persona, no el script.
 */
test('test_el_comando_de_despliegue_avisa_de_los_interruptores_encendidos_y_no_falla', function () {
    config([
        'app.url' => 'https://pos.ejemplo.test',
        'fiscal.emission_enabled' => true,
    ]);

    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->toBe(0, $salida)
        ->and($salida)->toContain('FISCAL_EMISSION_ENABLED');
});

/**
 * F3-23 — el comando DICE como se arrancan, y NO AFIRMA que esten corriendo.
 *
 * REGLA que fija: *el comando no fingir saber lo que no sabe*. El trabajador de
 * la cola y el planificador son procesos APARTE del servidor web: el comando
 * puede comprobar que estan CONFIGUREDADOS (la cola es asincrona, el plan
 * tiene sus tareas), pero no puede saber si estan VIVOS. Lo que hace es
 * decir como se arrancan.
 */
test('test_el_comando_de_despliegue_no_afirma_que_el_trabajador_y_el_planificador_corren', function () {
    config(['app.url' => 'https://pos.ejemplo.test']);

    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->toBe(0, $salida)
        ->and($salida)->toContain('queue:work')
        ->and($salida)->toContain('schedule:run');
});

/**
 * F3-62-T — EL DESPLIEGUE AVISA SI LA TIENDA DE DEMOSTRACION ESTA ACTIVA.
 *
 * REGLA que fija: *una tienda de demostracion ACTIVA se avisa, y no se
 * bloquea*. Un dato de una instalacion real se avisa: quien decide es la
 * persona, no el script. Y el aviso dice QUE HAY QUE HACER, porque un aviso
 * sin remedio obliga a otra ronda de busqueda.
 *
 * Y POR QUE AVISA Y NO FALLA: la tienda de demostracion la siembran los
 * sembradores, asi que esta en la base recien sembrada (y en la de
 * demostracion, donde es la tienda donde se cobra). Fallar por su presencia
 * seria romper la instalacion de demostracion; avisar la deja en manos de
 * quien despliega.
 */
test('test_el_despliegue_avisa_si_la_tienda_de_demostracion_esta_activa', function () {
    config([
        'app.url' => 'https://pos.ejemplo.test',
        'queue.default' => 'redis',
    ]);

    // La tienda de demostracion, ACTIVA.
    DB::table('stores')->insert([
        'name' => 'Tienda de demostracion',
        'code_name' => BusinessStores::DEMO_CODE_NAME,
        'sort_order' => 0,
        'status' => true,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    // AVISA, y el codigo de salida NO cambia: avisa, no bloquea.
    expect($codigo)->toBe(0, $salida)
        ->and($salida)->toContain('AVISA')
        ->and($salida)->toContain('Tienda de demostracion')
        // Y el aviso dice QUE HAY QUE HACER.
        ->and($salida)->toContain('desactivarla');
});

/**
 * Y SI ESTA DESACTIVADA, NO HAY NADA QUE AVISAR.
 */
test('test_el_despliegue_no_avisa_si_la_tienda_de_demostracion_esta_desactivada', function () {
    config([
        'app.url' => 'https://pos.ejemplo.test',
        'queue.default' => 'redis',
    ]);

    DB::table('stores')->insert([
        'name' => 'Tienda de demostracion',
        'code_name' => BusinessStores::DEMO_CODE_NAME,
        'sort_order' => 0,
        'status' => false,
        'feedback_status' => 'ready',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->toBe(0, $salida)
        ->and($salida)->not->toContain('Tienda de demostracion');
});
