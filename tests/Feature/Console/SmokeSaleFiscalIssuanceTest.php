<?php

use App\Models\PrintJob;
use App\Models\Sale;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * F3-16 — la venta de prueba Deja su COMPROBANTE, y las comprobaciones lo AFIRMAN.
 *
 * REGLA que fija este test: *la demo factura*. La venta de prueba no reserva
 * el numero y ya: deja el BORRADOR de su comprobante, el documento queda
 * EMITIDO con el numero RESERVADO y con su numero de control, y el ticket se
 * encola para que el agente LAN se pueda probar contra el demo.
 *
 * Y LAS COMPROBACIONES AFIRMAN EL COMPROBANTE, no la reserva: una
 * comprobacion que mira la reserva dice que el numero se reservo, no que el
 * comprobante existe. El numero ni se quema ni se renumera: el documento
 * lleva EL MISMO numero que la venta reservo.
 *
 * Y EL INTERRUPTOR MANDA: con el interruptor de emision encendido la venta
 * deja su borrador; con el interruptor apagado no deja ninguno, porque una
 * emision que no ocurre no deja trabajo pendiente.
 */
/**
 * La RESERVA del numero de documento de la venta: el numero que el
 * comprobante tiene que llevar.
 */
function humo_reserva_del_documento(int $saleId): object
{
    $reserva = DB::table('fiscal_document_reservations')
        ->where('reference_type', 'sale')
        ->where('reference_id', $saleId)
        ->where('series_role', 'document')
        ->orderBy('id')
        ->first();

    expect($reserva)->not->toBeNull('La venta no reservo numero de documento.');

    return $reserva;
}

/**
 * F3-16 — con el interruptor ENCENDIDO, la venta deja su borrador y el
 * documento queda EMITIDO.
 *
 * REGLA que fija: *el interruptor de emision decide si la venta deja
 * borrador*. Con el interruptor apagado la venta reserva el numero y no deja
 * nada mas (una emision que no ocurre no deja trabajo pendiente); con el
 * interruptor encendido deja el borrador DENTRO de su transaccion, y el
 * reproductor lo emite.
 */
test('test_con_el_interruptor_encendido_la_venta_deja_el_borrador_y_el_documento_queda_emitido', function () {
    config(['fiscal.emission_enabled' => true]);

    $this->artisan('ops:smoke-sale')->assertExitCode(0);

    $sale = Sale::query()->latest('id')->first();

    expect($sale)->not->toBeNull()
        ->and($sale->fiscal_document_id)->not->toBeNull('La venta no dejo comprobante.');

    // 1. EL BORRADOR existio: el mensaje del outbox, escrito dentro de la
    //    transaccion de la venta.
    $documento = DB::table('fiscal_documents')->where('id', (int) $sale->fiscal_document_id)->first();

    expect($documento)->not->toBeNull()
        ->and((int) $documento->reservation_id)->not->toBe(0, 'El borrador no lleva su reserva.');

    // 2. Y el documento queda EMITIDO: no se quedo en borrador.
    expect((string) $documento->status)->toBe('issued')
        ->and($documento->issued_at)->not->toBeNull('El documento emitido no tiene instante de emision.');

    // 3. Y la VENTA vuelve al estado que le corresponde por su pago (el
    //    estado fiscal pisa el de pago, y el exito lo recalcula).
    expect((string) $sale->status)->toBe('paid');
});

/**
 * F3-16 — el numero del comprobante es EL RESERVADO, y su control tambien.
 *
 * REGLA que fija: *el numero ni se quema ni se renumera*. El documento lleva
 * el MISMO numero que la venta reservo, y el MISMO numero de control: dos
 * reservas serian dos numeros para una venta, y el rango autorizado se
 * gastaria dos veces.
 */
test('test_el_numero_del_comprobante_es_el_reservado_y_su_numero_de_control_tambien', function () {
    config(['fiscal.emission_enabled' => true]);

    $this->artisan('ops:smoke-sale')->assertExitCode(0);

    $sale = Sale::query()->latest('id')->first();
    $documento = DB::table('fiscal_documents')->where('id', (int) $sale->fiscal_document_id)->first();

    // 1. EL NUMERO DEL DOCUMENTO es el reservado: ni quemado ni renumerado.
    $reserva = humo_reserva_del_documento((int) $sale->id);

    expect((int) $documento->number)->toBe((int) $reserva->number)
        ->and((int) $documento->reservation_id)->toBe((int) $reserva->id);

    // 2. Y el numero COMPLETO (con el prefijo de la serie) es el de la venta.
    $prefijo = (string) DB::table('fiscal_series')
        ->where('id', (int) $documento->series_id)
        ->value('prefix');

    expect($prefijo.(string) $documento->number)->toBe((string) $sale->invoice_no);

    // 3. Y el NUMERO DE CONTROL es el que la venta reservo, no otro.
    $control = DB::table('fiscal_document_control_assignments')
        ->where('fiscal_document_id', (int) $documento->id)
        ->value('control_number');

    expect($control)->not->toBeNull('El documento emitido no tiene numero de control.');

    $reservaControl = DB::table('fiscal_document_reservations')
        ->where('reference_type', 'sale')
        ->where('reference_id', (int) $sale->id)
        ->where('series_role', 'control')
        ->orderBy('id')
        ->first();

    $serieControl = DB::table('fiscal_series')->where('id', (int) $reservaControl->series_id)->first();

    $controlEsperado = $serieControl->control_identifier.'-'.str_pad(
        (string) $reservaControl->number,
        (int) $serieControl->sequence_length,
        '0',
        STR_PAD_LEFT
    );

    expect((string) $control)->toBe($controlEsperado);

    // 4. Y la serie de control avanza UNA vez por venta: no se gastan dos.
    expect((int) DB::table('fiscal_series')
        ->where('id', (int) $reservaControl->series_id)
        ->value('next_number'))->toBe((int) $reservaControl->number + 1);
});

