<?php

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Fiscal\ReceiptDelivery;
use App\Mail\ReceiptDeliveryMail;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\ReceiptFixture;

/**
 * F3-12 — la ENTREGA del comprobante al cliente.
 *
 * REGLA que fija: *la entrega se dispara CUANDO EL DOCUMENTO SE EMITE, y lo
 * que se entrega es al cliente*.
 *
 * Y NO EN EL COBRO: un borrador no es un comprobante, y un borrador no se
 * entrega. La costura es la emision (`FiscalIssuanceCoordinator`), que es
 * donde el documento pasa a existir como comprobante.
 *
 * Y EL ACUSE DICE LO QUE SABE: `sent` (el transporte lo acepto) y NUNCA
 * `delivered`, porque no hay confirmacion de entrega: el transportador por
 * defecto es el registro, y un `delivered` sin confirmacion es una mentira.
 *
 * Y EL ACUSE ES EL DE TODOS (F3-76): el comprobante se entrega con el acuse
 * GENERAL (`document_deliveries`), con su tipo de documento
 * (`fiscal_document`) y su tipo de mensaje (`receipt`). No hay una segunda
 * tabla de acuse.
 */
beforeEach(function () {
    Mail::fake();

    config(['fiscal.emission_enabled' => true, 'fiscal.delivery_enabled' => true]);

    $this->escenario = PosFixture::escenario();
    $this->cliente = ReceiptFixture::clienteConCorreo($this->escenario['store_id']);
    $this->usuario = PosFixture::usuario($this->escenario['store_id']);
});

/**
 * El ACUSE del comprobante: el de la tabla GENERAL, con sus cuatro ejes.
 *
 * @param  string  $messageType  El tipo de mensaje (`receipt` o un reenvio).
 */
function acuse_del_comprobante(int $documentId, string $messageType = 'receipt'): ?object
{
    return DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->where('document_id', $documentId)
        ->where('message_type', $messageType)
        ->first();
}

/**
 * El pedido de una venta de dos unidades a 25, con su pago y su cliente.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_con_cliente(array $escenario, int $customerId): array
{
    return [
        'customer_id' => $customerId,
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ];
}

/**
 * F3-12 — la entrega se dispara cuando el comprobante se EMITE.
 *
 * REGLA que fija: *el comprobante emitido se entrega*. El cobro deja la
 * venta con su borrador; la emision lo convierte en comprobante; y la
 * entrega es lo que pasa despues. El acuse queda escrito, y dice `sent`.
 */
test('test_la_entrega_se_dispara_cuando_el_comprobante_se_emite', function () {
    $respuesta = $this->actingAs($this->usuario)
        ->postJson('/caja/cobrar', pedido_con_cliente($this->escenario, (int) $this->cliente->id));

    $respuesta->assertCreated()->assertJsonPath('fiscal.status', 'issued');

    $documentId = (int) $respuesta->json('fiscal.document_id');

    // 1. El COMPROBANTE tiene su token publico: se acuña con el borrador,
    //    porque el QR va impreso en el papel.
    $documento = DB::table('fiscal_documents')->where('id', $documentId)->first();

    expect((string) $documento->public_token)->not->toBe('');

    // 2. Y la ENTREGA quedo ACUSADA, en la tabla GENERAL del acuse.
    $acuse = acuse_del_comprobante($documentId);

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('sent')
        ->and((string) $acuse->address)->toBe('cliente@comprobante.test')
        ->and($acuse->sent_at)->not->toBeNull();

    // 3. Y el acuse NUNCA dice `delivered`: no hay confirmacion de entrega.
    expect($acuse->delivered_at)->toBeNull()
        ->and((string) $acuse->status)->not->toBe('delivered');

    // 4. Y el CORREO salio.
    Mail::assertSent(ReceiptDeliveryMail::class, 1);

    // 5. Y NO HAY DOS TABLAS DE ACUSE: la del comprobante ya no existe.
    expect(Schema::hasTable('fiscal_document_deliveries'))->toBeFalse();
});

/**
 * F3-12 — sin correo NO se intenta la entrega, y el resultado lo dice.
 *
 * REGLA que fija: *un acuse que no describe ninguna entrega es peor que un
 * error*. El consumidor final no tiene correo (`sales.final_consumer_document`
 * es su documento, no su direccion), y un cliente sin correo tampoco. En ese
 * caso NO se escribe acuse: no hubo entrega que acusar. Y el RESULTADO lo
 * dice, para que quien lo pregunta sepa que no se envio nada.
 */
