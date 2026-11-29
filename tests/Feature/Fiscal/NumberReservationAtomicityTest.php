<?php

use App\Domain\Fiscal\NumberSeries;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;
use Tests\Fixtures\FiscalSeriesFixture;

/**
 * F3-09 — el correlativo es ATOMICO con su traza.
 *
 * Regla que fija: *el numero reservado y su traza son la MISMA unidad*. Un
 * numero quemado SIN traza es un hueco DEFINITIVO en el libro de la
 * numeracion (SNAT/2026/00093 arts. 8.2, 21, 27): no hay forma de saber quien
 * lo tomo, ni por que, ni de que venta era.
 *
 * Y EL PRECIO DE LA ATOMICIDAD: una reserva que se hace FUERA de la
 * transaccion del llamante se AUTOCOMMITTEA, y entonces su numero se quema
 * CON su traza (que es lo unico que se puede garantizar). Lo que NO puede
 * pasar es un numero quemado SIN traza, y eso es lo que la sentencia unica
 * impide.
 *
 * Y DENTRO de la transaccion de la venta la reserva NO se autocommittea: el
 * rollback de T1 devuelve el numero (lo cubre `NumberReservationRollbackTest`).
 *
 * El test NO envuelve el caso en la transaccion de `RefreshDatabase`: usa
 * transacciones REALES, porque lo que se afirma es que el numero se quemo DE
 * VERDAD, y no solo en la vista de la sesion que reservo.
 */
uses(WithoutWrappingTransaction::class);

afterEach(function () {
    FiscalSeriesFixture::truncate();
});

/**
 * Una serie de documento con su rango autorizado.
 *
 * @param  array<string, mixed>  $context
 */
function serie_atomica(array $context): int
{
    return FiscalSeriesFixture::series($context, [
        'series_role' => 'document',
        'assigned_by' => 'issuer',
        'next_number' => 100,
        'from_number' => 100,
        'to_number' => 200,
    ]);
}

/**
 * F3-09 — una reserva que falla NO quema el numero.
 *
 * REGLA que fija: *un fallo al dejar la traza NO puede quemar el numero*.
 *
 * El fallo se provoca en la CLAVE FORANEA de la traza (`reserved_by`): un
 * actor que no existe. La reserva se escribe FUERA de toda transaccion (que
 * es el camino fiscal: `DerivedDocumentService` y `ControlNumberGenerator`
 * reservan asi), asi que es ahi donde el numero se quemaria sin traza.
 */
test('test_una_reserva_fallida_no_quema_el_numero_del_correlativo', function () {
    $context = FiscalSeriesFixture::context();
    $seriesId = serie_atomica($context);

    // El actor NO existe: la traza no se puede escribir.
    $actorInexistente = 999999;

    expect(fn () => (new NumberSeries(DB::connection()))->reserve($seriesId, $actorInexistente))
        ->toThrow(QueryException::class);

    // 1. El numero NO se quemo: la serie sigue en su `next_number`.
    expect((int) DB::table('fiscal_series')->where('id', $seriesId)->value('next_number'))->toBe(100);

    // 2. Y no hay ninguna traza: no queda una reserva a medias.
    expect(DB::table('fiscal_document_reservations')->where('series_id', $seriesId)->count())->toBe(0);

    // 3. Y la siguiente reserva devuelve el MISMO numero: la serie no tiene
    //    hueco, y el hueco es lo que NO se puede recuperar.
    expect((new NumberSeries(DB::connection()))->reserve($seriesId))->toBe(100);

    expect((int) DB::table('fiscal_series')->where('id', $seriesId)->value('next_number'))->toBe(101)
        ->and(DB::table('fiscal_document_reservations')->where('series_id', $seriesId)->count())->toBe(1);
});

/**
 * F3-09 — la reserva y su traza se escriben en la MISMA sentencia.
 *
 * REGLA que fija: *el numero y su traza no se pueden separar*. No es que la
 * traza se escriba "despues": es que la sentencia que toma el numero es la
 * MISMA que deja la traza, y por eso no hay ningun instante en el que el
 * numero este tomado y la traza no exista.
 */
test('test_la_reserva_y_su_traza_se_escriben_en_la_misma_sentencia', function () {
    $context = FiscalSeriesFixture::context();
    $seriesId = serie_atomica($context);

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    (new NumberSeries(DB::connection()))->reserve($seriesId);

    // 1. UNA sola sentencia escribe la reserva: la que actualiza la serie Y
    //    la que inserta la traza.
    $escrituras = array_values(array_filter(
        $queries,
        fn (string $sql): bool => str_contains($sql, 'update fiscal_series')
            || str_contains($sql, 'insert into fiscal_document_reservations')
    ));

    expect($escrituras)->toHaveCount(1)
        ->and($escrituras[0])->toContain('update fiscal_series')
        ->and($escrituras[0])->toContain('insert into fiscal_document_reservations');

    // 2. Y la traza no se escribe en OTRA sentencia: una sola sentencia toca
    //    la tabla de reservas.
    expect(array_values(array_filter(
        $queries,
        fn (string $sql): bool => str_contains($sql, 'fiscal_document_reservations')
    )))->toHaveCount(1);
});
