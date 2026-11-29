<?php

use App\Domain\Fiscal\ContingencyService;
use App\Domain\Fiscal\Enums\ContingencyCause;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\FiscalSeriesFixture;

/**
 * F3-06 — el TALONARIO de contingencia: la causa, el rango declarado y el
 * ciclo del papel.
 *
 * REGLAS que fija:
 *
 *  - la contingencia se abre POR UNA CAUSA, y la causa es una de las ocho
 *    tasadas: el papel está reservado, única y exclusivamente, a la
 *    contingencia;
 *  - el papel NO se numera aquí: el talonario viene de la imprenta con sus
 *    números puestos, y el sistema DECLARA el rango que trae. No hay ningún
 *    `UPDATE ... RETURNING` aquí: lo que se declara no se consume;
 *  - un papel no se declara dos veces: el mismo rango en dos talonarios de la
 *    misma tienda se contaría dos veces en la conciliación;
 *  - los documentos físicos usados son los que el talonario trae;
 *  - la remisión es un HECHO: una remisión repetida es una remisión
 *    duplicada;
 *  - el sistema anota lo que VE (las emisiones que el canal electrónico no
 *    pudo hacer), no lo que supone.
 */
test('test_el_talonario_de_contingencia_declara_la_causa_tasada_y_el_rango_que_trae', function () {
    $contexto = FiscalSeriesFixture::context();

    $service = new ContingencyService(DB::connection());

    $formId = $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::ConnectivityFailure,
        1,
        500,
        1,
        100,
        new DateTimeImmutable('2026-11-02 08:00:00'),
    );

    $form = DB::table('fiscal_contingency_forms')->where('id', $formId)->first();

    // 1. La CAUSA queda escrita: el papel dice por que se abrio.
    expect($form)->not->toBeNull()
        ->and((string) $form->cause)->toBe('connectivity_failure')
        ->and((int) $form->fiscal_profile_id)->toBe($contexto['profile_id'])
        ->and((int) $form->store_id)->toBe($contexto['store_id']);

    // 2. Y el RANGO que trae el talonario, DECLARADO: el sistema no reparte
    //    los numeros del papel, los registra.
    expect((int) $form->control_from)->toBe(1)
        ->and((int) $form->control_to)->toBe(500)
        ->and((int) $form->document_from)->toBe(1)
        ->and((int) $form->document_to)->toBe(100);

    // 3. Y la CAUSA es un conjunto CERRADO: son las ocho tasadas, y la base
    //    de datos no admite ninguna mas.
    expect(ContingencyCause::cases())->toHaveCount(8);

    // Y la fila con la causa inventada NO entra: el CHECK la para.
    expect(fn () => DB::table('fiscal_contingency_forms')
        ->insert([
            'store_id' => $contexto['store_id'],
            'fiscal_profile_id' => $contexto['profile_id'],
            'cause' => 'causa_inventada',
            'control_from' => 900,
            'control_to' => 999,
            'document_from' => 900,
            'document_to' => 999,
            'created_at' => now(),
            'updated_at' => now(),
        ]))->toThrow(Exception::class);
});

test('test_el_talonario_de_contingencia_no_acepta_un_rango_de_documentos_invertido', function () {
    $contexto = FiscalSeriesFixture::context();

    $service = new ContingencyService(DB::connection());

    // Un rango invertido no es un rango: es una contradiccion.
    expect(fn () => $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::PowerFailure,
        1,
        500,
        100,
        1,
        new DateTimeImmutable('2026-11-02 08:00:00'),
    ))->toThrow(RuntimeException::class);

    expect(DB::table('fiscal_contingency_forms')->count())->toBe(0);
});

test('test_un_rango_de_contingencia_ya_declarado_no_se_declara_de_nuevo', function () {
    $contexto = FiscalSeriesFixture::context();

    $service = new ContingencyService(DB::connection());

    $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::PowerFailure,
        1,
        500,
        1,
        100,
        new DateTimeImmutable('2026-11-02 08:00:00'),
    );

    // El MISMO rango de documentos, otro talonario: el papel se contaria dos
    // veces en la conciliacion.
    expect(fn () => $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::Maintenance,
        501,
        1000,
        1,
        100,
        new DateTimeImmutable('2026-11-02 09:00:00'),
    ))->toThrow(RuntimeException::class);

    expect(DB::table('fiscal_contingency_forms')->count())->toBe(1);
});

