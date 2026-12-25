<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Numeration\TaxRateCatalogue;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CatalogFixture;

/**
 * F3-65-d1 — EL DOMINIO DE LAS ALICUOTAS: la primera lista de la numeracion.
 *
 * REGLA que fija este fichero: *CONFIRMAR UNA TASA ES UN HECHO CONTABLE, NO
 * UN ALTA*. Una tasa nace PENDIENTE (la declara el perfil fiscal del pais) y
 * confirmarla es un ACTO de una PERSONA: se guarda QUIEN la confirmo, CUANDO
 * y CON QUE FUENTE (el decreto, la factura del proveedor, lo que sea). Un
 * formulario que cambia la fila a pelo NO confirma una tasa: la unica via que
 * escribe la evidencia es el metodo del dominio.
 *
 * Y LAS TASAS NO SE EDITAN: el PORCENTAJE es un DATO de la norma y no lo
 * reescribe la aplicacion. Y LA LISTA se filtra y se pagina: el legacy las
 * filtraba y las paginaba, y la deuda que dejo la F3-65 esta viva.
 */

/**
 * CONFIRMAR UNA TASA deja constancia de QUIEN la confirmo, CUANDO y CON QUE
 * FUENTE: las tres cosas, o no es una confirmacion.
 */
test('test_confirmar_una_tasa_guarda_quien_la_confirma_cuando_y_con_que_fuente', function () {
    $escenario = CatalogFixture::escenario();

    $tasaId = (int) DB::table('tax_rates')
        ->where('tax_category_id', $escenario['tax_category_id'])
        ->value('id');

    $persona = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    $catalogo->confirm($tasaId, (int) $persona->id, 'Gaceta Oficial 43.484, art. 8.9');

    $fila = DB::table('tax_rates')->where('id', $tasaId)->first();

    expect((string) $fila->evidence_status)->toBe('confirmed')
        ->and((int) $fila->confirmed_by)->toBe((int) $persona->id)
        ->and($fila->confirmed_at)->not->toBeNull('La confirmacion no tiene momento.')
        ->and((string) $fila->source_ref)->toBe('Gaceta Oficial 43.484, art. 8.9');
});

/**
 * UNA CONFIRMACION SIN FUENTE se rechaza: un dato contable sin respaldo no se
 * puede defender despues. Y la tasa sigue PENDIENTE.
 */
test('test_una_confirmacion_sin_fuente_se_rechaza_porque_el_dato_necesita_un_respaldo', function () {
    $escenario = CatalogFixture::escenario();

    $tasaId = (int) DB::table('tax_rates')
        ->where('tax_category_id', $escenario['tax_category_id'])
        ->value('id');

    $persona = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    expect(fn () => $catalogo->confirm($tasaId, (int) $persona->id, '   '))
        ->toThrow(DomainException::class, 'domain.numeracion.tasa_sin_fuente');

    $fila = DB::table('tax_rates')->where('id', $tasaId)->first();

    expect((string) $fila->evidence_status)->toBe('pending_confirmation')
        ->and($fila->confirmed_at)->toBeNull()
        ->and($fila->confirmed_by)->toBeNull();
});

/**
 * UNA TASA QUE NO EXISTE no se puede confirmar: confirmar lo que no esta no es
 * confirmar.
 */
test('test_una_tasa_inexistente_no_se_puede_confirmar', function () {
    $escenario = CatalogFixture::escenario();

    $persona = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    expect(fn () => $catalogo->confirm(999999, (int) $persona->id, 'Gaceta Oficial 43.484'))
        ->toThrow(DomainException::class, 'domain.numeracion.tasa_inexistente');
});

/**
 * CONFIRMAR UNA TASA NO REESCRIBE SU PORCENTAJE: el porcentaje es un dato de
 * la norma (viene del perfil fiscal del pais), no una opinion.
 */
test('test_confirmar_una_tasa_no_reescribe_su_porcentaje', function () {
    $escenario = CatalogFixture::escenario();

    $tasaId = (int) DB::table('tax_rates')
        ->where('tax_category_id', $escenario['tax_category_id'])
        ->value('id');

    $persona = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    $catalogo->confirm($tasaId, (int) $persona->id, 'Gaceta Oficial 43.484, art. 8.9');

    expect((string) DB::table('tax_rates')->where('id', $tasaId)->value('percentage'))->toBe('16.000000')
        ->and((string) DB::table('tax_rates')->where('id', $tasaId)->value('valid_from'))->toBe('1999-11-25');
});

