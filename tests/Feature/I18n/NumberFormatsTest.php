<?php

use App\Domain\Accounting\CashClose;
use App\Domain\Accounting\CashCloseTemplate;
use App\Domain\Fiscal\ReceiptRenderer;
use App\Domain\Fiscal\ReceiptTemplate;
use App\Models\Country;
use App\Models\Currency;
use App\Models\FiscalProfile;
use App\Models\Printer;
use App\Models\PrintTarget;
use App\Models\Store;
use App\Print\ReceiptPrintPayload;
use App\Support\Format\NumberFormats;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-13b - El FORMATO de la fecha y de la hora es DATO, no una constante.
 *
 * REGLA que fija este fichero: *el papel imprime la fecha y la hora con el
 * formato que DECLARA la fila* (`number_formats`), y la fila se busca por el
 * PAIS de la TIENDA (`stores.country_id` -> `number_formats.country_id`).
 *
 * EL PROBLEMA que esta regla cierra: el renderer escribia `d/m/Y` y `h.i.s`
 * a pelo, en CINCO ficheros y en DOS mas. Cambiar el formato de un pais era
 * editar el codigo, y el codigo no es un lugar donde se cambian las reglas
 * del negocio: es un lugar donde se ejecutan. El formato es DATO (P6), como
 * el correlativo y la tasa.
 *
 * Y EL RESPALDO ESTA ESCRITO, NO ESCONDIDO: si la fila no declara formato,
 * el papel imprime `d/m/Y` y `h.i.s` con su marcador a.m/p.m, que es lo que
 * imprimia antes. El respaldo NO es un secreto: esta en el codigo, en el
 * docblock, y en la primera prueba de este fichero.
 *
 * Y EL `am_pm` DECIDE SI EL MARCADOR SE IMPRIME: `null` significa "no
 * declarado", y el respaldo es el COMPORTAMIENTO ACTUAL (se imprime). Una
 * cadena vacia significa "declarado, y sin marcador".
 *
 * Y EL Z NO ES UN DOCUMENTO FISCAL: es un informe INTERNO, y su reloj es de
 * 24 horas. Lo declara el propio Z, y el formato fiscal no lo cambia.
 */
uses(WithoutWrappingTransaction::class);

beforeEach(function () {
    DB::statement(
        'TRUNCATE users, currencies, countries, stores, products, customers, payment_methods, sales'
        .' RESTART IDENTITY CASCADE'
    );
});

afterEach(function () {
    DB::statement(
        'TRUNCATE users, currencies, countries, stores, products, customers, payment_methods, sales'
        .' RESTART IDENTITY CASCADE'
    );
});

/**
 * Una TIENDA con su pais, su perfil y su fila de formatos.
 *
 * @param  array<string, string|null>  $formatos  Lo que declara la fila.
 * @return array<string, int>
 */