/**
 * F3-16 — el comando NOMBRA el comprobante emitido con sus dos numeros.
 *
 * REGLA que fija: *una costura que no se puede leer no es una costura*. El
 * comando enseña el documento emitido con su numero y su numero de control:
 * el que lo lee ve el comprobante, no solo la reserva.
 */
test('test_el_comando_nombra_el_comprobante_emitido_con_sus_dos_numeros', function () {
    config(['fiscal.emission_enabled' => true]);

    $codigo = Artisan::call('ops:smoke-sale');
    $salida = Artisan::output();

    $sale = Sale::query()->latest('id')->first();
    $documento = DB::table('fiscal_documents')->where('id', (int) $sale->fiscal_document_id)->first();

    $control = DB::table('fiscal_document_control_assignments')
        ->where('fiscal_document_id', (int) $documento->id)
        ->value('control_number');

    expect($codigo)->toBe(0)
        // El numero del documento, tal y como se reservo.
        ->and($salida)->toContain((string) $sale->invoice_no)
        // Y el numero de control del COMPROBANTE.
        ->and($salida)->toContain((string) $control)
        // Y la palabra que dice que el documento esta emitido.
        ->and($salida)->toContain('emitido');
});

/**
 * F3-16 — el TICKET se encola, como en la caja.
 *
 * REGLA que fija: *el ticket se encola al cobrar*. El destino sembrado es el
 * UNICO activo de la tienda, asi que el encolado no tiene que elegir: el
 * trabajo nace en la cola con sus bytes congelados, y el agente LAN lo
 * escribe.
 */
test('test_el_ticket_de_la_venta_de_prueba_se_encola_contra_el_destino_de_la_tienda', function () {
    config(['fiscal.emission_enabled' => true]);

    $this->artisan('ops:smoke-sale')->assertExitCode(0);

    $sale = Sale::query()->latest('id')->first();

    $trabajo = PrintJob::query()->orderBy('id')->first();

    expect($trabajo)->not->toBeNull('La venta de prueba no encolo ningun ticket.')
        ->and((string) $trabajo->status)->toBe('queued')
        ->and((int) $trabajo->store_id)->toBe((int) $sale->store_id);

    // 1. Y el trabajo va contra el DESTINO de la tienda.
    $destino = DB::table('print_targets')->where('id', (int) $trabajo->print_target_id)->first();

    expect($destino)->not->toBeNull()
        ->and((int) $destino->store_id)->toBe((int) $sale->store_id)
        ->and((string) $destino->transport)->toBe('lan_agent');

    // 2. Y los BYTES estan congelados: un trabajo sin bytes no lo puede
    //    imprimir el agente.
    $bytes = (string) $trabajo->payload_bytes;

    expect($bytes)->not->toBe('')
        ->and((string) $trabajo->payload_sha256)->toBe(hash('sha256', $bytes));
});

/**
 * F3-16 — con el interruptor APAGADO no hay borrador, ni documento, ni ticket.
 *
 * REGLA que fija: *el interruptor manda, y no un `false` escrito a mano*. Con
 * la emision apagada la venta reserva su numero y no deja borrador: una
 * emision que no ocurre no deja trabajo pendiente.
 */
test('test_con_el_interruptor_apagado_la_venta_no_deja_borrador_ni_documento', function () {
    config(['fiscal.emission_enabled' => false]);

    $this->artisan('ops:smoke-sale')->assertExitCode(0);

    $sale = Sale::query()->latest('id')->first();

    expect($sale)->not->toBeNull()
        ->and($sale->fiscal_document_id)->toBeNull('Con la emision apagada hay documento.');

    expect(DB::table('fiscal_documents')->count())->toBe(0)
        ->and(DB::table('print_jobs')->count())->toBe(0);
});