test('test_sin_correo_no_se_intenta_la_entrega_y_el_resultado_lo_dice', function () {
    $clienteSinCorreo = ReceiptFixture::clienteConCorreo($this->escenario['store_id'], null);

    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $clienteSinCorreo->id);

    $resultado = app(ReceiptDelivery::class)->schedule($documentId);

    // 1. El resultado dice que NO HAY DESTINATARIO.
    expect($resultado->status)->toBe('no_recipient')
        ->and($resultado->address)->toBeNull()
        ->and($resultado->message)->not->toBeNull();

    // 2. Y no hay ACUSE: no hubo entrega.
    expect(DB::table('document_deliveries')
        ->where('document_type', 'fiscal_document')
        ->where('document_id', $documentId)
        ->count())->toBe(0);

    // 3. Y no se ha enviado ningun correo.
    Mail::assertNothingSent();
});

/**
 * F3-12 — un BORRADOR no se entrega.
 *
 * REGLA que fija: *un borrador no es un comprobante*. Se entrega el
 * comprobante emitido; el borrador es el mensaje del outbox, y un mensaje no
 * se entrega.
 */
test('test_un_borrador_no_se_entrega', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id, 'draft');

    $resultado = app(ReceiptDelivery::class)->schedule($documentId);

    expect($resultado->status)->toBe('not_issued')
        ->and(DB::table('document_deliveries')
            ->where('document_type', 'fiscal_document')
            ->where('document_id', $documentId)
            ->count())->toBe(0);

    Mail::assertNothingSent();
});

/**
 * F3-12 — un fallo de la entrega NO es un fallo de la emision.
 *
 * REGLA que fija: *la venta cobrada no se pierde por un correo que no sale*.
 * El comprobante ya esta emitido y su control ya esta asignado: si la
 * entrega falla (la cola esta caida), el fallo NO se propaga a la emision,
 * porque la emision fue correcta. Y el comprobante queda SIN ACUSE, que es
 * exactamente lo que el reproductor recoge.
 */
test('test_un_fallo_de_la_entrega_no_falla_la_emision', function () {
    // El BUS que falla: la cola esta caida.
    $busCaido = new class implements Dispatcher
    {
        public function dispatch($command)
        {
            throw new RuntimeException('La cola esta caida.');
        }

        public function dispatchSync($command, $handler = null)
        {
            return $this->dispatch($command);
        }

        public function dispatchNow($command, $handler = null)
        {
            return $this->dispatch($command);
        }

        public function hasCommandHandler($command)
        {
            return true;
        }

        public function getCommandHandler($command)
        {
            return null;
        }

        public function pipeThrough(array $pipes)
        {
            return $this;
        }

        public function map(array $map)
        {
            return $this;
        }
    };

    app()->instance(Dispatcher::class, $busCaido);

    $respuesta = $this->actingAs($this->usuario)
        ->postJson('/caja/cobrar', pedido_con_cliente($this->escenario, (int) $this->cliente->id));

    // 1. La emision SALIO: el comprobante esta emitido y la venta cobrada.
    $respuesta->assertCreated()->assertJsonPath('fiscal.status', 'issued');

    $documentId = (int) $respuesta->json('fiscal.document_id');

    expect(DB::table('fiscal_documents')->where('id', $documentId)->value('status'))->toBe('issued')
        ->and(DB::table('sales')->where('fiscal_document_id', $documentId)->value('status'))->not->toBe('fiscal_failed');

    // 2. Y la entrega quedo PENDIENTE: sin acuse, que es lo que el
    //    reproductor recoge.
    $acuse = acuse_del_comprobante($documentId);

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('pending');
});

/**
 * F3-12 — un acuse EN CURSO no se re-arma y no se despacha.
 *
 * REGLA que fija: *el mismo comprobante no se manda dos veces*. Un `UPDATE` a
 * pelo re-armaba un acuse que ya estaba en vuelo, y el cliente recibia el
 * mismo correo dos veces. El `UPDATE` esta guardado por el estado de origen,
 * y si no afecta a ninguna fila NO se despacha nada.
 */
