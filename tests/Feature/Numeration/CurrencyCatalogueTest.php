<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Numeration\CurrencyCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\CatalogFixture;

/**
 * F3-65-d3 — EL DOMINIO DE LAS MONEDAS: la tercera lista de la numeracion.
 *
 * REGLA que fija este fichero: *LAS MONEDAS DEL PAIS SON DE LECTURA*. La
 * moneda de un negocio la trae su PAIS (`countries.default_currency_id`) y su
 * PERFIL FISCAL (`fiscal_profiles.default_currency_id`), y NUNCA sale de un
 * formulario: el codigo del pais es un dato, no una constante.
 *
 * Y LO QUE SE PUEDE AÑADIR SON FILAS NUEVAS: las monedas DE MAS, para las que
 * el pais no trae. Su CODIGO es su clave natural (el codigo ISO 4217: tres
 * letras), asi que no se repite.
 *
 * Y UNA MONEDA ES UN HECHO: los precios ya escritos la usan, y por eso no se
 * borra, no se desactiva y no se reescribe. Una moneda no tiene estado (a
 * diferencia de un maestro, que se apaga).
 */
test('test_las_monedas_del_pais_son_de_lectura_y_las_de_mas_no_lo_son', function () {
    $escenario = CatalogFixture::escenario();

    $catalogo = new CurrencyCatalogue(DB::connection());

    $listado = $catalogo->forStore($escenario['store_id']);

    // La MONEDA DEL PAIS de la tienda: la que el pais trae.
    $codigoDelPais = DB::table('countries')
        ->join('currencies', 'countries.default_currency_id', '=', 'currencies.id')
        ->where('countries.id', DB::table('stores')->where('id', $escenario['store_id'])->value('country_id'))
        ->value('currencies.code');

    $delPais = collect($listado)->firstWhere('code', $codigoDelPais);

    expect($delPais)->not->toBeNull('La moneda del pais no sale en la lista.')
        ->and($delPais['is_country'])->toBeTrue('La moneda del pais es de lectura.')
        ->and($listado[0]['code'])->toBe($codigoDelPais, 'La moneda del pais es la primera que se lee.');

    // Y las DE MAS: las que el pais NO trae, y que el negocio puede añadir.
    $deMas = collect($listado)->firstWhere('is_country', false);

    expect($deMas)->not->toBeNull('La lista no trae ninguna moneda de mas: la lista es solo del pais.')
        ->and($deMas['code'])->toBeString()
        ->and($deMas['decimals'])->toBeGreaterThanOrEqual(0)
        ->and($deMas['name'])->toBeString();
});

/**
 * LA MONEDA DE UNA TIENDA sale del PAIS y de su PERFIL FISCAL: las dos son de
 * LECTURA, y las dos se MARKAN. Y una moneda que no es de ningun pais NO es
 * de lectura: es una moneda de mas, y las de mas las trae el negocio.
 */
test('test_la_moneda_de_una_tienda_sale_del_pais_y_de_su_perfil_fiscal_y_nunca_de_un_formulario', function () {
    $escenario = CatalogFixture::escenario();

    $catalogo = new CurrencyCatalogue(DB::connection());

    // Una moneda que NO es la del pais: la del regimen que declara la tienda.
    $idMoneda = $catalogo->create('USD', 'Dolar estadounidense', 2, '$');

    DB::table('fiscal_profiles')->where('id', $escenario['profile_id'])->update([
        'default_currency_id' => $idMoneda,
    ]);

    DB::table('stores')->where('id', $escenario['store_id'])->update([
        'fiscal_profile_id' => $escenario['profile_id'],
    ]);

    $delPerfil = collect($catalogo->forStore($escenario['store_id']))->firstWhere('code', 'USD');

    expect($delPerfil)->not->toBeNull()
        ->and($delPerfil['is_country'])->toBeTrue('La moneda del perfil fiscal declarado tambien es de lectura.');

    // Y SIN perfil declarado, la misma moneda es una moneda de mas: la marca
    // sale del pais y del perfil, no de la simple existencia de la fila.
    DB::table('stores')->where('id', $escenario['store_id'])->update(['fiscal_profile_id' => null]);

    $sinPerfil = collect($catalogo->forStore($escenario['store_id']))->firstWhere('code', 'USD');

    expect($sinPerfil)->not->toBeNull()
        ->and($sinPerfil['is_country'])->toBeFalse('Una moneda que no es de ningun pais no es de lectura.');
});

/**
 * UNA MONEDA DE MAS se anade con su CODIGO como clave natural: el codigo, el
 * nombre, los decimales y el simbolo.
 */
test('test_una_moneda_de_mas_se_ana_con_su_codigo_como_clave_natural', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    $id = $catalogo->create('USD', 'Dolar estadounidense', 2, '$');

    $fila = DB::table('currencies')->where('id', $id)->first();

    expect($id)->toBeGreaterThan(0)
        ->and((string) $fila->code)->toBe('USD')
        ->and((string) $fila->name)->toBe('Dolar estadounidense')
        ->and((int) $fila->decimals)->toBe(2)
        ->and((string) $fila->symbol)->toBe('$');
});

