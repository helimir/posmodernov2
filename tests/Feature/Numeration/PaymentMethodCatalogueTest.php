<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Numeration\PaymentMethodCatalogue;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CatalogFixture;

/**
 * F3-65-d2 — EL DOMINIO DE LAS FORMAS DE PAGO: la segunda lista de la
 * numeracion.
 *
 * REGLA que fija este fichero: *el MAESTRO es GLOBAL y el ESTADO es POR
 * TIENDA*. El maestro (`payment_methods`: el codigo, el nombre y el TIPO) lo
 * comparten todas las tiendas, y por eso NO tiene estado propio: lo que se
 * apaga y se enciende es el vinculo por tienda (`payment_method_stores.status`),
 * que es el unico estado que se lee hoy (lo lee la caja).
 *
 * Y NO SE BORRA NADA (ADR-0004): apagar es la operacion. Un medio de pago que
 * se usa es un HECHO: lo apaga en la tienda que deja de ofrecerlo, y la fila
 * (y su historia) se quedan.
 */

/**
 * EL MAESTRO DEL MEDIO DE PAGO es GLOBAL y el ESTADO es POR TIENDA: el estado
 * lo lleva el vinculo, no el maestro.
 */
test('test_el_maestro_del_medio_de_pago_es_global_y_el_estado_es_por_tienda', function () {
    $escenario = CatalogFixture::escenario();

    $otraTienda = CatalogFixture::tienda('Tienda del norte', 'NORTE');

    $catalogo = new PaymentMethodCatalogue(DB::connection());

    $id = $catalogo->create('TARJETA', 'Tarjeta', PaymentMethodCatalogue::TIPO_TARJETA);

    expect(DB::table('payment_methods')->where('id', $id)->count())->toBe(1);

    $catalogo->enableIn($id, $escenario['store_id']);

    expect(collect($catalogo->inStore($escenario['store_id']))->firstWhere('id', $id)['status'])->toBe('active')
        ->and(collect($catalogo->inStore((int) $otraTienda->id))->firstWhere('id', $id)['status'])->toBe('inactive')
        ->and((string) DB::table('payment_methods')->where('id', $id)->value('type'))->toBe('card')
        ->and(DB::table('payment_method_stores')->where('payment_method_id', $id)->count())->toBe(1);
});

/**
 * APAGAR UN MEDIO DE PAGO en una tienda no lo apaga en las demas: el estado
 * es de la tienda. Y NO SE BORRA NADA (ADR-0004).
 */
test('test_apagar_un_medio_de_pago_en_una_tienda_no_lo_apaga_en_las_demas', function () {
    $escenario = CatalogFixture::escenario();

    $otraTienda = CatalogFixture::tienda('Tienda del norte', 'NORTE');

    $catalogo = new PaymentMethodCatalogue(DB::connection());

    $id = $catalogo->create('EFECTIVO-NORTE', 'Efectivo norte', PaymentMethodCatalogue::TIPO_EFECTIVO);

    $catalogo->enableIn($id, $escenario['store_id']);
    $catalogo->enableIn($id, (int) $otraTienda->id);

    $catalogo->disableIn($id, $escenario['store_id']);

    expect(collect($catalogo->inStore($escenario['store_id']))->firstWhere('id', $id)['status'])->toBe('inactive')
        ->and(collect($catalogo->inStore((int) $otraTienda->id))->firstWhere('id', $id)['status'])->toBe('active')
        ->and(DB::table('payment_methods')->where('id', $id)->count())->toBe(1)
        ->and(DB::table('payment_method_stores')->where('payment_method_id', $id)->count())->toBe(2);
});

/**
 * EL CODIGO del medio de pago es su clave natural y su TIPO es uno de los
 * declarados: el tipo dice si un pago es un COBRO o una DEUDA.
 */
test('test_el_codigo_del_medio_de_pago_no_se_repite_y_su_tipo_es_uno_de_los_declarados', function () {
    $catalogo = new PaymentMethodCatalogue(DB::connection());

    $catalogo->create('TARJETA', 'Tarjeta', PaymentMethodCatalogue::TIPO_TARJETA);

    expect(fn () => $catalogo->create('tarjeta', 'Otra vez', PaymentMethodCatalogue::TIPO_TARJETA))
        ->toThrow(DomainException::class, 'domain.numeracion.medio_pago_codigo_duplicado');

    expect(DB::table('payment_methods')->where('code', 'TARJETA')->count())->toBe(1);

    expect(fn () => $catalogo->create('BITCOIN', 'Bitcoin', 'bitcoin'))
        ->toThrow(DomainException::class, 'domain.numeracion.medio_pago_tipo_desconocido');
});

/**
 * UN MEDIO DE PAGO SIN CODIGO no es un medio de pago: el codigo es su clave
 * natural, y sin clave natural no hay maestro.
 */
test('test_un_medio_de_pago_sin_codigo_o_sin_nombre_se_rechaza', function () {
    $catalogo = new PaymentMethodCatalogue(DB::connection());

    expect(fn () => $catalogo->create('  ', 'Sin codigo', PaymentMethodCatalogue::TIPO_EFECTIVO))
        ->toThrow(DomainException::class, 'domain.numeracion.medio_pago_codigo_vacio');

    expect(fn () => $catalogo->create('TRANSFERENCIA', '  ', PaymentMethodCatalogue::TIPO_TRANSFERENCIA))
        ->toThrow(DomainException::class, 'domain.numeracion.medio_pago_nombre_vacio');

    expect(DB::table('payment_methods')->where('code', 'TRANSFERENCIA')->count())->toBe(0);
});

/**
 * UN MEDIO DE PAGO QUE NO EXISTE no se puede encender ni apagar: encender lo
 * que no esta no es encender.
 */
test('test_un_medio_de_pago_inexistente_no_se_puede_encender', function () {
    $escenario = CatalogFixture::escenario();

    $catalogo = new PaymentMethodCatalogue(DB::connection());

    expect(fn () => $catalogo->enableIn(999999, $escenario['store_id']))
        ->toThrow(DomainException::class, 'domain.numeracion.medio_pago_inexistente');
});
