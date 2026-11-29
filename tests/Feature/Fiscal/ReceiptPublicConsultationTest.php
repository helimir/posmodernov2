<?php

use App\Domain\Fiscal\PublicReceiptToken;
use App\Domain\Fiscal\ReceiptTemplate;
use App\Models\PrintTarget;
use App\Print\EscposRenderer;
use App\Print\ReceiptPrintPayload;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;
use Tests\Fixtures\PrintFixture;
use Tests\Fixtures\ReceiptFixture;

/**
 * F3-12 — la CONSULTA PUBLICA del comprobante fiscal.
 *
 * REGLA que fija: *el comprobante fiscal se consulta por un token opaco, sin
 * sesion y sin permiso*.
 *
 * Y SON DOS PUERTAS PARA UN COMPROBANTE, NO DOS COMPROBANTES: la puerta de la
 * TIENDA (con sesion, con `receipt.read` y con el ambito de la tienda) y la
 * puerta del CLIENTE (con un token y con nada mas). Las dos sirven el MISMO
 * comprobante, con el MISMO blade y el MISMO renderer: un comprobante con dos
 * puertas no puede tener dos contenidos.
 *
 * Y EL TOKEN ES OPACO Y POR DOCUMENTO: no es una URL firmada (que caduca y
 * que hay que volver a pedir) ni un numero de documento (que se adivina). Es
 * una cadena aleatoria, distinta en cada documento, y sin caducidad: el
 * comprobante emitido no caduca (arts. 18.9 y 18.10), asi que su consulta no
 * caduca tampoco.
 */
beforeEach(function () {
    config(['app.url' => 'https://tienda.test']);

    $this->escenario = PosFixture::escenario();
    $this->tokens = app(PublicReceiptToken::class);
});

/**
 * F3-12 — el comprobante se consulta por su token, SIN SESION.
 *
 * REGLA que fija: *la puerta del cliente no pide sesion*. El comprobante es
 * del cliente: lo pide el que lo recibio, no el que esta en el mostrador. Y
 * el mismo comprobante, con el mismo numero, el mismo control y el mismo
 * total.
 */
test('test_el_comprobante_se_consulta_publicamente_sin_sesion', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id']);

    $token = $this->tokens->ensure($documentId);

    $respuesta = $this->get('/comprobante/'.$token);

    $respuesta->assertOk();

    // 1. El MISMO comprobante: el numero, el control y el total.
    expect($respuesta->getContent())
        ->toContain('N&#186; 9001')
        ->toContain('N&#186; Control 00-00009001')
        ->toContain('Total: 58.0000');

    // 2. Y SIN el enlace a las ventas: el cliente no tiene ventas, y un
    //    enlace a una pantalla que no puede ver es un enlace roto.
    expect($respuesta->getContent())->not->toContain('Back to sales');
});

/**
 * F3-12 — un token que no existe es un 404.
 *
 * REGLA que fija: *un token desconocido no se responde*. No se distingue el
 * token que no existe del documento que no se puede ver: los dos son un 404,
 * y ninguno dice que el comprobante exista.
 */
test('test_un_token_desconocido_es_un_404', function () {
    $this->get('/comprobante/token-que-no-existe')
        ->assertNotFound();
});

/**
 * F3-12 — un BORRADOR no se consulta publicamente.
 *
 * REGLA que fija: *un borrador no es un comprobante*. El papel se da cuando el
 * comprobante esta emitido, y la consulta publica tampoco sirve un borrador:
 * el token se acuña con el borrador, pero el borrador no se entrega ni se
 * consulta.
 */
test('test_un_comprobante_que_no_esta_emitido_no_se_consulta_publicamente', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id'], null, 'draft');

    $token = $this->tokens->ensure($documentId);

    $this->get('/comprobante/'.$token)
        ->assertNotFound();
});

/**
 * F3-12 — el token es OPACO, POR DOCUMENTO y SIN CADUCIDAD.
 *
 * REGLA que fija: *el token es una cadena aleatoria por documento*. No
 * encaja con el numero del documento (que se adivina), no es la misma en dos
 * documentos (que haria del token una puerta), y no lleva fecha: el
 * comprobante emitido no caduca, asi que su consulta tampoco.
 */
test('test_el_token_publico_es_opaco_y_distinto_en_cada_comprobante', function () {
    $primero = ReceiptFixture::documento($this->escenario['store_id']);
    $segundo = ReceiptFixture::documento($this->escenario['store_id']);

    $tokenPrimero = $this->tokens->ensure($primero);
    $tokenSegundo = $this->tokens->ensure($segundo);

    // 1. Es opaco: no es el numero del documento ni una fecha.
    expect($tokenPrimero)->not->toContain('9001')
        ->and($tokenPrimero)->not->toMatch('/\d{4}-\d{2}-\d{2}/');

    // 2. Y es DISTINTO en cada documento.
    expect($tokenPrimero)->not->toBe($tokenSegundo);

    // 3. Y el token del documento NO cambia: el papel ya impreso lleva el QR,
    //    y un QR que apunta a otra cosa es un papel que no lleva a ninguna.
    expect($this->tokens->ensure($primero))->toBe($tokenPrimero);
});

/**
 * F3-12 — el QR del comprobante es la URL de la consulta publica, y CABE en
 * el destino de impresion.
 *
 * REGLA que fija: *el QR del papel lleva a la consulta del comprobante*. El
 * `EscposRenderer` RECHAZA el ticket cuyo QR no cabe en el destino (F2-07), y
 * un ticket rechazado es una venta sin papel: por eso el contenido del QR es
 * una URL CORTA y sin parametros, no un comprobante entero.
 */
test('test_el_qr_del_comprobante_es_la_url_de_la_consulta_y_cabe_en_el_destino', function () {
    $documentId = ReceiptFixture::documento($this->escenario['store_id']);

    $token = $this->tokens->ensure($documentId);

    $documento = DB::table('fiscal_documents')->where('id', $documentId)->first();

    // 1. El QR del documento es la URL ABSOLUTA de la consulta.
    expect((string) $documento->qr_content)->toBe('https://tienda.test/comprobante/'.$token)
        ->and((string) $documento->qr_url)->toBe('https://tienda.test/comprobante/'.$token);

    // 2. Y el TICKET lo lleva: el mismo modelo de plantilla alimenta a los
    //    dos renderizadores.
    $plantilla = ReceiptTemplate::fromDocument(app(Connection::class), $documentId);

    expect($plantilla->qrContent)->toBe((string) $documento->qr_content);

    // 3. Y el ESC/POS lo ACEPTA: el contenido cabe en el limite del destino.
    $destino = PrintFixture::destino($this->escenario['store_id']);

    $objetivo = PrintTarget::find($destino['target_id']);

    $payload = ReceiptPrintPayload::fromTemplate($plantilla);

    expect((string) $payload->qrContent)->toBe((string) $documento->qr_content)
        ->and(strlen((string) $payload->qrContent))
        ->toBeLessThanOrEqual((int) $objetivo->max_qr_payload_bytes);

    // 4. Y el renderer NO lo rechaza: el ticket se compone.
    $bytes = app(EscposRenderer::class)->render($objetivo, $payload);

    expect($bytes->bytes)->not->toBe('');
});