/**
 * EL CODIGO de una moneda NO se repite: es su clave natural. Y el codigo se
 * NORMALIZA (mayusculas): el codigo es tambien la clave por la que se busca
 * la moneda, y una moneda escrita en minusculas seria invisible.
 */
test('test_el_codigo_de_una_moneda_no_se_repite_pues_es_su_clave_natural', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    $catalogo->create('USD', 'Dolar estadounidense', 2, '$');

    expect(fn () => $catalogo->create('USD', 'Otra vez', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_duplicado');

    expect(fn () => $catalogo->create('usd', 'En minusculas', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_duplicado');

    expect(DB::table('currencies')->where('code', 'USD')->count())->toBe(1);
});

/**
 * UNA MONEDA SIN CODIGO no es una moneda: el codigo es su clave natural. Y un
 * codigo que no es el de una moneda (tres letras) se rechaza: la columna es
 * `string(3)` y el codigo de una moneda es el ISO 4217.
 */
test('test_una_moneda_sin_codigo_o_con_un_codigo_que_no_es_el_de_una_moneda_se_rechaza', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    expect(fn () => $catalogo->create('   ', 'Sin codigo', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_vacio');

    expect(fn () => $catalogo->create('US', 'Corto', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_invalido');

    expect(fn () => $catalogo->create('USDD', 'Largo', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_invalido');

    expect(fn () => $catalogo->create('U$D', 'Con simbolo', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_codigo_invalido');

    expect(DB::table('currencies')->whereIn('code', ['US', 'USDD', 'U$D'])->count())->toBe(0);
});

/**
 * UNA MONEDA SIN NOMBRE no se distingue de otra: el nombre es lo que ve la
 * persona. Y un nombre que no cabe en su columna se corta, no se inventa.
 */
test('test_una_moneda_sin_nombre_se_rechaza', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    expect(fn () => $catalogo->create('AAA', '   ', 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_nombre_vacio');

    expect(fn () => $catalogo->create('BBB', str_repeat('a', 51), 2))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_nombre_largo');

    expect(DB::table('currencies')->whereIn('code', ['AAA', 'BBB'])->count())->toBe(0);
});

/**
 * LOS DECIMALES de una moneda no pasan de la ESCALA DEL DINERO: los importes
 * se guardan con cuatro decimales, y una moneda con mas escala redondea lo
 * ya escrito. Y CERO decimales si vale: hay monedas sin centavos.
 */
test('test_los_decimales_de_una_moneda_no_pueden_pasar_de_la_escala_del_dinero', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    expect(fn () => $catalogo->create('CCC', 'Cinco', 5))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_decimales_fuera_de_rango');

    expect(fn () => $catalogo->create('DDD', 'Negativos', -1))
        ->toThrow(DomainException::class, 'domain.numeracion.moneda_decimales_fuera_de_rango');

    $id = $catalogo->create('EEE', 'Sin centavos', 0);

    expect((int) DB::table('currencies')->where('id', $id)->value('decimals'))->toBe(0)
        ->and(DB::table('currencies')->whereIn('code', ['CCC', 'DDD'])->count())->toBe(0);
});

/**
 * UNA MONEDA ES UN HECHO: no se borra, no se desactiva y no se reescribe. Los
 * precios ya escritos la usan, y una moneda no tiene estado (a diferencia de
 * un maestro, que se apaga). Y AÑADIR no borra nada.
 */
test('test_una_moneda_es_un_hecho_no_se_borra_ni_se_desactiva_ni_se_reescribe', function () {
    $catalogo = new CurrencyCatalogue(DB::connection());

    expect(method_exists($catalogo, 'delete'))->toBeFalse('Una moneda se puede borrar: los precios escritos la usan.')
        ->and(method_exists($catalogo, 'destroy'))->toBeFalse()
        ->and(method_exists($catalogo, 'remove'))->toBeFalse()
        ->and(method_exists($catalogo, 'deactivate'))->toBeFalse('Una moneda se puede desactivar: no tiene estado.')
        ->and(method_exists($catalogo, 'disable'))->toBeFalse()
        ->and(method_exists($catalogo, 'update'))->toBeFalse('Una moneda se puede reescribir: los precios escritos la usan.')
        ->and(method_exists($catalogo, 'rename'))->toBeFalse();

    // Y la TABLA no tiene estado: el esquema lo dice antes que el codigo.
    expect(Schema::hasColumn('currencies', 'is_active'))->toBeFalse('La tabla de las monedas tiene estado: una moneda no se apaga.');

    // Y AÑADIR no borra nada.
    $antes = DB::table('currencies')->count();

    $catalogo->create('FFF', 'Se queda', 2);

    expect(DB::table('currencies')->count())->toBe($antes + 1)
        ->and(DB::table('currencies')->where('code', 'FFF')->count())->toBe(1);
});
