<?php

use App\Domain\Fiscal\ReceiptTemplate;
use App\Models\Country;
use App\Models\Currency;
use App\Models\FiscalProfile;
use App\Models\Printer;
use App\Models\PrintTarget;
use App\Models\Store;
use App\Print\PrintJobDispatcher;
use App\Print\ReceiptPrintPayload;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-12 — el QR del TICKET lo decide el DESTINO.
 *
 * REGLA que fija: *un QR que no se puede imprimir NO puede ser la razon de
 * que no salga el papel*.
 *
 * Y EL QR FISCAL ES OBLIGATORIO: si el perfil lo declara, el ticket lo lleva,
 * y si no cabe en el destino el renderer RECHAZA el ticket (que es lo
 * correcto: un ticket con el QR recortado es un comprobante FALSO).
 *
 * Y EL QR DE CONSULTA (la direccion donde el cliente mira su comprobante) es
 * OPCIONAL: solo se imprime si el destino sabe hacer QR y si la URL cabe en
 * su limite. Un destino sin soporte de QR es el caso NORMAL (una termica de
 * 80 mm), y ahi el comprobante sale IGUAL, sin QR.
 *
 * Y ESTOS TESTS SON LA REGRESION DE UN DEFECTO REAL: con la URL de la
 * consulta escrita en `qr_content`, el 100 % de los comprobantes llevaba QR, y
 * una impresora termica sin soporte de QR (un checkbox que el administrador
 * puede desmarcar) DEJABA DE IMPRIMIR: la venta se cobraba y no salia
 * papel.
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
 * Un comprobante SIN QR FISCAL y con la URL de la consulta publica.
 *
 * Y SIN QR FISCAL a proposito: es el caso de un perfil que no declara los
 * tokens del QR, que es el de Venezuela (el QR no es requisito legal). Con QR
 * fiscal, el destino sin soporte de QR tiene que RECHAZAR el ticket, y eso
 * es otra regla (la del `EscposRenderer`).
 *
 * @return array<string, mixed>
 */
function comprobanteConConsultaPublica(): array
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

    $store = Store::create(['name' => 'Tienda del QR por destino']);

    $documentId = DB::table('fiscal_documents')->insertGetId([
        'fiscal_profile_id' => $profile->id,
        'store_id' => $store->id,
        'document_type' => 'invoice',
        'status' => 'issued',
        'number' => 77,
        'issue_date' => '2026-11-04',
        'issued_at' => '2026-11-04 15:30:45+00',
        'currency_id' => $currency->id,
        // El QR FISCAL es nulo: el perfil no declara sus tokens.
        'qr_content' => null,
        // Y la URL de la CONSULTA PUBLICA, que es lo que el destino decide
        // si puede imprimir.
        'qr_url' => 'https://tienda.test/comprobante/abc123XYZ',
        'subtotal' => '50.0000',
        'tax_total' => '8.0000',
        'total_amount' => '58.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('fiscal_document_control_assignments')->insert([
        'fiscal_document_id' => $documentId,
        'control_number' => '00-00000077',
        'control_range_from' => 1,
        'control_range_to' => 9999,
        'control_assigned_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [
        'store_id' => (int) $store->id,
        'document_id' => $documentId,
    ];
}

/**
 * Un DESTINO de impresion con lo que el caso necesita.
 *
 * @param  array<string, mixed>  $atributos
 */
function destinoDelQr(array $escenario, array $atributos): PrintTarget
{
    $printer = Printer::create([
        'code' => 'QR-'.strtoupper(substr(md5(uniqid('', true)), 0, 10)),
        'name' => 'Impresora del caso',
    ]);

    return PrintTarget::create(array_merge([
        'printer_id' => $printer->id,
        'store_id' => $escenario['store_id'],
        'name' => 'Destino '.substr(md5(uniqid('', true)), 0, 6),
        'transport' => 'lan_agent',
        'endpoint' => 'tcp://192.168.1.80:9100',
        'printer_profile' => 'default',
        'char_per_line' => 120,
    ], $atributos));
}

/**
 * F3-12 — un destino SIN soporte de QR imprime el ticket, SIN QR.
 *
 * REGLA que fija: *el comprobante sale igual aunque el papel no sepa hacer
 * QR*. El destino lo DECLARA (`supports_qr`), y el servidor lo respeta: el
 * ticket se compone y se encola, y lo que no cabe no se imprime.
 */