test('test_un_acuse_en_curso_no_se_re_arma_y_no_se_despacha', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    // El acuse esta EN CURSO: un trabajo lo tiene, con su lease en vigor.
    $acuseId = DB::table('document_deliveries')->insertGetId([
        'document_type' => 'fiscal_document',
        'document_id' => $documentId,
        'channel' => 'email',
        'message_type' => 'receipt',
        'address' => 'cliente@comprobante.test',
        'status' => 'sending',
        'attempts' => 1,
        'lease_expires_at' => now()->addMinutes(5),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $resultado = app(ReceiptDelivery::class)->schedule($documentId);

    // 1. El resultado dice que esta EN CURSO, y por que.
    expect($resultado->status)->toBe('in_flight')
        ->and($resultado->message)->not->toBeNull()
        ->and($resultado->message)->not->toBe('');

    // 2. Y el acuse NO se ha re-armado: sigue en curso, con su lease.
    $acuse = DB::table('document_deliveries')->where('id', $acuseId)->first();

    expect((string) $acuse->status)->toBe('sending')
        ->and((int) $acuse->attempts)->toBe(1);

    // 3. Y NO se ha enviado ningun correo.
    Mail::assertNothingSent();
});

/**
 * F3-12 — un acuse con el LEASE CADUCADO se vuelve a entregar.
 *
 * REGLA que fija: *un acuse en `sending` no es un callejon sin salida*. Si
 * el proceso muere entre el reclamo y el envio, el lease caduca y el
 * reproductor lo recoge: sin lease, ese comprobante se perdia para siempre.
 */
test('test_un_acuse_con_el_lease_caducado_se_vuelve_a_entregar', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    // El proceso murio EN PLENO ENVIO: el acuse quedo en `sending` y su lease
    // caduco.
    $acuseId = DB::table('document_deliveries')->insertGetId([
        'document_type' => 'fiscal_document',
        'document_id' => $documentId,
        'channel' => 'email',
        'message_type' => 'receipt',
        'address' => 'cliente@comprobante.test',
        'status' => 'sending',
        'attempts' => 1,
        'lease_expires_at' => now()->subMinute(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. El reproductor lo recoge: el acuse no estaba entregado.
    $this->artisan('ops:deliver-receipts')->assertSuccessful();

    // 2. Y el correo sale: el acuse queda enviado.
    Mail::assertSent(ReceiptDeliveryMail::class, 1);

    $acuse = DB::table('document_deliveries')->where('id', $acuseId)->first();

    expect((string) $acuse->status)->toBe('sent')
        ->and((int) $acuse->attempts)->toBe(2);
});

/**
 * F3-12 — un acuse que agota los intentos queda MUERTO, y no se reintenta.
 *
 * REGLA que fija: *los intentos tienen TOPE*. Sin el, un transporte caido
 * reintentaria cada cinco minutos, para siempre. Al tope el acuse queda
 * `dead`: no se reintenta y no se pierde en silencio, queda escrito con su
 * motivo.
 */
test('test_un_acuse_que_agota_los_intentos_queda_muerto_y_el_reproductor_no_lo_reintenta', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    // El acuse ha llegado al TOPE de intentos.
    $acuseId = DB::table('document_deliveries')->insertGetId([
        'document_type' => 'fiscal_document',
        'document_id' => $documentId,
        'channel' => 'email',
        'message_type' => 'receipt',
        'address' => 'cliente@comprobante.test',
        'status' => 'sending',
        'attempts' => DocumentDelivery::MAX_INTENTOS,
        'lease_expires_at' => now()->addMinutes(5),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. El fallo, con los intentos al tope, deja el acuse MUERTO.
    app(DocumentDelivery::class)->marcarFallido($acuseId, 'El transporte no acepto el envio.');

    $acuse = DB::table('document_deliveries')->where('id', $acuseId)->first();

    expect((string) $acuse->status)->toBe('dead')
        ->and((string) $acuse->failure_reason)->toContain('intentos')
        ->and($acuse->failed_at)->not->toBeNull();

    // 2. Y el reproductor NO lo reintenta: un acuse muerto no se toca.
    $this->artisan('ops:deliver-receipts')->assertSuccessful();

    $acuse = DB::table('document_deliveries')->where('id', $acuseId)->first();

    expect((string) $acuse->status)->toBe('dead')
        ->and((int) $acuse->attempts)->toBe(DocumentDelivery::MAX_INTENTOS);

    // 3. Y no se ha enviado ningun correo.
    Mail::assertNothingSent();
});

/**
 * F3-12 — el correo lleva el enlace de consulta y los datos del comprobante, y
 * NO lleva adjunto.
 *
 * REGLA que fija: *el correo dice QUE es el comprobante y donde se consulta*.
 * Sin la denominacion, el numero, el control y el total, el cliente no sabe
 * que es lo que tiene delante; y sin el enlace, el correo no sirve de nada.
 *
 * Y SIN ADJUNTO: no hay motor de PDF en este sistema (el "PDF" es imprimir
 * desde el navegador, como el Z y el comprobante), asi que un adjunto seria
 * un fichero que nadie puede generar.
 */
test('test_el_correo_lleva_el_enlace_de_consulta_y_los_datos_del_comprobante', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], (int) $this->cliente->id);

    app(ReceiptDelivery::class)->schedule($documentId);

    Mail::assertSent(ReceiptDeliveryMail::class, function (ReceiptDeliveryMail $correo): bool {
        // 1. Los DATOS del comprobante.
        expect($correo->documentNumber)->toBe('9001')
            ->and($correo->controlNumber)->toBe('00-00009001')
            ->and($correo->total)->toBe('58.0000')
            ->and($correo->denomination)->not->toBe('');

        // 2. Y el ENLACE de consulta.
        expect($correo->consultationUrl)->toContain('/comprobante/');

        // 3. Y SIN ADJUNTO: no hay motor de PDF.
        expect($correo->attachments)->toBe([])
            ->and($correo->rawAttachments)->toBe([])
            ->and($correo->diskAttachments)->toBe([]);

        // 4. Y el cuerpo lleva el enlace.
        expect($correo->render())->toContain($correo->consultationUrl);

        return true;
    });
});
