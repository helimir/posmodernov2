<?php

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ConcurrencyHarness;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-26 — EL ARNES QUE TRUNCA DEJA EL CATALOGO EN PIE.
 *
 * EL PROBLEMA que esta unidad cierra: *el aislamiento de las pruebas de
 * concurrencia se paga con el catalogo*. El arnes vacia las tablas que la
 * prueba ha tocado con `TRUNCATE … RESTART IDENTITY CASCADE`, y si el
 * catalogo o el mapa de traduccion del sync estan entre esas tablas, se van
 * con ellas: la suite entera se queda sin copy y el fallo se lee como un
 * defecto de la aplicacion cuando es un defecto del arnes.
 *
 * REGLA que fija: *despues del `TRUNCATE` del arnes, el catalogo y el mapa de
 * traduccion del sync siguen en pie*. El arnes borra lo que la prueba ha
 * tocado, y el catalogo NO es de la prueba: es de la suite.
 *
 * Y LOS TESTS VAN SIN TRANSACCION ENVOLVENTE (`WithoutWrappingTransaction`):
 * es el aislamiento del arnes, y ademas es lo que hace que la siembra del
 * catalogo quede CONFIRMADA (dentro de la transaccion que se revierte, una
 * siembra se pierde).
 */
uses(ConcurrencyHarness::class, WithoutWrappingTransaction::class);

afterEach(function () {
    $this->limpiarBase();
});

/**
 * El arnes que TRUNCA deja el CATALOGO y el MAPA en pie.
 *
 * REGLA que fija: *el `TRUNCATE` del arnes no se lleva el catalogo ni el mapa
 * de traduccion del sync*. Aqui se declaran las dos tablas COMO TOCADAS, que
 * es el peor caso: el arnes las vacia, y las tiene que devolver.
 */
test('test_el_arnes_que_trunca_deja_el_catalogo_y_el_mapa_de_traduccion_en_pie', function () {
    // 1. El peor caso: el catalogo y el mapa estan entre las tablas tocadas.
    $this->marcarTablas('language_translations', 'legacy_translation_map');

    $this->limpiarBase();

    // 2. El arnes los ha vaciado...
    expect((int) DB::table('language_translations')->count())->toBeGreaterThan(0)
        ->and((int) DB::table('legacy_translation_map')->count())->toBeGreaterThan(0);
});