test('test_los_documentos_fisicos_usados_tienen_que_estar_dentro_del_talonario', function () {
    $contexto = FiscalSeriesFixture::context();

    $service = new ContingencyService(DB::connection());

    $formId = $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::PowerFailure,
        1,
        500,
        1,
        100,
        new DateTimeImmutable('2026-11-02 08:00:00'),
    );

    // Un documento que el papel NO trae no se puede haber usado.
    expect(fn () => $service->register(
        $formId,
        new DateTimeImmutable('2026-11-02 18:00:00'),
        50,
        150,
        1,
        500,
    ))->toThrow(RuntimeException::class);

    // Y el registro tampoco se escribe cuando el rango es incoherente.
    expect(fn () => $service->register(
        $formId,
        new DateTimeImmutable('2026-11-02 18:00:00'),
        10,
        5,
        1,
        500,
    ))->toThrow(RuntimeException::class);

    expect(DB::table('fiscal_contingency_forms')->where('id', $formId)->value('registered_at'))->toBeNull();

    // Con un rango DENTRO del talonario, si.
    $service->register(
        $formId,
        new DateTimeImmutable('2026-11-02 18:00:00'),
        1,
        37,
        1,
        37,
    );

    $form = DB::table('fiscal_contingency_forms')->where('id', $formId)->first();

    expect($form->registered_at)->not->toBeNull()
        ->and((int) $form->used_document_from)->toBe(1)
        ->and((int) $form->used_document_to)->toBe(37)
        ->and((int) $form->used_control_from)->toBe(1)
        ->and((int) $form->used_control_to)->toBe(37);
});

test('test_la_remision_de_los_pdfs_del_talonario_no_se_repite', function () {
    $contexto = FiscalSeriesFixture::context();

    $service = new ContingencyService(DB::connection());

    $formId = $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::EquipmentFailure,
        1,
        500,
        1,
        100,
        new DateTimeImmutable('2026-11-02 08:00:00'),
    );

    $service->register(
        $formId,
        new DateTimeImmutable('2026-11-02 18:00:00'),
        1,
        37,
        1,
        37,
    );

    $service->remitPdfs($formId, new DateTimeImmutable('2026-11-03 09:00:00'));

    $primera = DB::table('fiscal_contingency_forms')->where('id', $formId)->value('pdf_remitted_at');

    expect($primera)->not->toBeNull();

    // Y la SEGUNDA remision se rechaza: la contingencia es un hecho, y una
    // remision repetida es una remision duplicada.
    expect(fn () => $service->remitPdfs($formId, new DateTimeImmutable('2026-11-04 09:00:00')))
        ->toThrow(RuntimeException::class);

    expect(DB::table('fiscal_contingency_forms')->where('id', $formId)->value('pdf_remitted_at'))
        ->toBe($primera);
});

test('test_el_talonario_de_contingencia_anota_las_emisiones_que_el_canon_electronico_no_pudo_hacer', function () {
    $contexto = FiscalSeriesFixture::context();

    // Una venta que el canal electronico no pudo emitir.
    Sale::query()->create([
        'store_id' => $contexto['store_id'],
        'invoice_no' => 'CONT-0001',
        'sale_date' => now()->format('Y-m-d'),
        'status' => 'fiscal_failed',
    ]);

    $service = new ContingencyService(DB::connection());

    $formId = $service->open(
        $contexto['store_id'],
        $contexto['profile_id'],
        ContingencyCause::PowerFailure,
        1,
        500,
        1,
        100,
        new DateTimeImmutable('2026-11-02 08:00:00'),
    );

    // El sistema anota lo que VE: la emision que no salio. No es el veredicto
    // (eso lo da el auditor), es el hecho comprobable.
    expect((int) DB::table('fiscal_contingency_forms')->where('id', $formId)->value('failed_issuances_at_open'))
        ->toBe(1);
});
