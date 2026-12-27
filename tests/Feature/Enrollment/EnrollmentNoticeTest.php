<?php

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Enrollment\EnrollmentNotice;
use App\Jobs\DeliverEnrollmentNotice;
use App\Mail\EnrollmentNoticeMail;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/**
 * F3-73-b — EL AVISO DEL ALTA: el correo a quien pidio el alta, y su acuse.
 *
 * REGLA que fija este fichero: *quien pide el alta se entera de que su
 * solicitud esta registrada y ESPERA a que un administrador la apruebe*.
 *
 * Y EL AVISO NO ES EL APROBADO: el correo dice que la solicitud esta
 * esperando, nunca que la persona ya puede entrar. El que aprueba es el
 * administrador, y su credencial se la da el administrador.
 *
 * Y EL AVISO NO LLEVA CONTRASENA: la credencial la pone el administrador al
 * aprobar. Un correo con la contrasena de alguien es un correo robado.
 *
 * Y EL CORREO NO ES LA PUERTA: si el correo falla, la solicitud ya esta
 * registrada (el dominio no se deshace) y el fallo queda en el ACUSE, no en un
 * 500. Un aviso que se pierde no puede tirar la solicitud.
 *
 * Y EL CORREO ES UN TRABAJO EN COLA: una peticion publica no puede depender
 * de un servidor de correo.
 */
beforeEach(function () {
    Mail::fake();

    // EL IDIOMA del aviso: el de la instalacion (quien pide el alta no tiene
    // sesion). Se declara aqui para que el test no dependa del `.env` de la
    // maquina.
    config(['app.locale' => 'es', 'i18n.fallback_locale' => 'en']);

    $this->catalogo = app(TranslationCatalog::class);
});

/**
 * EL AVISO SE ENCOLA: no se envia en la peticion.
 *
 * REGLA que fija: *el aviso es un TRABAJO en cola*. Una peticion publica no
 * puede depender de un servidor de correo: si el servidor de correo esta
 * caido, la puerta caeria con el, y una puerta caida no registra solicitudes.
 */
test('test_el_aviso_es_un_trabajo_en_cola_y_no_un_envio_en_la_peticion', function () {
    Queue::fake();

    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com'])
        ->assertRedirect(route('register.pending'));

    // 1. El trabajo esta EN LA COLA.
    Queue::assertPushed(DeliverEnrollmentNotice::class, 1);

    // 2. Y no se ha enviado NINGUN correo: la peticion no espera al servidor
    //    de correo.
    Mail::assertNothingSent();
});

/**
 * EL AVISO LLEGA A QUIEN PIDIO EL ALTA, Y DICE QUE LA SOLICITUD ESPERA.
 *
 * REGLA que fija: *el aviso dice que la solicitud esta registrada y espera a
 * que un administrador la apruebe*. Y el copy sale del CATALOGO, en los dos
 * idiomas: un texto escrito en el codigo es un texto que nadie traduce.
 */
test('test_el_aviso_llega_a_quien_pidio_el_alta_y_dice_que_la_solicitud_espera', function () {
    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com'])
        ->assertRedirect(route('register.pending'));

    Mail::assertSent(EnrollmentNoticeMail::class, 1);

    Mail::assertSent(EnrollmentNoticeMail::class, function (EnrollmentNoticeMail $correo): bool {
        // 1. El aviso va SOLO al correo de quien pidio el alta.
        expect($correo->hasTo('ana@example.com'))->toBeTrue();

        // 2. Y su cuerpo es el del CATALOGO, no un texto escrito en el codigo.
        expect($correo->render())->toContain($this->catalogo->trans('mail.enrollment.cuerpo'));

        return true;
    });
});

/**
 * EL AVISO NO ES EL APROBADO, Y NO LLEVA CONTRASENA.
 *
 * REGLA que fija: *el aviso no dice que la persona ya puede entrar*. El que
 * aprueba es el administrador, y su credencial se la da el administrador: un
 * correo con la contrasena de alguien es un correo robado.
 */
