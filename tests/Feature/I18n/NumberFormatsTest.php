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
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;
use Tests\Fixtures\PosFixture;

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
        ->and(NumberFormats::fallback()->meridiem)->toBeNull();
});

/**
 * F3-13b - El `am_pm` DECLARA EL ESTILO del marcador, y el marcador SIGUE AL
 * FORMATO.
 *
 * REGLA que fija: *el marcador es del reloj, y el reloj lo declara el
 * formato*. Un formato de 12 horas (`h`, `g`) lleva su marcador a.m/p.m, y
 * uno de 24 horas (`H`, `G`) NO. Asi la palanca es UN cambio y no dos: el
 * estado intermedio (24 horas con la fila sin declarar el estilo) deja de
 * imprimir `15:30:45 a.m`.
 *
 * Y EL ESTILO lo declara la columna: `a.m` produce `a.m`/`p.m`, `AM/PM`
 * produce `AM`/`PM`, y sin declarar sale el estilo por defecto (el
 * comportamiento actual).
 */
test('test_el_am_pm_declara_el_estilo_del_marcador_y_el_marcador_sigue_al_formato', function () {
    // 1. SIN declarar: el estilo por DEFECTO (el comportamiento actual).
    $sinDeclarar = NumberFormats::fromRow('d/m/Y', 'h.i.s', null);

    expect($sinDeclarar->marcador(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('p.m')
        ->and($sinDeclarar->marcador(new DateTimeImmutable('2026-11-04 09:05:00')))->toBe('a.m');

    // 2. Un estilo DECLARADO: `AM/PM`.
    $enMayusculas = NumberFormats::fromRow('d/m/Y', 'h.i.s', 'AM/PM');

    expect($enMayusculas->marcador(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('PM')
        ->and($enMayusculas->marcador(new DateTimeImmutable('2026-11-04 09:05:00')))->toBe('AM')
        ->and($enMayusculas->clock(new DateTimeImmutable('2026-11-04 09:05:00')))->toBe('09.05.00 AM');

    // 3. Y EL MARCADOR SIGUE AL FORMATO: un reloj de 24 HORAS no lleva
    //    marcador, ni siquiera con el estilo declarado.
    $veinticuatro = NumberFormats::fromRow('Y-m-d', 'H:i:s', null);

    expect($veinticuatro->llevaMarcador())->toBeFalse()
        ->and($veinticuatro->clock(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('15:30:45');

    // 4. Y el estado INTERMEDIO (24 horas con el estilo declarado) tampoco lo
    //    imprime: la palanca es UN cambio.
    $veinticuatroConEstilo = NumberFormats::fromRow('Y-m-d', 'H:i:s', 'AM/PM');

    expect($veinticuatroConEstilo->clock(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('15:30:45');

    // 5. Y un reloj de 12 HORAS lo lleva, con el estilo que se declare.
    $doceHoras = NumberFormats::fromRow('d/m/Y', 'h.i.s', null);

    expect($doceHoras->llevaMarcador())->toBeTrue()
        ->and($doceHoras->clock(new DateTimeImmutable('2026-11-04 15:30:45')))->toBe('03.30.45 p.m');
});

/**
 * F3-13b - El seeder NO borra el `am_pm` que alguien puso a mano.
 *
 * REGLA que fija: *el estilo del marcador es de la fila, y la fila es de
 * quien la escribe*. El `upsert` siembra el formato y el correlativo, pero el
 * `am_pm` se escribe al INSERTAR: un `am_pm` puesto a mano (el unico modo de
 * mover el reloj del papel) no lo borra una siembra.
 */
test('test_el_seeder_no_borra_el_estilo_del_marcador_que_alguien_puso_a_mano', function () {
    (new TaxonomySeeder)->run();

    $pais = (int) DB::table('countries')->where('iso_code', 'VE')->value('id');

    DB::table('number_formats')->where('country_id', $pais)->update(['am_pm' => 'AM/PM']);

    // Y el seeder otra vez, que es idempotente.
    (new TaxonomySeeder)->run();

    expect(DB::table('number_formats')->where('country_id', $pais)->value('am_pm'))->toBe('AM/PM');
});

/**
 * F3-13b - LA FILA SEMBRADA ES LA SEDE DEL FORMATO FISCAL, Y NADIE LA FIJA.
 *
 * REGLA que fija: *la fila del pais declara el formato que el codigo
 * APLICA*, y el papel lo lee. Con el patron de presentacion viejo
 * (`DD/MM/YYYY`), el papel imprimiria `WedWed/NovNov/2026202620262026`: el
 * formato se leia como un `date()` y la fila decia otra cosa.
 *
 * Y EL PAPEL DE UNA TIENDA CON PAIS usa la fila, no el respaldo: por eso la
 * prueba hace la tienda de Venezuela (que es la que siembran los
 * sembradores) y no una tienda sin pais.
 */
test('test_la_fila_sembrada_del_pais_es_la_sede_del_formato_del_papel', function () {
    $escenario = PosFixture::escenario();

    (new TaxonomySeeder)->run();

    $pais = (int) DB::table('countries')->where('iso_code', 'VE')->value('id');
    $fila = DB::table('number_formats')->where('country_id', $pais)->first();

    // 1. Los VALORES de la fila son los que el CODIGO APLICA: un formato de
    //    `date()`, no un patron de presentacion.
    expect($fila->date_format)->toBe('d/m/Y')
        ->and($fila->time_format)->toBe('h.i.s');

    // 2. Y la tienda de demostracion es de VENEZUELA: su pais es el que
    //    declara el formato.
    $storeId = (int) $escenario['store_id'];

    expect((int) DB::table('stores')->where('id', $storeId)->value('country_id'))->toBe($pais);

    // El reloj del papel es el del NEGOCIO: en esta prueba, el de UTC.
    DB::table('store_settings')->where('store_id', $storeId)->update(['timezone' => 'UTC']);

    $profileId = (int) DB::table('stores')->where('id', $storeId)->value('fiscal_profile_id');

    $documentId = DB::table('fiscal_documents')->insertGetId([
        'fiscal_profile_id' => $profileId,
        'store_id' => $storeId,
        'document_type' => 'invoice',
        'status' => 'issued',
        'number' => 4242,
        'issue_date' => '2026-11-04',
        'issued_at' => '2026-11-04 15:12:04+00',
        'currency_id' => DB::table('fiscal_profiles')->where('id', $profileId)->value('default_currency_id'),
        'subtotal' => '50.0000',
        'tax_total' => '8.0000',
        'total_amount' => '58.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $html = (new ReceiptRenderer)->render(ReceiptTemplate::fromDocument(DB::connection(), $documentId));

    // 3. Y el PAPEL imprime la fila: la fecha de ocho DIGITOS y la hora con
    //    su marcador a.m/p.m.
    expect($html)->toContain('04/11/2026')
        ->and($html)->toContain('03.12.04 p.m')
        ->and($html)->not->toContain('NovNov');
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
