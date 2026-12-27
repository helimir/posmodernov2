<?php

use App\Mail\ReceiptDeliveryMail;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\ReceiptFixture;

/**
 * F3-12 — el REPRODUCTOR de la entrega del comprobante.
 *
 * REGLA que fija: *el hueco del proceso muerto entre la emision y el envio se
 * cierra con UN reproductor*.
 *
 * Y UN SOLO, como `ops:emit-fiscal`: dos reproductores del mismo trabajo son
 * el mismo trabajo hecho dos veces. Su criterio es UNO: los comprobantes
 * EMITIDOS cuya entrega no esta ACUSADA (o no hay acuse, o el acuse no dice
 * `sent`), y con un destinatario al que escribir.
 *
 * Y LA SEGUNDA PASADA NO VUELVE A ENVIAR: un comprobante ya entregado esta
 * entregado, y reenviarlo sin que nadie lo pida es mandar el correo dos
 * veces.
 */
beforeEach(function () {
    Mail::fake();

    config(['app.url' => 'https://tienda.test', 'fiscal.delivery_enabled' => true]);

    $this->escenario = PosFixture::escenario();
    $this->cliente = ReceiptFixture::clienteConCorreo($this->escenario['store_id']);
});

/**
 * F3-12 — el reproductor entrega el comprobante emitido que no tiene acuse.
 *
 * REGLA que fija: *el proceso puede morir entre la emision y el envio*. El
 * comprobante quedo emitido, el cliente no recibio nada, y no hay nada que
 * lo recuerde: el correo se perdio en silencio. El reproductor lo encuentra y
 * lo manda.
 */
test('test_el_reproductor_entrega_el_comprobante_emitido_sin_entrega', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    // 1. El comprobante esta EMITIDO y NO hay acuse: el proceso murio.
    expect(DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->where('document_id', $documentId)
        ->count())->toBe(0);

    $this->artisan('ops:deliver-receipts')->assertSuccessful();

    // 2. Y ahora esta ENTREGADO, con su acuse (el de la tabla general).
    $acuse = DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->where('document_id', $documentId)
        ->where('message_type', 'receipt')
        ->first();

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('sent')
        ->and((string) $acuse->address)->toBe('cliente@comprobante.test');

    Mail::assertSent(ReceiptDeliveryMail::class, 1);
});

/**
 * F3-12 — la segunda pasada NO vuelve a enviar.
 *
 * REGLA que fija: *un comprobante ya entregado esta entregado*. El
 * reproductor se puede pasar cada cinco minutos: si reenviara cada vez, el
 * cliente recibiria el mismo comprobante indefinidamente.
 */
test('test_la_segunda_pasada_del_reproductor_no_vuelve_a_enviar', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    $this->artisan('ops:deliver-receipts')->assertSuccessful();

    Mail::assertSent(ReceiptDeliveryMail::class, 1);

    // 2. Y la segunda pasada.
    $this->artisan('ops:deliver-receipts')->assertSuccessful();

    Mail::assertSent(ReceiptDeliveryMail::class, 1);

    $acuse = DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->where('document_id', $documentId)
        ->where('message_type', 'receipt')
        ->first();

    expect((int) $acuse->attempts)->toBe(1);
});

/**
 * F3-12 — el reproductor DICE que encolo, no que entrego.
 *
 * REGLA que fija: *el comando dice lo que paso*. Encolar un correo no es
 * entregarlo: el transporte todavia no ha dicho nada, y un "entregado" en la
 * salida del comando seria una mentira que nadie podria comprobar.
 */
test('test_el_reproductor_dice_que_encolo_y_no_que_entrego', function () {
    ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    $codigo = Artisan::call('ops:deliver-receipts');

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('encolado')
        ->and($salida)->not->toContain('entregado');
});

/**
 * F3-12 — un comprobante SIN DESTINATARIO no se entrega ni se reintenta.
 *
 * REGLA que fija: *sin correo no hay entrega*. El consumidor final no tiene
 * correo, y un correo a una direccion inventada es peor que no enviar nada:
 * el reproductor no escribe acuse de una entrega que no ocurrio.
 */
test('test_un_comprobante_sin_destinatario_no_se_entrega', function () {
    $clienteSinCorreo = ReceiptFixture::clienteConCorreo($this->escenario['store_id'], null);

    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $clienteSinCorreo->id);

    $this->artisan('ops:deliver-receipts')->assertSuccessful();

    expect(DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->where('document_id', $documentId)
        ->count())->toBe(0);

    Mail::assertNothingSent();
});
