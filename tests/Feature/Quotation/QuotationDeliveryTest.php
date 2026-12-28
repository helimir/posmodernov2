<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Quotation\QuotationDelivery;
use App\Domain\Quotation\QuotationDocument;
use App\Jobs\DeliverQuotationMail;
use App\Mail\QuotationMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-77 — EL CORREO DE LA COTIZACION DEJA ACUSE.
 *
 * REGLA que fija este fichero: *cuando el correo de una cotizacion sale, hay
 * una fila que dice si el TRANSPORTE lo acepto, y con que resultado*.
 *
 * Y POR QUE: sin esa fila, un correo que se perdio se pierde en SILENCIO, y
 * uno que llego no se puede distinguir de uno que no. La cotizacion es el
 * documento que el NEGOCIO le ofrece al cliente: que el correo saliera o no
 * es un hecho del negocio, no una anecdote de la cola.
 *
 * Y EL ACUSE ES EL GENERAL (`document_deliveries`): una fila por (documento,
 * canal, mensaje). El correo de la cotizacion no inventa una tabla ni una
 * clase de acuse: adopta la que ya hay.
 *
 * Y EL CORREO NO ES LA PUERTA: si el transporte lo rechaza, la cotizacion
 * SIGUE EXISTIENDO (el correo es un efecto, no el documento) y el fallo queda
 * en el acuse, no en un 500.
 *
 * Y EL REENVIO ES UN SEGUNDO MENSAJE: un acuse resuelto es un HECHO, y la
 * base de datos prohibe editarlo. Por eso el reenvio abre su propia fila.
 */

/**
 * Los PERMISOS que hacen falta para sacar la cotizacion por correo.
 *
 * Y SON LOS DE LA F3-51: la puerta es `quotation.print`, la que ya saca la
 * cotizacion de la tienda. No se inventa un permiso nuevo.
 *
 * @return list<string>
 */
function acuse_permisos(): array
{
    return [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ];
}

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function acuse_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('acuse-de-cotizacion-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * La COTIZACION con su cliente con correo, y su id.
 *
 * @return array{quotation_id: int}
 */
function acuse_cotizacion(mixed $test, User $usuario, array $escenario, string $correo): array
{
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del acuse');

    DB::table('customers')->where('id', $clienteId)->update(['email' => $correo]);

    $respuesta = $test->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
            ->modify('+1 day')
            ->format('Y-m-d'),
        'lines' => [[
            'product_id' => $escenario['product_id'],
            'quantity' => '2',
            'unit_price' => '25.0000',
            'discount' => '0.0000',
        ]],
    ]);

    $respuesta->assertCreated();

    return ['quotation_id' => (int) $respuesta->json('id')];
}

/**
 * EL ACUSE de una cotizacion, por su tipo de mensaje.
 */
function acuse_de(int $quotationId, string $messageType): ?object
{
    return DB::table('document_deliveries')
        ->where('document_type', QuotationDelivery::TIPO_DOCUMENTO)
        ->where('document_id', $quotationId)
        ->where('channel', DocumentDelivery::CANAL_CORREO)
        ->where('message_type', $messageType)
        ->first();
}

/**
 * EL CORREO DE LA COTIZACION DEJA UNA FILA DE ACUSE QUE DICE SI EL
 * TRANSPORTE LO ACEPTO.
 *
 * REGLA que fija: *el acuse dice lo que el TRANSPORTE dice*. `sent` es lo
 * unico que se sabe (el transporte lo acepto): NUNCA `delivered`, porque no
 * hay confirmacion de entrega y un acuse que la da sin saberlo es una
 * mentira.
 */
test('test_el_correo_de_la_cotizacion_deja_una_fila_de_acuse_que_dice_que_el_transporte_lo_acepto', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'cliente@acuse.test');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo')
        ->assertStatus(202);

    // 1. EL ACUSE esta, y dice que el TRANSPORTE lo acepto.
    $acuse = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE);

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('sent')
        ->and((string) $acuse->address)->toBe('cliente@acuse.test')
        ->and($acuse->sent_at)->not->toBeNull();

    // 2. Y NUNCA dice `delivered`: no hay confirmacion de entrega.
    expect($acuse->delivered_at)->toBeNull()
        ->and((string) $acuse->status)->not->toBe('delivered');
});

/**
 * EL TIPO DE DOCUMENTO DEL ACUSE APUNTA A LA FILA DE LA COTIZACION.
 *
 * REGLA que fija: *el tipo de documento es el puntero a una fila que
 * EXISTE*. El acuse general no sabe de cotizaciones: sabe de una fila de la
 * que habla un `document_type` y un `document_id`, y ese par tiene que
 * apuntar a una cotizacion de verdad.
 */
