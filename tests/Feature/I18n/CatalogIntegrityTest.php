<?php

use App\Support\I18n\CatalogIntegrity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * F3-27 — el CATALOGO de la base es el del CODIGO, y la comprobacion NOMBRA
 * lo que falta.
 *
 * EL PROBLEMA que esta unidad cierra: *el E2E se preparaba mirando el cajero,
 * el efectivo y el numero de cajas, y daba el catalogo por bueno*. Con eso, un
 * E2E cuya base tiene un catalogo VIEJO pasaba la preparacion y se caia
 * despues, en un error que no decia nada: "el catalogo no tiene la clave
 * 'pos.register.notice'". Un nombre de clave y nada mas: ni que faltaba, ni
 * donde, ni como se arreglaba.
 *
 * Y LA F3-25 lo dejo escrito: *"EL E2E NO SABE SI EL CATALOGO DE SU BASE ES EL
 * DEL CODIGO"*. La particion por areas empeoro el asunto: la prop compartida
 * lleva solo el `common.*`, y el resto viaja por areas, en recursos aparte. Un
 * E2E que busca el copy en la prop compartida ya no lo encuentra, y el fallo
 * se lee como un fallo del CATALOGO cuando lo que falta es la VIA.
 *
 * LAS REGLAS que fija este fichero:
 *
 *  - la base SOLO da el catalogo por lista si tiene el catalogo del CODIGO: el
 *    catalogo del codigo es el que DECLARA el sembrador, y la base tiene que
 *    resolverlo;
 *  - y cuando no lo tiene, la comprobacion NOMBRA la clave que falta Y SU
 *    AREA: un nombre y un area, que es lo que el E2E necesita para decir que
 *    falta y como se arregla.
 */
beforeEach(function () {
    Cache::flush();

    config([
        'app.locale' => 'es',
        'i18n.fallback_locale' => 'en',
    ]);
});

/**
 * La base da el catalogo por LISTA cuando tiene el catalogo del CODIGO.
 *
 * REGLA que fija: *el catalogo de la base es el del codigo*. El codigo declara
 * sus claves en el sembrador, y la base las resuelve: si la base esta al dia,
 * no falta ninguna.
 */
test('test_la_base_solo_da_el_catalogo_por_lista_si_tiene_el_catalogo_del_codigo', function () {
    $integridad = app(CatalogIntegrity::class);

    expect($integridad->missingKeys('es'))->toBe([])
        ->and($integridad->isComplete('es'))->toBeTrue();
});

/**
 * Cuando la base NO tiene el catalogo del codigo, la comprobacion NOMBRA la
 * clave que falta y su area.
 *
 * REGLA que fija: *la comprobacion DICE que falta*. Un fallo generico ("el
 * catalogo no tiene la clave") es un fallo que no se puede arreglar: no dice
 * si falta la clave, el area, o el idioma. Y sin el nombre de la clave no hay
 * forma de saber que la base esta atrasada.
 */
test('test_la_verificacion_del_catalogo_nombra_la_clave_que_falta_y_su_area', function () {
    // 1. Se borra UNA clave del catalogo de la base: la del aviso del
    //    mostrador, que es la que el E2E lee.
    DB::table('language_translations')->where('lang_key', 'pos.register.not_opened_notice')->delete();

    Cache::flush();

    // 2. Y la comprobacion la NOMBRA, con su area.
    $integridad = app(CatalogIntegrity::class);

    $faltan = $integridad->missingKeys('es');

    expect($faltan)->toHaveCount(1)
        ->and($faltan[0]['key'])->toBe('pos.register.not_opened_notice')
        ->and($faltan[0]['area'])->toBe('pos')
        ->and($integridad->isComplete('es'))->toBeFalse();
});

/**
 * Y el area de una clave es su PREFIJO: el area que el E2E pide por el
 * recurso es el de la clave.
 *
 * REGLA que fija: *el area de una clave es su prefijo*. No es un esquema
 * nuevo: es el que ya usa el motor, y el E2E tiene que pedir el area con el
 * MISMO nombre que pide el navegador.
 */
test('test_el_area_de_la_clave_que_falta_es_su_prefijo', function () {
    $integridad = app(CatalogIntegrity::class);

    DB::table('language_translations')->where('lang_key', 'pos.cobro.caja_no_abierta')->delete();

    Cache::flush();

    $faltan = $integridad->missingKeys('es');

    expect($faltan)->toHaveCount(1)
        ->and($faltan[0]['area'])->toBe('pos');
});
