<?php

use App\Domain\Auth\Enums\Permission;
use App\Mail\QuotationMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-51 — LA COTIZACION SE ENTREGA POR CORREO: el aviso con el enlace a su
 * papel.
 *
 * Reglas que fija:
 *
 *  - EL CORREO LLEVA EL ENLACE AL PAPEL, y no un adjunto: este sistema no
 *    tiene motor de PDF (el PDF es el navegador imprimiendo), y un adjunto
 *    seria un fichero que nadie puede generar. Es el mismo criterio que el
 *    correo del comprobante (F3-12).
 *  - EL ENLACE ES UNA URL FIRMADA Y TEMPORAL: la firma es la credencial del
 *    cliente, que no tiene sesion ni permiso, y caduca.
 *  - EL CORREO DICE LAS MISMAS CIFRAS QUE EL PAPEL: las lee el MISMO motor
 *    (`QuotationTemplate`), no una aritmetica aparte.
 *  - SIN CORREO DEL CLIENTE NO SE ENVIA, y quien no puede imprimir tampoco
 *    envia: la puerta es `quotation.print`, la que ya saca la cotizacion de la
 *    tienda. No se inventa un permiso nuevo.
 *
 * Y LA F3-77 CAMBIO EL COMO SE ENVIA, NO SI SE ENVIA: el correo ya no lo
 * encola Laravel (su `Mail::queue()`), sino un TRABAJO PROPIO que reclama el
 * acuse y lo deja escrito. Por eso aqui el correo sale ENVIADO (el trabajo
 * corre en la cola sincrona de la suite) y no ENCOLADO: lo que se comprueba
 * es el mismo correo, con el mismo enlace, para el mismo cliente.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function correo_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('correo-de-cotizacion-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * La FECHA DE VALIDEZ de una cotizacion.
 */
function correo_validez(array $escenario, int $dias = 1): string
{
    return (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
        ->modify('+'.$dias.' day')
        ->format('Y-m-d');
}

/**
 * EMITE una cotizacion en la caja y devuelve su id.
 */
function correo_emite(mixed $test, User $usuario, array $escenario, int $customerId): int
{
    $respuesta = $test->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $customerId,
        'valid_until' => correo_validez($escenario),
        'lines' => [[
            'product_id' => $escenario['product_id'],
            'quantity' => '2',
            'unit_price' => '25.0000',
            'discount' => '0.0000',
        ]],
    ]);

    $respuesta->assertCreated();

    return (int) $respuesta->json('id');
}

/**
 * EL CORREO LLEVA EL ENLACE AL PAPEL, y el enlace abre el papel SIN SESION:
 * la firma es la credencial del cliente.
 */
test('test_la_cotizacion_se_envia_por_correo_con_el_enlace_a_su_papel_y_el_enlace_abre_el_papel_sin_sesion', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();
    $usuario = correo_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del correo');

    DB::table('customers')->where('id', $clienteId)->update(['email' => 'cliente@ejemplo.test']);

    $quotationId = correo_emite($this, $usuario, $escenario, $clienteId);

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/correo')
        // ENCOLADO: el correo sale por la cola, y la respuesta lo dice.
        ->assertStatus(202)
        ->assertJsonPath('queued', true)
        ->assertJsonPath('quotation_id', $quotationId)
        ->assertJsonPath('recipient', 'cliente@ejemplo.test');

    // EL CORREO: al cliente, con el numero, el total del papel y el enlace.
    Mail::assertSent(QuotationMail::class, function (QuotationMail $correo): bool {
        return $correo->hasTo('cliente@ejemplo.test')
            && $correo->referenceNo === 'COT-000001'
            && $correo->total === '58.0000'
            && str_contains($correo->documentUrl, '/cotizaciones/');
    });

    $enviado = Mail::sent(QuotationMail::class)->first();

    // Y EL ENLACE ABRE EL PAPEL SIN SESION: el cliente no tiene usuario.
    $this->get($enviado->documentUrl)
        ->assertOk()
        ->assertSee('COT-000001')
        ->assertSee('Cliente del correo');

    // Y SIN LA FIRMA NO SE ABRE NADA: la firma es la credencial.
    $this->get('/cotizaciones/'.$quotationId.'/publico')->assertForbidden();
});

/**
 * SIN CORREO DEL CLIENTE NO SE ENVIA: una cotizacion que no llega a nadie no
 * es una entrega.
 */
test('test_sin_correo_del_cliente_la_cotizacion_no_se_envia', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();
    $usuario = correo_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente sin correo');

    $quotationId = correo_emite($this, $usuario, $escenario, $clienteId);

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/correo')
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    Mail::assertNothingSent();
});

/**
 * QUIEN NO PUEDE IMPRIMIR NO ENVIA: la puerta es `quotation.print`, la que ya
 * saca la cotizacion de la tienda. No se inventa un permiso nuevo.
 */
test('test_quien_no_puede_imprimir_no_envia_la_cotizacion_por_correo', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();

    $emisor = correo_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $lector = correo_usuario($escenario, [
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del permiso');

    DB::table('customers')->where('id', $clienteId)->update(['email' => 'permiso@ejemplo.test']);

    $quotationId = correo_emite($this, $emisor, $escenario, $clienteId);

    $this->actingAs($lector)
        ->postJson('/cotizaciones/'.$quotationId.'/correo')
        ->assertForbidden();

    Mail::assertNothingSent();
});

/**
 * UNA COTIZACION CANCELADA NO SE ENVIA: la oferta se cerro, y una oferta
 * cerrada no se entrega. La regla vive en el SERVIDOR, no solo en el boton.
 */
test('test_una_cotizacion_cancelada_no_se_envia_por_correo', function () {
    Mail::fake();

    $escenario = PosFixture::escenario();
    $usuario = correo_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
        Permission::QuotationCancel->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cancelada');

    DB::table('customers')->where('id', $clienteId)->update(['email' => 'cancelada@ejemplo.test']);

    $quotationId = correo_emite($this, $usuario, $escenario, $clienteId);

    $this->actingAs($usuario)->postJson('/cotizaciones/'.$quotationId.'/cancelacion', [
        'reason' => 'El cliente no la quiere',
    ]);

    expect((string) DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('cancelled');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/correo')
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    Mail::assertNothingSent();
});
