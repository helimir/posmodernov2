<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Quotation\QuotationDelivery;
use App\Mail\QuotationMail;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-78 — EL REPRODUCTOR DEL CORREO DE LA COTIZACION.
 *
 * REGLA que fija este fichero: *LO QUE EL TRANSPORTE NO ACEPTO SE VUELVE A
 * PROBAR SOLO, Y LO QUE YA SALIO NO SE VUELVE A MANDAR*.
 *
 * Y POR QUE: el acuse dice que el correo fallo, y se ve, pero sin un
 * reproductor NADIE lo reintenta: el correo se pierde en silencio. Y al
 * reves, reenviar sin que nadie lo pida es mandar el correo dos veces.
 *
 * Y EL REPRODUCTOR ES IDEMPOTENTE: se puede pasar cada cinco minutos (y dos
 * veces a la vez) y el correo sale UNA vez, porque el reclamo del acuse es
 * atomico.
 *
 * Y EL TOPE DE INTENTOS CUENTA LOS ENVIOS DE VERDAD: una caida de la COLA no
 * es un intento, porque el contador lo sube el RECLAMO, que solo hace el
 * trabajo que va a enviar.
 */

/**
 * Los PERMISOS que hacen falta para sacar la cotizacion por correo.
 *
 * @return list<string>
 */
function reproductor_permisos(): array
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
function reproductor_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('reproductor-de-cotizacion-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * La COTIZACION con su cliente con correo, y su id.
 */
function reproductor_cotizacion(mixed $test, User $usuario, array $escenario, string $correo): int
{
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del reproductor');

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

    return (int) $respuesta->json('id');
}

/**
 * EL ACUSE de la cotizacion, en el estado que se le pida.
 *
 * Y SE ESCRIBE A MANO: el reproductor se prueba con el acuse en el estado que
 * importa (fallido, en curso con el lease vencido, enviado, muerto), y esos
 * estados los produce el TRANSPORTE, no el comando.
 */
function reproductor_acuse(int $quotationId, string $estado, int $intentos, ?DateTimeInterface $lease): int
{
    $columnas = [
        'document_type' => QuotationDelivery::TIPO_DOCUMENTO,
        'document_id' => $quotationId,
        'channel' => DocumentDelivery::CANAL_CORREO,
        'message_type' => QuotationDelivery::TIPO_MENSAJE,
        'address' => 'cliente@reproductor.test',
        'status' => $estado,
        'attempts' => $intentos,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    if ($estado === DocumentDelivery::ESTADO_SENDING) {
        $columnas['lease_expires_at'] = $lease;

        return (int) DB::table('document_deliveries')->insertGetId($columnas);
    }

    if ($estado === DocumentDelivery::ESTADO_SENT) {
        $columnas['sent_at'] = now();

        return (int) DB::table('document_deliveries')->insertGetId($columnas);
    }

    // `failed` y `dead`: el motivo queda escrito, porque un fallo sin motivo
    // no se puede corregir.
    $columnas['failed_at'] = now();
    $columnas['failure_reason'] = 'El transporte no acepto el envio.';

    return (int) DB::table('document_deliveries')->insertGetId($columnas);
}

/**
 * EL ESTADO del acuse, tal como esta en la base.
 */
function reproductor_estado(int $deliveryId): object
{
    return DB::table('document_deliveries')->where('id', $deliveryId)->first();
}

beforeEach(function () {
    Mail::fake();

    config(['app.url' => 'https://tienda.test']);

    $this->escenario = PosFixture::escenario();
    $this->usuario = reproductor_usuario($this->escenario, reproductor_permisos());
});

/**
 * EL REPRODUCTOR RE-ARMA EL ACUSE FALLIDO Y MANDA EL CORREO.
 *
 * REGLA que fija: *lo que el TRANSPORTE no acepto se vuelve a probar*. El
 * acuse queda `failed` con su motivo, a la vista, y sin nadie que lo reintente
 * el correo se pierde en silencio.
 */
test('test_el_reproductor_rearma_el_acuse_fallido_y_manda_el_correo', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'fallido@reproductor.test');

    $acuseId = reproductor_acuse(
        $quotationId,
        DocumentDelivery::ESTADO_FAILED,
        1,
        null
    );

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    // 1. EL ACUSE ESTA ENVIADO: el transporte lo acepto.
    $acuse = reproductor_estado($acuseId);

    expect((string) $acuse->status)->toBe(DocumentDelivery::ESTADO_SENT)
        ->and($acuse->sent_at)->not->toBeNull()
        ->and((int) $acuse->attempts)->toBe(2);

    // 2. Y EL CORREO SALIO, con la cotizacion dentro.
    Mail::assertSent(QuotationMail::class, 1);
});

