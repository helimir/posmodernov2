<?php

use App\Domain\Fiscal\ReceiptDelivery;
use App\Mail\ReceiptDeliveryMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\ReceiptFixture;

/**
 * F3-12 — el REENVIO del comprobante al cliente.
 *
 * REGLA que fija: *enviar el comprobante es un ACTO, y ver el comprobante es
 * otro*. Ver el comprobante es `receipt.read` (ya existe); enviarlo es
 * `receipt.deliver`, y por eso tiene su propio permiso: quien mira el
 * comprobante no puede, por el hecho de mirarlo, mandarlo por correo.
 *
 * Y EL REENVIO ES UN ACTO EXPLICITO: el comprobante ya se entrego (o se
 * intento), y el cliente dice que no le llegó. Volver a mandarlo es una
 * decision de quien esta en el mostrador, y queda en el acuse como un
 * intento mas.
 */
beforeEach(function () {
    Mail::fake();

    config(['app.url' => 'https://tienda.test', 'fiscal.delivery_enabled' => true]);

    PermissionFixture::catalogo();

    $this->escenario = PosFixture::escenario();
    $this->cliente = ReceiptFixture::clienteConCorreo($this->escenario['store_id']);
});

/**
 * Una VENTA cobrada con su comprobante emitido y su cliente.
 *
 * @return array{sale_id: int, document_id: int}
 */