test('test_el_tipo_de_documento_del_acuse_apunta_a_la_fila_de_la_cotizacion', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'puntero@acuse.test');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo')
        ->assertStatus(202);

    // 1. El tipo de documento es el de la COTIZACION (la tabla `quotations`).
    expect(QuotationDelivery::TIPO_DOCUMENTO)->toBe('quotation');

    // 2. Y el par (tipo, id) APUNTA a una fila que existe.
    $acuse = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE);

    expect($acuse)->not->toBeNull()
        ->and((int) $acuse->document_id)->toBe($cotizacion['quotation_id'])
        ->and(DB::table('quotations')->where('id', (int) $acuse->document_id)->exists())->toBeTrue();
});

/**
 * EL CORREO ES UN TRABAJO EN COLA: NO SE ENVIA EN LA PETICION.
 *
 * REGLA que fija: *el correo sale por la cola*. Una peticion de la tienda no
 * puede depender de un servidor de correo: si el transporte esta caido, la
 * peticion caeria con el.
 */
test('test_el_correo_de_la_cotizacion_es_un_trabajo_en_cola_y_no_un_envio_en_la_peticion', function () {
    Mail::fake();

    Queue::fake();

    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'cola@acuse.test');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo')
        ->assertStatus(202);

    // 1. El TRABAJO esta en la cola.
    Queue::assertPushed(DeliverQuotationMail::class, 1);

    // 2. Y no se ha enviado NINGUN correo: la peticion no espera al servidor
    //    de correo.
    Mail::assertNothingSent();

    // 3. Y EL ACUSE YA ESTA ESCRITO, en espera: si el proceso muere entre
    //    escribir el acuse y encolar el trabajo, el acuse queda y dice que el
    //    correo no ha salido. Un acuse escrito despues del envio seria un
    //    acuse que no puede existir.
    $acuse = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE);

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('pending')
        ->and((int) $acuse->attempts)->toBe(0);
});

/**
 * SI EL TRANSPORTE RECHAZA EL CORREO, LA COTIZACION SIGUE EXISTIENDO Y EL
 * FALLO QUEDA EN EL ACUSE.
 *
 * REGLA que fija: *el correo NO es la puerta*. El correo es un EFECTO de la
 * cotizacion, no la cotizacion misma: un correo que no sale no puede tirar la
 * oferta. Y el fallo no es un 500: queda en la fila del acuse, con su motivo.
 */
test('test_si_el_transporte_rechaza_el_correo_la_cotizacion_sigue_existiendo_y_el_fallo_queda_en_el_acuse', function () {
    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'caido@acuse.test');

    // EL TRANSPORTE CAIDO.
    Mail::fake();

    Mail::shouldReceive('to')->andThrow(new RuntimeException('El transporte no acepto el envio.'));

    $respuesta = $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo');

    // 1. La PUERTA responde bien: la cotizacion no se deshace.
    $respuesta->assertStatus(202);

    expect(DB::table('quotations')->where('id', $cotizacion['quotation_id'])->exists())->toBeTrue();

    // 2. Y el fallo esta en el ACUSE, con su motivo.
    $acuse = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE);

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('failed')
        ->and((string) $acuse->failure_reason)->toContain('El transporte no acepto el envio.');
});

/**
 * EL REENVIO ES UN SEGUNDO MENSAJE, CON SU PROPIA FILA.
 *
 * REGLA que fija: *un acuse resuelto es un HECHO, y la base de datos
 * prohibe editarlo*. Por eso el reenvio NO re-arma el acuse del primer envio:
 * abre otro, con su propio tipo de mensaje, y el anterior se queda como
 * esta. Asi el historico dice las DOS cosas: que salio, y que se volvio a
 * mandar.
 */
test('test_el_reenvio_del_correo_de_la_cotizacion_es_un_segundo_mensaje_con_su_propia_fila', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'reenvio@acuse.test');

    // 1. El PRIMER envio.
    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo')
        ->assertStatus(202);

    Mail::assertSent(QuotationMail::class, 1);

    // 2. Y el REENVIO: vuelve a salir.
    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo')
        ->assertStatus(202);

    Mail::assertSent(QuotationMail::class, 2);

    // 3. Y el acuse del PRIMER envio sigue como estaba: es un hecho.
    $primero = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE);

    expect($primero)->not->toBeNull()
        ->and((string) $primero->status)->toBe('sent')
        ->and((int) $primero->attempts)->toBe(1);

    // 4. Y el reenvio tiene SU acuse, con su propio tipo de mensaje.
    $reenvio = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE_REENVIO.'_1');

    expect($reenvio)->not->toBeNull()
        ->and((string) $reenvio->status)->toBe('sent')
        ->and((int) $reenvio->attempts)->toBe(1)
        ->and((string) $reenvio->address)->toBe('reenvio@acuse.test');
});