test('test_un_destino_sin_soporte_de_qr_compone_y_envia_el_ticket_sin_qr', function () {
    $escenario = comprobanteConConsultaPublica();

    $target = destinoDelQr($escenario, ['supports_qr' => false]);

    $template = ReceiptTemplate::fromDocument(DB::connection(), $escenario['document_id']);

    $payload = ReceiptPrintPayload::fromTemplate($template, $target);

    // 1. El ticket NO lleva QR: el destino no sabe hacerlos.
    expect($payload->qrContent)->toBeNull();

    // 2. Y SE ENVIA: el trabajo existe, con sus bytes congelados.
    $jobId = app(PrintJobDispatcher::class)->dispatch(
        $escenario['store_id'],
        (int) $target->id,
        $payload,
    );

    $job = DB::table('print_jobs')->where('id', $jobId)->first();

    expect($job)->not->toBeNull()
        ->and((string) $job->status)->toBe('queued')
        ->and((string) $job->payload_sha256)->not->toBe('');

    // 3. Y el modelo del ticket dice que no hay QR.
    $modelo = json_decode((string) $job->payload, true);

    expect($modelo['qr_content'])->toBeNull()
        ->and($modelo['title'])->toBe($template->denomination);
});

/**
 * F3-12 — un destino cuyo QR es DEMASIADO PEQUEÑO imprime el ticket, SIN QR.
 *
 * REGLA que fija: *la URL que no cabe no se imprime, y el ticket sale
 * igual*. El limite del payload del QR lo DECLARA el destino, y el servidor
 * lo consulta antes de componer: un QR truncado es un QR que no lleva a
 * ninguna parte.
 */
test('test_un_destino_con_el_qr_pequeno_compone_y_envia_el_ticket_sin_qr', function () {
    $escenario = comprobanteConConsultaPublica();

    // El destino sabe hacer QR, pero su limite es MENOR que la URL.
    $target = destinoDelQr($escenario, [
        'supports_qr' => true,
        'max_qr_payload_bytes' => 8,
    ]);

    $template = ReceiptTemplate::fromDocument(DB::connection(), $escenario['document_id']);

    $payload = ReceiptPrintPayload::fromTemplate($template, $target);

    expect($payload->qrContent)->toBeNull();

    // Y SE ENVIA, igual que en el caso anterior.
    $jobId = app(PrintJobDispatcher::class)->dispatch(
        $escenario['store_id'],
        (int) $target->id,
        $payload,
    );

    expect(DB::table('print_jobs')->where('id', $jobId)->count())->toBe(1);
});

/**
 * F3-12 — un destino que PUEDE hacer QR imprime la URL de la consulta.
 *
 * REGLA que fija: *el QR de consulta se imprime cuando se puede*. Y es la
 * URL de la consulta publica, la del papel: el cliente la escanea y abre su
 * comprobante.
 */
test('test_un_destino_que_puede_hacer_qr_imprime_la_url_de_la_consulta', function () {
    $escenario = comprobanteConConsultaPublica();

    $target = destinoDelQr($escenario, ['supports_qr' => true]);

    $template = ReceiptTemplate::fromDocument(DB::connection(), $escenario['document_id']);

    $payload = ReceiptPrintPayload::fromTemplate($template, $target);

    expect($payload->qrContent)->toBe('https://tienda.test/comprobante/abc123XYZ');

    // Y el trabajo sale con ese QR.
    $jobId = app(PrintJobDispatcher::class)->dispatch(
        $escenario['store_id'],
        (int) $target->id,
        $payload,
    );

    $modelo = json_decode((string) DB::table('print_jobs')->where('id', $jobId)->value('payload'), true);

    expect($modelo['qr_content'])->toBe('https://tienda.test/comprobante/abc123XYZ');
});

/**
 * F3-12 — el QR FISCAL es OBLIGATORIO: si no cabe, el ticket se rechaza.
 *
 * REGLA que fija: *el QR que el perfil declara no se recorta*. Si el
 * contenido fiscal no cabe en el destino, el servidor RECHAZA el ticket con
 * un error que lo dice: un comprobante con el QR recortado es un
 * comprobante FALSO, y eso es peor que un ticket que no sale.
 */
test('test_el_qr_fiscal_que_no_cabe_hace_fallar_el_ticket', function () {
    $escenario = comprobanteConConsultaPublica();

    // El documento DECLARA un QR fiscal: el perfil lo compone.
    DB::table('fiscal_documents')->where('id', $escenario['document_id'])->update([
        'qr_content' => 'document_number=ZZ77&control_number=00-00000077',
    ]);

    $target = destinoDelQr($escenario, ['supports_qr' => false]);

    $template = ReceiptTemplate::fromDocument(DB::connection(), $escenario['document_id']);

    $mensaje = null;

    try {
        app(PrintJobDispatcher::class)->dispatch(
            $escenario['store_id'],
            (int) $target->id,
            ReceiptPrintPayload::fromTemplate($template, $target),
        );
    } catch (RuntimeException $error) {
        $mensaje = $error->getMessage();
    }

    // 1. El error dice QUE pasa.
    expect($mensaje)->not->toBeNull()
        ->and($mensaje)->toContain('QR');

    // 2. Y no queda NINGUN trabajo a medias.
    expect(DB::table('print_jobs')->where('print_target_id', $target->id)->count())->toBe(0);
});
