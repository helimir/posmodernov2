<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * F3-32 — D4: la instalacion AVISA si su catalogo NO es el del codigo.
 *
 * EL PROBLEMA que esta unidad cierra: *una instalacion real con el catalogo
 * atrasado no se enteraba*. El E2E si lo comprueba (desde la F3-27, con
 * `CatalogIntegrity`), pero el E2E es una puerta de la CI: el que instala el
 * sistema en la tienda del cliente no pasa por el E2E. Y el comando que se
 * ejecuta ANTES de encender el servicio (`ops:check-deployment`) no miraba el
 * catalogo: decia "el despliegue esta listo" con el copy del codigo ausente de
 * la base.
 *
 * Y LO QUE PASA SI NO SE AVISA: la pantalla pinta las CLAVES en crudo
 * (`pos.cart.title` en vez de "Carrito"), y el copy se ve. Un despliegue que
 * no se puede usar es un despliegue que no esta listo, aunque todo lo demas
 * este en su sitio.
 *
 * LAS REGLAS que fija este fichero:
 *
 *  - el despliegue comprueba el CATALOGO, con el MISMO criterio que el E2E: el
 *    catalogo del CODIGO (el que declara el sembrador) contra el de la BASE
 *    (el que resuelve el motor). Lo que falta se DICE CON SU NOMBRE y su
 *    AREA: un "el catalogo esta atrasado" sin nombres no dice nada;
 *  - y con el catalogo al dia, el comando sigue pasando: el catalogo no es un
 *    fallo del despliegue, es una precondicion mas.
 */
beforeEach(function () {
    // El CIFRADOR se resuelve ANTES de tocar la clave: el cifrador ya
    // construido no vuelve a mirar la configuracion, y una clave vacia lo
    // haria fallar al construirlo.
    app('encrypter');

    // Un MANIFIESTO de verdad, en un sitio de verdad: el comando comprueba
    // que el fichero existe, no que el build sea el de este commit.
    $this->manifiesto = storage_path('framework/testing/manifiesto-del-catalogo.json');

    file_put_contents($this->manifiesto, '{"resources/app.js":{"file":"assets/app.js"}}');

    config([
        'deployment.manifest_path' => $this->manifiesto,
        'app.url' => 'https://pos.ejemplo.test',
        'queue.default' => 'redis',
    ]);
});

afterEach(function () {
    if (is_file((string) $this->manifiesto)) {
        unlink((string) $this->manifiesto);
    }
});

/**
 * La instalacion AVISA si su catalogo NO es el del codigo, y NOMBRA la clave
 * que falta y su area.
 *
 * REGLA que fija: *el despliegue comprueba el catalogo y dice que falta*. Con
 * el mismo criterio que el E2E: el catalogo del CODIGO contra el de la BASE.
 *
 * Y POR QUE EL NOMBRE Y EL AREA: un "el catalogo esta atrasado" sin nombres
 * obliga a otra ronda de busqueda. Con el nombre de la clave y su area, el
 * que esta instalando sabe que sembrar y que area se esta mostrando en crudo.
 */
test('test_el_despliegue_avisa_si_el_catalogo_de_la_base_no_es_el_del_codigo', function () {
    // 1. La base con el catalogo ATRASADO: se borra UNA clave (la del aviso
    //    del mostrador, que es la que el E2E lee).
    DB::table('language_translations')->where('lang_key', 'pos.register.not_opened_notice')->delete();

    Cache::flush();

    // 2. Y el comando dice que falta, con el NOMBRE de la clave y su AREA.
    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->not->toBe(0)
        ->and($salida)->toContain('pos.register.not_opened_notice')
        ->and($salida)->toContain("area 'pos'");
});

/**
 * Y con el catalogo AL DIA, el despliegue sigue pasando.
 *
 * REGLA que fija: *el catalogo es una precondicion mas, no un fallo*. Con el
 * catalogo del codigo en la base, el comando sale con codigo cero: el
 * despliegue esta listo y el copy esta.
 */
test('test_el_despliegue_pasa_con_el_catalogo_al_dia', function () {
    $codigo = Artisan::call('ops:check-deployment');

    $salida = Artisan::output();

    expect($codigo)->toBe(0, $salida)
        ->and($salida)->toContain('catalogo');
});