/**
 * EL MODELO DE LA COTIZACION LO COMPOSE EL DOMINIO.
 *
 * REGLA que fija: *el modelo del documento se compone DESDE LA FILA, y lo
 * compone el DOMINIO*. El papel, el correo y el reproductor tienen que decir
 * lo mismo, y solo hay una pieza que lo dice.
 *
 * Y POR QUE: el modelo vivia dentro del controlador que dibuja el papel, y un
 * REPRODUCTOR no puede leer un controlador. Para poder volver a mandar el
 * correo de una cotizacion, el modelo tiene que poder componerse sin la
 * puerta.
 */
test('test_el_modelo_de_la_cotizacion_lo_compone_el_dominio_desde_la_fila', function () {
    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'modelo@acuse.test');

    $modelo = app(QuotationDocument::class)->model($cotizacion['quotation_id']);

    // 1. EL MODELO DICE LO QUE DICE LA FILA: su numero, su cliente y su
    //    total (el del motor de impuestos).
    expect($modelo->referenceNo)->toBe('COT-000001')
        ->and($modelo->customerName)->toBe('Cliente del acuse')
        ->and($modelo->grandTotal)->toBe('58.0000')
        ->and($modelo->currencyCode)->not->toBe('')
        ->and($modelo->storeName)->not->toBe('');
});

/**
 * UNA COTIZACION QUE NO EXISTE NO TIENE MODELO, Y EL DOMINIO LO DICE CON UN
 * CODIGO.
 *
 * REGLA que fija: *el dominio habla CODIGOS*. La frase vive en el catalogo y
 * el borde la resuelve; el dominio no escribe frases.
 */
test('test_una_cotizacion_que_no_existe_no_tiene_modelo_y_el_fallo_lleva_el_codigo', function () {
    $escenario = PosFixture::escenario();

    $fallo = null;

    try {
        app(QuotationDocument::class)->model(999999);
    } catch (DomainException $e) {
        $fallo = $e;
    }

    expect($fallo)->toBeInstanceOf(DomainException::class)
        ->and($fallo?->errorCode())->toBe(DomainErrorCode::QUOTATION_INEXISTENTE);
});

/**
 * EL CORREO SE COMPOSE AL ENVIARLO, NO AL ENCOLARLO.
 *
 * REGLA que fija: *el trabajo lleva solo el ACUSE, y compone el correo al
 * salir*. Y POR QUE: el reproductor tiene que poder volver a mandar el
 * correo de una cotizacion, y un trabajo que exige el modelo en su carga
 * util no se puede reencolar sin el. Y un modelo congelado en el momento del
 * encolado es una foto: el correo sale con lo que se compone al enviar.
 */
test('test_el_correo_de_la_cotizacion_se_compone_al_enviarlo_y_no_al_encolarlo', function () {
    Mail::fake();

    Queue::fake();

    $escenario = PosFixture::escenario();

    $usuario = acuse_usuario($escenario, acuse_permisos());

    $cotizacion = acuse_cotizacion($this, $usuario, $escenario, 'compuesto@acuse.test');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$cotizacion['quotation_id'].'/correo')
        ->assertStatus(202);

    // EL CLIENTE CAMBIA entre el encolado y el envio: la oferta es la misma,
    // el nombre del cliente no.
    DB::table('customers')
        ->where('id', (int) DB::table('quotations')->where('id', $cotizacion['quotation_id'])->value('customer_id'))
        ->update(['name' => 'Cliente del correo nuevo']);

    // Y EL TRABAJO SALE AHORA.
    $trabajo = Queue::pushed(DeliverQuotationMail::class)->first();

    $trabajo->handle(app(DocumentDelivery::class), app(QuotationDocument::class));

    // 1. EL CORREO DICE EL NOMBRE NUEVO: se compuso al enviarlo.
    Mail::assertSent(QuotationMail::class, 1);

    Mail::assertSent(QuotationMail::class, function (QuotationMail $correo): bool {
        return $correo->recipientName === 'Cliente del correo nuevo';
    });

    // 2. Y EL ACUSE LO DICE: el transporte lo acepto.
    $acuse = acuse_de($cotizacion['quotation_id'], QuotationDelivery::TIPO_MENSAJE);

    expect((string) $acuse->status)->toBe('sent');
});