test('test_el_aviso_no_dice_que_la_persona_ya_puede_entrar_y_no_lleva_contrasena', function () {
    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com']);

    $cuerpo = mb_strtolower($this->catalogo->trans('mail.enrollment.cuerpo'));

    // 1. Dice que ESPERA: no dice que esta aprobada.
    expect($cuerpo)->toContain('espera')
        ->and($cuerpo)->not->toContain('aprobada')
        ->and($cuerpo)->not->toContain('approved');

    // 2. Y NO hay ninguna contrasena en el correo: la solicitud no la tiene,
    //    y el aviso tampoco.
    expect($cuerpo)->not->toContain('contraseña')
        ->and($cuerpo)->not->toContain('password');

    Mail::assertSent(EnrollmentNoticeMail::class, function (EnrollmentNoticeMail $correo): bool {
        expect($correo->render())->not->toContain('tusolutionweb');

        return true;
    });
});

/**
 * EL ACUSE DEL AVISO DICE SI LLEGO.
 *
 * REGLA que fija: *el aviso deja una fila por (documento, canal) que dice si
 * llego*. Sin ella, un correo que se perdio se pierde en silencio.
 */
test('test_el_acuse_del_aviso_dice_que_llego', function () {
    $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com']);

    $acuse = DB::table('document_deliveries')
        ->where('document_type', 'enrollment_request')
        ->where('channel', DocumentDelivery::CANAL_CORREO)
        ->first();

    // 1. EL ACUSE esta, y dice que el TRANSPORTE lo acepto.
    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('sent')
        ->and((string) $acuse->address)->toBe('ana@example.com')
        ->and($acuse->sent_at)->not->toBeNull();

    // 2. Y DICE QUE MENSAJE ES: el aviso del alta y el aviso de la caducidad
    //    son dos mensajes del mismo documento, y cada uno tiene su fila.
    expect((string) $acuse->message_type)->toBe(EnrollmentNotice::TIPO_MENSAJE);

    // 3. Y NUNCA dice `delivered`: no hay confirmacion de entrega.
    expect($acuse->delivered_at)->toBeNull()
        ->and((string) $acuse->status)->not->toBe('delivered');
});

/**
 * SI EL CORREO FALLA, LA SOLICITUD YA ESTA REGISTRADA.
 *
 * REGLA que fija: *el correo no es la puerta*. El transporte rechaza el envio,
 * y la peticion responde igual: la solicitud esta registrada y el fallo queda
 * en el acuse. Un aviso que se pierde no puede tirar la solicitud.
 */
test('test_si_el_correo_falla_la_solicitud_ya_esta_registrada_y_el_fallo_queda_en_el_acuse', function () {
    // EL TRANSPORTE CAIDO.
    Mail::shouldReceive('to')->andThrow(new RuntimeException('El transporte no acepto el envio.'));

    $respuesta = $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com']);

    // 1. La PUERTA responde bien: la solicitud esta registrada.
    $respuesta->assertRedirect(route('register.pending'));

    expect(DB::table('enrollment_requests')->where('email', 'ana@example.com')->count())->toBe(1);

    // 2. Y el fallo esta en el ACUSE, con su motivo.
    $acuse = DB::table('document_deliveries')
        ->where('document_type', 'enrollment_request')
        ->first();

    expect((string) $acuse->status)->toBe('failed')
        ->and((string) $acuse->failure_reason)->toContain('El transporte no acepto el envio.');
});

/**
 * EL REPRODUCTOR REENVIA EL AVISO QUE NO LLEGO.
 *
 * REGLA que fija: *el hueco del proceso muerto se cierra con UN reproductor*.
 * El aviso que fallo (o el que se decidio y no llego a la cola) se vuelve a
 * encolar, y el acuse vuelve a intentarlo.
 */
test('test_el_reproductor_reenvia_el_aviso_que_no_llego', function () {
    // El aviso FALLO: el acuse lo dice.
    DB::table('document_deliveries')->insert([
        'document_type' => 'enrollment_request',
        'document_id' => 1,
        'channel' => DocumentDelivery::CANAL_CORREO,
        'message_type' => EnrollmentNotice::TIPO_MENSAJE,
        'address' => 'ana@example.com',
        'status' => 'failed',
        'attempts' => 1,
        'failed_at' => now(),
        'failure_reason' => 'El transporte no acepto el envio.',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('enrollment_requests')->insert([
        'id' => 1,
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'status' => 'pending',
        'expires_at' => now()->addDays(30),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('ops:deliver-enrollment-notices')->assertSuccessful();

    // 1. Y ahora el aviso ha salido.
    Mail::assertSent(EnrollmentNoticeMail::class, 1);

    // 2. Y el acuse lo dice.
    $acuse = DB::table('document_deliveries')->where('document_id', 1)->first();

    expect((string) $acuse->status)->toBe('sent')
        ->and((int) $acuse->attempts)->toBe(2);
});
