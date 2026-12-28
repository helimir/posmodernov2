<?php

use App\Domain\Credit\QuotaSchedule;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * F3-68-a — LA ARITMETICA DEL PRESTAMO: EL INTERES ES SIMPLE Y EL REPARTO
 * DECLARA SU REDONDEO.
 *
 * REGLA que fija: *el interes del prestamo es SIMPLE y se calcula en el
 * SERVIDOR*. La interfaz no decide cuanto paga el cliente: dice el principal y
 * el porcentaje, y el servidor responde con el total y con las cuotas.
 *
 * Y LA MISMA REGLA es la del plan de cuotas de una venta a credito: las dos
 * cosas reparten el MISMO dinero con el MISMO redondeo, asi que la aritmetica
 * vive en UNA clase (`QuotaSchedule`) y las dos la llaman. Dos copias de la
 * misma formula son dos verdades, y las dos se desincronizan.
 *
 * Y EL INTERES va sobre el PRINCIPAL: `total = principal + principal x
 * porcentaje / 100`. El total NO es una columna: se CALCULA, porque
 * almacenar un importe derivado es duplicar un dato que se desincroniza del
 * que lo produce.
 *
 * Y EL REPARTO declara su redondeo: la cuota nominal es `total / numero de
 * cuotas` a escala 4 con `HALF_UP`, y la ULTIMA cuota ABSORBE la diferencia de
 * redondeo. Asi la suma de las cuotas reproduce el total EXACTAMENTE, y no hay
 * un centimo que aparece ni que desaparece.
 */
test('test_el_interes_del_prestamo_es_simple_sobre_el_principal', function () {
    $calculo = QuotaSchedule::of('1000.0000', '10.0000', 3);

    expect($calculo->principal())->toBe('1000.0000')
        ->and($calculo->interestPercentage())->toBe('10.0000')
        ->and($calculo->interest())->toBe('100.0000')
        ->and($calculo->total())->toBe('1100.0000')
        ->and($calculo->count())->toBe(3);
});

/**
 * Y EL INTERES SIMPLE NO ES EL COMPUESTO: el total es el principal mas el
 * interes DEL PRINCIPAL, una vez, y no el principal mas el interes de lo que
 * ya se ha cargado de las cuotas anteriores.
 */
test('test_el_interes_del_prestamo_no_se_compone', function () {
    $calculo = QuotaSchedule::of('1000.0000', '10.0000', 3);

    // El compuesto de tres cuotas al 10 % seria 1331,0000. El simple son
    // 1100,0000: el interes se cobra SOBRE EL PRINCIPAL, una vez.
    expect($calculo->total())->toBe('1100.0000')
        ->and($calculo->total())->not->toBe('1331.0000');
});

/**
 * LA CUOTA reparte el total, y la ultima absorbe la diferencia de redondeo.
 *
 * REGLA que fija: *la suma de las cuotas es EXACTAMENTE el total*. Sin esta
 * regla, el reparto deja un centimo que ni el cliente ni la tienda saben de
 * quien es.
 */
test('test_la_cuota_reparte_el_total_y_la_ultima_absorbe_el_redondeo', function () {
    $calculo = QuotaSchedule::of('1000.0000', '10.0000', 3);

    expect($calculo->quota())->toBe('366.6667')
        ->and($calculo->quotas())->toBe(['366.6667', '366.6667', '366.6666']);

    // Y LA SUMA es el total, al centimo.
    $suma = BigDecimal::zero();

    foreach ($calculo->quotas() as $cuota) {
        $suma = $suma->plus(PosAmount::decimal($cuota));
    }

    expect((string) $suma->toScale(PosAmount::SCALE, RoundingMode::HALF_UP))->toBe('1100.0000');
});

/**
 * Y CON UNA SOLA CUOTA NO HAY REDONDEO QUE REPARTIR: la cuota es el total.
 *
 * REGLA que fija: *un prestamo de una cuota se paga entero*. El prestamo sin
 * cuotas no es un prestamo, y el de una cuota no tiene calendario.
 */
test('test_un_prestamo_de_una_cuota_se_paga_entero', function () {
    $calculo = QuotaSchedule::of('1000.0000', '10.0000', 1);

    expect($calculo->quota())->toBe('1100.0000')
        ->and($calculo->quotas())->toBe(['1100.0000']);
});

/**
 * Y SIN INTERES EL TOTAL ES EL PRINCIPAL: un prestamo al cero por ciento no
 * tiene recargo.
 */
test('test_un_prestamo_sin_interes_no_cobra_de_mas', function () {
    $calculo = QuotaSchedule::of('1000.0000', '0.0000', 2);

    expect($calculo->interest())->toBe('0.0000')
        ->and($calculo->total())->toBe('1000.0000')
        ->and($calculo->quotas())->toBe(['500.0000', '500.0000']);
});