/**
 * EL REPRODUCTOR NO TOCA EL ACUSE QUE YA SALIO.
 *
 * REGLA que fija: *UN `sent` ES UN HECHO*. El correo ya salio: reenviarlo
 * sin que nadie lo pida es mandar el mismo correo dos veces.
 */
test('test_el_reproductor_no_toca_el_acuse_que_ya_salio', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'enviado@reproductor.test');

    $acuseId = reproductor_acuse(
        $quotationId,
        DocumentDelivery::ESTADO_SENT,
        1,
        null
    );

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    // 1. EL ACUSE SIGUE IGUAL: ni un segundo intento, ni un envio.
    $acuse = reproductor_estado($acuseId);

    expect((string) $acuse->status)->toBe(DocumentDelivery::ESTADO_SENT)
        ->and((int) $acuse->attempts)->toBe(1);

    Mail::assertNothingSent();
});

/**
 * EL REPRODUCTOR NO TOCA EL ACUSE MUERTO.
 *
 * REGLA que fija: *el tope de intentos es el tope*. Un acuse que agoto sus
 * intentos no se reintenta solo: el reenvio es un acto de quien esta en el
 * mostrador.
 */
test('test_el_reproductor_no_toca_el_acuse_muerto', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'muerto@reproductor.test');

    $acuseId = reproductor_acuse(
        $quotationId,
        DocumentDelivery::ESTADO_MUERTO,
        DocumentDelivery::MAX_INTENTOS,
        null
    );

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    // 1. EL ACUSE SIGUE MUERTO, con sus intentos.
    $acuse = reproductor_estado($acuseId);

    expect((string) $acuse->status)->toBe(DocumentDelivery::ESTADO_MUERTO)
        ->and((int) $acuse->attempts)->toBe(DocumentDelivery::MAX_INTENTOS);

    Mail::assertNothingSent();
});

/**
 * EL REPRODUCTOR RE-ARMA EL ACUSE EN CURSO CUYO LEASE CADUCO.
 *
 * REGLA que fija: *el lease es lo que evita que un acuse sea un callejon sin
 * salida*. Si el proceso murio en pleno envio, el lease caduca y el acuse
 * vuelve a estar disponible.
 */
test('test_el_reproductor_rearma_el_acuse_en_curso_cuyo_lease_caduco', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'vencido@reproductor.test');

    $acuseId = reproductor_acuse(
        $quotationId,
        DocumentDelivery::ESTADO_SENDING,
        1,
        now()->subMinute()
    );

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    // 1. EL ACUSE ESTA ENVIADO, y el correo salio.
    $acuse = reproductor_estado($acuseId);

    expect((string) $acuse->status)->toBe(DocumentDelivery::ESTADO_SENT)
        ->and($acuse->lease_expires_at)->toBeNull();

    Mail::assertSent(QuotationMail::class, 1);
});

/**
 * EL REPRODUCTOR NO TOCA EL ACUSE QUE OTRO TRABAJO TIENE.
 *
 * REGLA que fija: *mientras el lease esta en vigor, ese trabajo lo tiene*. El
 * reproductor no lo roba: si lo hiciera, el mismo correo podria salir dos
 * veces.
 */