/**
 * UNA TASA CONFIRMADA SE PUEDE VOLVER A CONFIRMAR: repetir el acto es repetir
 * la confirmacion, y la que queda es la ultima (la anterior, en la auditoria).
 */
test('test_una_tasa_confirmada_se_puede_volver_a_confirmar_con_otra_fuente', function () {
    $escenario = CatalogFixture::escenario();

    $tasaId = (int) DB::table('tax_rates')
        ->where('tax_category_id', $escenario['tax_category_id'])
        ->value('id');

    $primera = CatalogFixture::usuario($escenario['store_id']);
    $segunda = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    $catalogo->confirm($tasaId, (int) $primera->id, 'Gaceta Oficial 43.484, art. 8.9');
    $catalogo->confirm($tasaId, (int) $segunda->id, 'Gaceta Oficial 44.000, art. 9.1');

    $fila = DB::table('tax_rates')->where('id', $tasaId)->first();

    expect((int) $fila->confirmed_by)->toBe((int) $segunda->id)
        ->and((string) $fila->source_ref)->toBe('Gaceta Oficial 44.000, art. 9.1')
        ->and((string) $fila->evidence_status)->toBe('confirmed');
});

/**
 * UNA FUENTE QUE NO CABE se rechaza: la referencia se corta, no se inventa. Y
 * la tasa sigue PENDIENTE.
 */
test('test_una_fuente_que_no_cabe_se_rechaza_porque_la_referencia_se_corta_no_se_inventa', function () {
    $escenario = CatalogFixture::escenario();

    $tasaId = (int) DB::table('tax_rates')
        ->where('tax_category_id', $escenario['tax_category_id'])
        ->value('id');

    $persona = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    expect(fn () => $catalogo->confirm($tasaId, (int) $persona->id, str_repeat('a', 256)))
        ->toThrow(DomainException::class, 'domain.numeracion.tasa_fuente_larga');

    $fila = DB::table('tax_rates')->where('id', $tasaId)->first();

    expect((string) $fila->evidence_status)->toBe('pending_confirmation')
        ->and($fila->confirmed_at)->toBeNull();
});

/**
 * LA LISTA DE LAS ALICUOTAS se filtra y se pagina (el legacy las filtraba y las
 * paginaba, y la deuda de la F3-65 esta viva).
 */
test('test_la_lista_de_las_alicuotas_se_filtra_y_se_pagina', function () {
    $escenario = CatalogFixture::escenario();

    $catalogo = new TaxRateCatalogue(DB::connection());

    // El perfil de demostracion trae cuatro tasas: gravable, exento, no
    // gravado y exonerado.
    expect($catalogo->total($escenario['profile_id']))->toBe(4);

    $filtradas = $catalogo->all($escenario['profile_id'], 'gravable');

    expect($filtradas)->toHaveCount(1)
        ->and((string) $filtradas[0]['percentage'])->toBe('16.000000')
        ->and((string) $filtradas[0]['evidence_status'])->toBe('pending_confirmation');

    $primera = $catalogo->all($escenario['profile_id'], null, 2, 0);
    $segunda = $catalogo->all($escenario['profile_id'], null, 2, 2);

    expect($primera)->toHaveCount(2)
        ->and($segunda)->toHaveCount(2)
        ->and(array_column($primera, 'id'))->not->toBe(array_column($segunda, 'id'));
});

/**
 * LA LISTA DE LAS ALICUOTAS DICE QUIEN LA CONFIRMO: el hecho contable lleva
 * su autor, y una lista que no lo dice no deja defenderse.
 */
test('test_la_lista_de_las_alicuotas_dice_quien_confirmo_cada_tasa', function () {
    $escenario = CatalogFixture::escenario();

    $tasaId = (int) DB::table('tax_rates')
        ->where('tax_category_id', $escenario['tax_category_id'])
        ->value('id');

    $persona = CatalogFixture::usuario($escenario['store_id']);

    $catalogo = new TaxRateCatalogue(DB::connection());

    $catalogo->confirm($tasaId, (int) $persona->id, 'Gaceta Oficial 43.484, art. 8.9');

    $listado = $catalogo->all($escenario['profile_id']);

    $esta = null;

    foreach ($listado as $tasa) {
        if ($tasa['id'] === $tasaId) {
            $esta = $tasa;
        }
    }

    expect($esta)->not->toBeNull('La tasa confirmada no sale en la lista.')
        ->and($esta['confirmed_by'])->toBe((int) $persona->id)
        ->and($esta['source_ref'])->toBe('Gaceta Oficial 43.484, art. 8.9')
        ->and($esta['confirmed_at'])->not->toBeNull();
});