function tiendaConFormatos(array $formatos): array
{
    $currency = Currency::create([
        'code' => 'ZZA',
        'name' => 'Moneda de prueba',
        'decimals' => 2,
    ]);

    $country = Country::create([
        'iso_code' => 'ZZ',
        'name' => 'Pais de prueba',
        'default_currency_id' => $currency->id,
    ]);

    $profile = FiscalProfile::create([
        'country_id' => $country->id,
        'code' => 'ZZ_MAIN',
        'name' => 'Perfil de prueba',
        'signer_model' => 'printer',
        'default_currency_id' => $currency->id,
    ]);

    $store = Store::create([
        'name' => 'Tienda del formato',
        'country_id' => $country->id,
        'fiscal_profile_id' => $profile->id,
    ]);

    DB::table('number_formats')->insert([
        'country_id' => $country->id,
        'date_format' => $formatos['date_format'] ?? null,
        'time_format' => $formatos['time_format'] ?? null,
        'am_pm' => $formatos['am_pm'] ?? null,
        'invoice_number_format' => '000-00000000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $documentId = DB::table('fiscal_documents')->insertGetId([
        'fiscal_profile_id' => $profile->id,
        'store_id' => $store->id,
        'document_type' => 'invoice',
        'status' => 'issued',
        'number' => 77,
        'issue_date' => '2026-11-04',
        'issued_at' => '2026-11-04 15:30:45+00',
        'currency_id' => $currency->id,
        'subtotal' => '50.0000',
        'tax_total' => '8.0000',
        'total_amount' => '58.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [
        'store_id' => (int) $store->id,
        'document_id' => $documentId,
    ];
}

/**
 * El COMPROBANTE con la fecha y la hora que el renderer escribe.
 *
 * @return array<string, mixed>
 */
function comprobanteConFecha(array $escenario): array
{
    $template = ReceiptTemplate::fromDocument(DB::connection(), $escenario['document_id']);

    $html = (new ReceiptRenderer)->render($template);

    return [
        'html' => $html,
        'payload' => ReceiptPrintPayload::fromTemplate(
            $template,
            PrintTarget::create([
                'printer_id' => Printer::create([
                    'code' => 'FMT-'.strtoupper(substr(md5(uniqid('', true)), 0, 10)),
                    'name' => 'Impresora del formato',
                ])->id,
                'store_id' => $escenario['store_id'],
                'name' => 'Destino del formato',
                'transport' => 'lan_agent',
                'endpoint' => 'tcp://192.168.1.69:9100',
                'printer_profile' => 'default',
                'char_per_line' => 42,
                'supports_qr' => false,
            ]),
        ),
    ];
}

/**
 * F3-13b - El COMPROBANTE imprime la fecha y la hora con el formato de la
 * FILA del pais de la tienda.
 *
 * REGLA que fija: *la fila declara el formato, y el papel lo lee*. Cambiar
 * el formato de un pais es cambiar una fila: ningun fichero de codigo
 * cambia.
 */
test('test_el_comprobante_imprime_la_fecha_y_la_hora_con_el_formato_de_la_fila_del_pais', function () {
    $escenario = tiendaConFormatos([
        'date_format' => 'Y-m-d',
        'time_format' => 'H:i:s',
        'am_pm' => '',
    ]);

    $comprobante = comprobanteConFecha($escenario);

    // 1. El HTML del comprobante: la FECHA con el formato de la fila.
    expect($comprobante['html'])->toContain('2026-11-04')
        ->and($comprobante['html'])->not->toContain('04/11/2026');

    // 2. Y la HORA, con el formato de la fila y SIN el marcador a.m/p.m: la
    //    fila lo declara vacio.
    expect($comprobante['html'])->toContain('15:30:45')
        ->and($comprobante['html'])->not->toContain('p.m');

    // 3. Y el TICKET ESC/POS, que es el comprobante en otro papel: el MISMO
    //    formato.
    $lineas = array_map(
        static fn (array $linea): string => (string) $linea['text'],
        $comprobante['payload']->lines
    );

    expect($lineas[0])->toBe('2026-11-04 15:30:45');
});

/**
 * F3-13b - SIN fila, el papel imprime el COMPORTAMIENTO ACTUAL.
 *
 * REGLA que fija: *el respaldo es el comportamiento actual y esta escrito*.
 * Una tienda sin pais (o un pais sin fila) imprime `d/m/Y` y `h.i.s` con su
 * marcador a.m/p.m: lo que imprimia antes de que el formato fuera un dato.
 */
test('test_sin_fila_de_formatos_el_papel_imprime_el_comportamiento_actual', function () {
    $currency = Currency::create([
        'code' => 'ZZB',
        'name' => 'Moneda sin pais',
        'decimals' => 2,
    ]);

    // El PAIS existe (el perfil fiscal lo exige), pero la TIENDA no lo
    // declara: no hay fila que le declare un formato.
    $country = Country::create([
        'iso_code' => 'ZY',
        'name' => 'Pais sin tienda',
        'default_currency_id' => $currency->id,
    ]);

    $profile = FiscalProfile::create([
        'country_id' => $country->id,
        'code' => 'ZZ_SIN_PAIS',
        'name' => 'Perfil sin pais',
        'signer_model' => 'printer',
        'default_currency_id' => $currency->id,
    ]);

    // La tienda NO declara pais: no hay fila que la declare.
    $store = Store::create([
        'name' => 'Tienda sin pais',
        'fiscal_profile_id' => $profile->id,
    ]);

    $documentId = DB::table('fiscal_documents')->insertGetId([
        'fiscal_profile_id' => $profile->id,
        'store_id' => $store->id,
        'document_type' => 'invoice',
        'status' => 'issued',
        'number' => 78,
        'issue_date' => '2026-11-04',
        'issued_at' => '2026-11-04 15:30:45+00',
        'currency_id' => $currency->id,
        'subtotal' => '50.0000',
        'tax_total' => '8.0000',
        'total_amount' => '58.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $comprobante = comprobanteConFecha([
        'store_id' => (int) $store->id,
        'document_id' => $documentId,
    ]);

    // El RESPALDO: la fecha de siempre, la hora de siempre y su marcador.
    expect($comprobante['html'])->toContain('04/11/2026')
        ->and($comprobante['html'])->toContain('03.30.45 p.m');

    // Y el respaldo esta escrito, no escondido.
    expect(NumberFormats::fallback()->dateFormat)->toBe('d/m/Y')
        ->and(NumberFormats::fallback()->timeFormat)->toBe('h.i.s')
        ->and(NumberFormats::fallback()->meridiem)->toBeTrue();
});

/**
 * F3-13b - El `am_pm` DECIDE si el marcador se imprime, y `null` es el
 * COMPORTAMIENTO ACTUAL.
 *
 * REGLA que fija: *`am_pm` null significa "no declarado", y el respaldo es
 * imprimirlo*. Una cadena vacia significa "declarado, y sin marcador".
 */
test('test_el_am_pm_declara_si_el_marcador_se_imprime_y_null_es_el_comportamiento_actual', function () {
    // 1. `null`: NO declarado, y el respaldo lo imprime.
    $sinDeclarar = NumberFormats::fromRow('d/m/Y', 'h.i.s', null);

    expect($sinDeclarar->meridiem)->toBeTrue()
        ->and($sinDeclarar->clock(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('03.30.45 p.m');

    // 2. Una cadena VACIA: declarado, y SIN marcador.
    $sinMarcador = NumberFormats::fromRow('Y-m-d', 'H:i:s', '');

    expect($sinMarcador->meridiem)->toBeFalse()
        ->and($sinMarcador->clock(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('15:30:45');

    // 3. Y con TEXTO: declarado, y el marcador se imprime.
    $conMarcador = NumberFormats::fromRow('d/m/Y', 'h.i.s', 'a.m/p.m');

    expect($conMarcador->meridiem)->toBeTrue()
        ->and($conMarcador->clock(new DateTimeImmutable('2026-11-04 09:05:00')))->toBe('09.05.00 a.m');
});

/**
 * F3-13b - El Z es un INFORME INTERNO: su reloj es de 24 horas, y el formato
 * fiscal no lo cambia.
 *
 * REGLA que fija: *el Z declara su propio reloj*. El Z no es un documento
 * fiscal: es el informe INTERNO del cierre, y su reloj es de 24 horas. Lo
 * que el PAIS declara es la FECHA, y el Z la lee.
 */
test('test_el_z_es_un_informe_interno_con_reloj_de_24_horas_y_la_fecha_de_la_fila', function () {
    $escenario = tiendaConFormatos([
        'date_format' => 'Y-m-d',
        'time_format' => 'h.i.s',
        'am_pm' => '',
    ]);

    $contenido = [
        'opening_balance' => '0.0000',
        'expected_balance' => '100.0000',
        'counted_balance' => '100.0000',
        'difference' => '0.0000',
        'subtotal' => '100.0000',
        'tax_total' => '16.0000',
        'grand_total' => '116.0000',
        'sales_count' => 1,
        'first_document_number' => 'V-00000001',
        'last_document_number' => 'V-00000001',
        'first_control_number' => '00-00000001',
        'last_control_number' => '00-00000001',
        'payments' => [['id' => null, 'name' => 'Efectivo', 'type' => 'cash', 'amount' => '116.0000', 'is_cash' => true]],
    ];

    $canonico = CashClose::canonico($contenido);

    $fila = (object) array_merge($canonico, [
        'id' => 1,
        'store_id' => $escenario['store_id'],
        'business_date' => '2026-11-04',
        'close_reason' => null,
        'counted_pieces' => null,
        'content_hash' => CashClose::hash($canonico),
        'closed_by' => null,
        'closed_at' => '2026-11-04 15:30:45+00',
    ]);

    $plantilla = CashCloseTemplate::fromClose(DB::connection(), $fila, 'Tienda del formato', 'ZZA', 2);

    // La FECHA es la de la fila, y la HORA es de 24 HORAS: el Z es un informe
    // interno, y su reloj no lo cambia el formato fiscal.
    expect((string) $plantilla->closedAt)->toBe('2026-11-04 15:30');
});