test('test_el_reproductor_no_toca_el_acuse_que_otro_trabajo_tiene', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'encurso@reproductor.test');

    $acuseId = reproductor_acuse(
        $quotationId,
        DocumentDelivery::ESTADO_SENDING,
        1,
        now()->addMinutes(5)
    );

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    // 1. EL ACUSE SIGUE EN CURSO, con su lease.
    $acuse = reproductor_estado($acuseId);

    expect((string) $acuse->status)->toBe(DocumentDelivery::ESTADO_SENDING)
        ->and($acuse->lease_expires_at)->not->toBeNull();

    Mail::assertNothingSent();
});

/**
 * EL REPRODUCTOR NO PASA DEL TOPE DE INTENTOS.
 *
 * REGLA que fija: *el tope de intentos es el tope*. Un acuse que ya los
 * agoto no se vuelve a probar: se queda muerto, a la vista, y el reenvio es
 * un acto de quien esta en el mostrador.
 */
test('test_el_reproductor_no_pasa_del_tope_de_intentos', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'tope@reproductor.test');

    $acuseId = reproductor_acuse(
        $quotationId,
        DocumentDelivery::ESTADO_SENDING,
        DocumentDelivery::MAX_INTENTOS,
        now()->subMinute()
    );

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    // 1. EL ACUSE ESTA MUERTO: los intentos se agotaron y no se reintenta.
    $acuse = reproductor_estado($acuseId);

    expect((string) $acuse->status)->toBe(DocumentDelivery::ESTADO_MUERTO)
        ->and((int) $acuse->attempts)->toBe(DocumentDelivery::MAX_INTENTOS);

    Mail::assertNothingSent();
});

/**
 * LA SEGUNDA PASADA DEL REPRODUCTOR NO VUELVE A ENVIAR.
 *
 * REGLA que fija: *el reproductor es IDEMPOTENTE*. Se puede pasar cada cinco
 * minutos: si reenviara cada vez, el cliente recibiria el mismo correo
 * indefinidamente.
 */
test('test_la_segunda_pasada_del_reproductor_del_correo_no_vuelve_a_enviar', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'idempotente@reproductor.test');

    reproductor_acuse($quotationId, DocumentDelivery::ESTADO_FAILED, 1, null);

    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    Mail::assertSent(QuotationMail::class, 1);

    // 2. Y la segunda pasada.
    $this->artisan('ops:deliver-quotations')->assertSuccessful();

    Mail::assertSent(QuotationMail::class, 1);
});

/**
 * EL REPRODUCTOR DICE QUE ENCOLO, NO QUE ENTREGO.
 *
 * REGLA que fija: *el comando dice lo que paso*. Encolar un correo no es
 * entregarlo: el transporte todavia no ha dicho nada, y un "entregado" en la
 * salida del comando seria una mentira que nadie podria comprobar.
 */
test('test_el_reproductor_del_correo_dice_que_encolo_y_no_que_entrego', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'dicho@reproductor.test');

    reproductor_acuse($quotationId, DocumentDelivery::ESTADO_FAILED, 1, null);

    $codigo = Artisan::call('ops:deliver-quotations');

    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('encolado')
        ->and($salida)->not->toContain('entregado');
});

/**
 * EL REPRODUCTOR DICE LOS ACUSES MUERTOS.
 *
 * REGLA que fija: *lo que no se reintenta NO SE PIERDE EN SILENCIO*. Un acuse
 * muerto es un correo que no llego, y el operador tiene que verlo con su
 * motivo.
 */
test('test_el_reproductor_dice_los_acuses_muertos', function () {
    $quotationId = reproductor_cotizacion($this, $this->usuario, $this->escenario, 'muertos@reproductor.test');

    reproductor_acuse($quotationId, DocumentDelivery::ESTADO_MUERTO, DocumentDelivery::MAX_INTENTOS, null);

    Artisan::call('ops:deliver-quotations');

    $salida = Artisan::output();

    expect($salida)->toContain('MUERTOS')
        ->and($salida)->toContain('cliente@reproductor.test');
});