function venta_con_comprobante(int $storeId, ?int $customerId): array
{
    $saleId = (int) DB::table('sales')->insertGetId([
        'store_id' => $storeId,
        'customer_id' => $customerId,
        'invoice_no' => 'ENT-0001',
        'sale_date' => PosFixture::businessDate($storeId),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $documentId = ReceiptFixture::documento($storeId, $customerId);

    DB::table('sales')->where('id', $saleId)->update([
        'fiscal_document_id' => $documentId,
        'updated_at' => now(),
    ]);

    return ['sale_id' => $saleId, 'document_id' => $documentId];
}

/**
 * F3-12 — reenviar el comprobante EXIGE su propio permiso.
 *
 * REGLA que fija: *ver el comprobante no es enviarlo*. Con `receipt.read` se
 * abre el comprobante; sin `receipt.deliver` no se manda por correo. Y el
 * permiso se comprueba EN EL SERVIDOR: el boton que se oculta en la interfaz
 * es una cortesia.
 */
test('test_reenviar_el_comprobante_necesita_el_permiso_de_entrega', function () {
    $rol = PermissionFixture::rol('lector-de-comprobantes', ['sales.read', 'receipt.read']);

    $lector = PermissionFixture::usuario($rol, $this->escenario['store_id']);

    $venta = venta_con_comprobante($this->escenario['store_id'], (int) $this->cliente->id);

    $this->actingAs($lector)
        ->postJson('/ventas/'.$venta['sale_id'].'/comprobante/entrega', [])
        ->assertForbidden();

    // Y no se ha enviado ningun correo.
    Mail::assertNothingSent();

    expect(DB::table('fiscal_document_deliveries')
        ->where('fiscal_document_id', $venta['document_id'])
        ->count())->toBe(0);
});

/**
 * F3-12 — con el permiso, el comprobante se vuelve a enviar.
 *
 * REGLA que fija: *el reenvio es un intento mas, y queda en el acuse*. El
 * correo sale otra vez, y el acuse cuenta los intentos: un reenvio que no se
 * ve en el acuse es un reenvio que nadie puede defender despues.
 */
test('test_reenviar_el_comprobante_con_el_permiso_lo_vuelve_a_enviar', function () {
    $rol = PermissionFixture::rol('entregador-de-comprobantes', ['sales.read', 'receipt.read', 'receipt.deliver']);

    $entregador = PermissionFixture::usuario($rol, $this->escenario['store_id']);

    $venta = venta_con_comprobante($this->escenario['store_id'], (int) $this->cliente->id);

    // 1. La PRIMERA entrega, la automatica.
    app(ReceiptDelivery::class)->schedule($venta['document_id']);

    Mail::assertSent(ReceiptDeliveryMail::class, 1);

    $acuse = DB::table('fiscal_document_deliveries')
        ->where('fiscal_document_id', $venta['document_id'])
        ->first();

    expect((string) $acuse->status)->toBe('sent')
        ->and((int) $acuse->attempts)->toBe(1);

    // 2. Y el REENVIO: vuelve a salir, y el acuse cuenta el intento.
    $respuesta = $this->actingAs($entregador)
        ->postJson('/ventas/'.$venta['sale_id'].'/comprobante/entrega', []);

    $respuesta->assertOk()
        ->assertJsonPath('delivery.status', 'scheduled');

    Mail::assertSent(ReceiptDeliveryMail::class, 2);

    $acuse = DB::table('fiscal_document_deliveries')
        ->where('fiscal_document_id', $venta['document_id'])
        ->first();

    expect((int) $acuse->attempts)->toBe(2)
        ->and((string) $acuse->status)->toBe('sent');
});

/**
 * F3-12 — un reenvio que topa con una entrega EN CURSO falla con el motivo
 * REAL.
 *
 * REGLA que fija: *un 422 dice POR QUE*. Un motivo generico ("no se pudo
 * entregar el comprobante") no le dice al mostrador que el correo ya esta
 * saliendo: el motivo es el estado real del acuse.
 */
test('test_reenviar_mientras_la_entrega_esta_en_curso_falla_con_el_motivo_real', function () {
    $rol = PermissionFixture::rol('entregador-en-curso', ['sales.read', 'receipt.read', 'receipt.deliver']);

    $entregador = PermissionFixture::usuario($rol, $this->escenario['store_id']);

    $venta = venta_con_comprobante($this->escenario['store_id'], (int) $this->cliente->id);

    // El acuse esta EN CURSO: un trabajo lo tiene, con su lease en vigor.
    DB::table('fiscal_document_deliveries')->insert([
        'fiscal_document_id' => $venta['document_id'],
        'channel' => 'email',
        'address' => 'cliente@comprobante.test',
        'status' => 'sending',
        'attempts' => 1,
        'lease_expires_at' => now()->addMinutes(5),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $respuesta = $this->actingAs($entregador)
        ->postJson('/ventas/'.$venta['sale_id'].'/comprobante/entrega', []);

    $respuesta->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // 1. El motivo dice que la entrega esta EN CURSO.
    expect((string) $respuesta->json('errorMsg'))->toContain('curso');

    // 2. Y no se ha enviado nada: el correo ya esta saliendo.
    Mail::assertNothingSent();

    expect(DB::table('fiscal_document_deliveries')
        ->where('fiscal_document_id', $venta['document_id'])
        ->value('status'))->toBe('sending');
});

/**
 * F3-12 — reenviar un comprobante SIN CORREO falla con un 422 que lo dice.
 *
 * REGLA que fija: *un fallo 422 con `{"errorMsg": ...}`*. No hay destino, y
 * un 422 que dice por que es mas util que un 200 que no envio nada.
 */
test('test_reenviar_un_comprobante_sin_correo_falla_con_un_422_que_lo_dice', function () {
    $rol = PermissionFixture::rol('entregador-sin-correo', ['sales.read', 'receipt.read', 'receipt.deliver']);

    $entregador = PermissionFixture::usuario($rol, $this->escenario['store_id']);

    $clienteSinCorreo = ReceiptFixture::clienteConCorreo($this->escenario['store_id'], null);

    $venta = venta_con_comprobante($this->escenario['store_id'], (int) $clienteSinCorreo->id);

    $this->actingAs($entregador)
        ->postJson('/ventas/'.$venta['sale_id'].'/comprobante/entrega', [])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    Mail::assertNothingSent();
});
