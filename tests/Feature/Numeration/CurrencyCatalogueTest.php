<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Numeration\CurrencyCatalogue;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-65-d3 — LAS MONEDAS: la del pais se lee, las de mas se anaden, y ninguna
 * se borra.
 *
 * Reglas que fija:
 *
 *  - LA MONEDA DEL PAIS ES DE LECTURA: viene del pais (M01) y es DATO, no
 *    codigo. La moneda de una tienda sale del pais y de su perfil fiscal, y
 *    **nunca de un formulario**.
 *  - LAS MONEDAS DE MAS SI SE ANADEN, con su codigo como clave natural (ISO
 *    4217: tres letras).
 *  - Y UNA MONEDA NO SE BORRA NI SE DESACTIVA: no tiene estado (los precios ya
 *    escritos la usan como un hecho).
 */
test('test_las_monedas_del_pais_se_listan_de_lectura_y_las_de_mas_tambien', function () {
    $escenario = PosFixture::escenario();

    $pais = DB::table('stores')->where('id', $escenario['store_id'])->value('country_id');

    $catalogo = new CurrencyCatalogue(DB::connection());

    $lista = $catalogo->list((int) $pais);

    $delPais = collect($lista['monedas'])->firstWhere('de_pais', true);

    expect($delPais)->not->toBeNull()
        ->and((string) $delPais['code'])->toBe((string) DB::table('countries')->where('id', $pais)->value('default_currency_id') === ''
            ? (string) DB::table('currencies')->where('id', DB::table('countries')->where('id', $pais)->value('default_currency_id'))->value('id')
            : (string) DB::table('currencies')->where('id', DB::table('countries')->where('id', $pais)->value('default_currency_id'))->value('code'))
        // Y LA LISTA DICE CUANTAS HAY DE CADA COSA.
        ->and($lista['resumen']['del_pais'])->toBe(1)
        ->and($lista['resumen']['de_mas'])->toBeGreaterThanOrEqual(0);
});

test('test_una_moneda_de_mas_se_anade_con_su_codigo_natural', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    $moneda = $catalogo->create('EUR', 'Euro', 2, '€', 'before', '.', ',');

    expect((string) $moneda['code'])->toBe('EUR')
        ->and((int) $moneda['decimals'])->toBe(2)
        ->and(DB::table('currencies')->where('code', 'EUR')->count())->toBe(1);
});

test('test_el_codigo_de_la_moneda_es_de_tres_letras_y_el_repetido_no_se_anade', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    // UN CODIGO QUE NO ES DE TRES LETRAS no es un codigo de moneda.
    expect(fn () => $catalogo->create('EURO', 'Euro de mas'))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_invalido');

    expect(fn () => $catalogo->create('  ', 'Sin codigo'))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_vacio');

    // Y EL CODIGO ES SU CLAVE NATURAL: no se repite.
    $catalogo->create('GBP', 'Libra');

    expect(fn () => $catalogo->create('GBP', 'Libra otra vez'))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_duplicado');
});

test('test_una_moneda_sin_nombre_o_con_los_decimales_fuera_de_rango_no_se_anade', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    expect(fn () => $catalogo->create('CHF', '  '))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_nombre_vacio');

    expect(fn () => $catalogo->create('JPY', 'Yen', 9))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_decimales_invalidas');
});

test('test_una_moneda_no_se_borra_ni_se_desactiva', function () {
    $metodos = get_class_methods(CurrencyCatalogue::class);

    sort($metodos);

    // LAS MONEDAS NO TIENEN ESTADO: no hay forma de apagarlas ni de
    // borrarlas, y por eso no se ofrece ninguna.
    expect($metodos)->toBe(['__construct', 'create', 'list'])
        ->and(DB::table('currencies')->where('code', 'EUR')->count())->toBe(0);
});
