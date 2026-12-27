<?php

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Enrollment\EnrollmentExpiryNotice;
use App\Domain\Enrollment\EnrollmentRequests;
use App\Jobs\DeliverEnrollmentExpiryNotice;
use App\Mail\EnrollmentExpiryMail;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/**
 * F3-75-b1 — EL AVISO DE LA CADUCIDAD: el correo y su acuse.
 *
 * REGLA que fija este fichero: *quien pidio el alta se entera de que su
 * solicitud CADUCO*, y de que la caduco EL TIEMPO (no una persona), y de que
 * puede volver a pedirla.
 *
 * Y LA CADUCIDAD NO ES UN RECHAZO: el cierre por caducidad va SIN AUTOR y SIN
 * MOTIVO, porque no fue una persona quien la rechazo: la cerro el tiempo. Un
 * aviso que dijera "tu solicitud fue rechazada" seria una MENTIRA con fecha.
 *
 * Y EL AVISO NO ES LA PUERTA: si el correo falla, la solicitud **ya esta
 * cerrada** (el cierre es un hecho y no se deshace) y el fallo queda en el
 * **acuse**, no en un 500.
 *
 * Y NO SE REVELA NADA: el aviso va solo al correo de quien pidio la solicitud
 * y no dice si ese correo ya existia en el sistema.
 *
 * Y EL AVISO ES UN TRABAJO EN COLA: el que avisa no espera a un servidor de
 * correo.
 *
 * Y EL ACUSE ES SU PROPIA FILA: el aviso de la caducidad es un SEGUNDO
 * mensaje del mismo documento y por el mismo canal que el aviso del alta, y
 * por eso lleva su tipo de mensaje en la clave del acuse.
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
 * El DOMINIO de las solicitudes de alta.
 */
function dominioDeSolicitudesDelAviso(): EnrollmentRequests
{
    return new EnrollmentRequests(DB::connection());
}

/**
 * Una solicitud de alta VENCIDA (su plazo ya paso) y CERRADA por el tiempo.
 *
 * Y CERRADA POR EL TIEMPO, que es lo unico que puede pasarle a una solicitud
 * vencida: sin autor y sin motivo.
 */
function solicitudVencidaDelAviso(string $correo): int
{
    $id = dominioDeSolicitudesDelAviso()->create('Ana', $correo);

    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    dominioDeSolicitudesDelAviso()->expire($id);

    return $id;
}

/**
 * Una solicitud de alta que un ADMINISTRADOR RECHAZO.
 *
 * Y CON SU MOTIVO: un rechazo siempre lleva motivo (el dominio lo exige), y
 * por eso no se puede confundir con un cierre por caducidad.
 */
function solicitudRechazadaDelAviso(string $correo): int
{
    $id = dominioDeSolicitudesDelAviso()->create('Ana', $correo);

    dominioDeSolicitudesDelAviso()->reject($id, 'No es del negocio', null);

    return $id;
}

/**
 * EL AVISO DE LA CADUCIDAD LLEGA A QUIEN PIDIO EL ALTA.
 *
 * Y DICE LO QUE LE PASA A LA SOLICITUD: el aviso habla de la solicitud, no
 * del sistema. Y el copy sale del CATALOGO, en los dos idiomas.
 */
test('test_el_aviso_de_la_caducidad_llega_a_quien_pidio_el_alta', function () {
    $correo = 'caduca.'.uniqid().'@example.com';

    $id = solicitudVencidaDelAviso($correo);

    $acuse = app(EnrollmentExpiryNotice::class)->schedule($id);

    expect($acuse)->not->toBeNull('El aviso de la caducidad no se decidio.');

    Mail::assertSent(EnrollmentExpiryMail::class, 1);

    Mail::assertSent(EnrollmentExpiryMail::class, function (EnrollmentExpiryMail $enviado) use ($correo): bool {
        // 1. El aviso va SOLO al correo de quien pidio el alta.
        expect($enviado->hasTo($correo))->toBeTrue();

        // 2. Y su cuerpo es el del CATALOGO, no un texto escrito en el codigo.
        expect($enviado->render())->toContain($this->catalogo->trans('mail.enrollment_expiry.cuerpo'));

        return true;
    });

    // 3. Y el ACUSE lo dice: el transporte lo acepto.
    $fila = DB::table('document_deliveries')->where('id', $acuse)->first();

    expect((string) $fila->status)->toBe('sent')
        ->and((string) $fila->document_type)->toBe(EnrollmentExpiryNotice::TIPO_DOCUMENTO)
        ->and((int) $fila->document_id)->toBe($id)
        ->and((string) $fila->message_type)->toBe(EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->and((string) $fila->address)->toBe($correo)
        ->and($fila->sent_at)->not->toBeNull()
        ->and($fila->delivered_at)->toBeNull('No hay confirmacion de entrega: nadie la confirma.');
});

/**
 * EL AVISO DICE QUE CADUCO, Y QUE LA CERRO EL TIEMPO.
 *
 * Y NO DICE QUE LA RECHAZARON: la caducidad no es un rechazo, y un aviso que
 * dijera "tu solicitud fue rechazada" seria una mentira con fecha (y le
 * diria a alguien que le pueden volver a pedir el alta).
 */
test('test_el_aviso_de_la_caducidad_dice_que_caduco_y_que_la_cero_el_tiempo', function () {
    $cuerpo = mb_strtolower($this->catalogo->trans('mail.enrollment_expiry.cuerpo'));

    // 1. DICE QUE CADUCO.
    expect($cuerpo)->toContain('caduc');

    // 2. Y QUE LA CERRO EL TIEMPO (y no una persona).
    expect($cuerpo)->toContain('tiempo');

    // 3. Y NO DICE QUE LA RECHAZARON.
    expect($cuerpo)->not->toContain('rechaz')
        ->and(mb_strtolower($this->catalogo->trans('mail.enrollment_expiry.cuerpo', [], 'en')))
        ->not->toContain('reject');

    // 4. Y EL INGLES DICE LO MISMO: el copy vive en el catalogo, en los dos
    //    idiomas, y los dos tienen que decir la verdad.
    $ingles = mb_strtolower($this->catalogo->trans('mail.enrollment_expiry.cuerpo', [], 'en'));

    expect($ingles)->toContain('expired')
        ->and($ingles)->toContain('time');
});

/**
 * EL AVISO DICE QUE PUEDE VOLVER A PEDIRLO.
 *
 * Y POR QUE IMPORTA: el aviso solo puede prometerlo si el correo se libera
 * cuando la solicitud se decide. Y eso es lo que hace el dominio (una
 * solicitud decidida libera el correo) y lo que comprueba este test contra
 * la puerta de verdad: la persona vuelve a pedir el alta y la puerta la
 * acepta.
 */
test('test_el_aviso_de_la_caducidad_promete_que_se_puede_volver_a_pedir_y_se_puede', function () {
    $correo = 'otra-vez.'.uniqid().'@example.com';

    solicitudVencidaDelAviso($correo);

    // 1. EL AVISO LO DICE.
    expect(mb_strtolower($this->catalogo->trans('mail.enrollment_expiry.cuerpo')))->toContain('volver a enviar');

    // 2. Y LA PUERTA LO CUMPLE: la persona vuelve a pedir el alta y la
    //    puerta la acepta (el correo se libero al decidirse la solicitud).
    $this->post('/register', ['name' => 'Ana', 'email' => $correo])
        ->assertRedirect(route('register.pending'));

    expect(DB::table('enrollment_requests')->where('email', $correo)->count())->toBe(2);
});

/**
 * EL AVISO NO AVISA DE UNA SOLICITUD QUE NO HA CADUCADO.
 *
 * Y LAS DOS FORMAS: una solicitud que AUN ESPERA, y una que un ADMINISTRADOR
 * RECHAZO (con su motivo). Avisar de la caducidad de una de las dos seria
 * una mentira: la primera no caduco, y la segunda la rechazo una persona.
 */
test('test_el_aviso_de_la_caducidad_no_avisa_de_una_solicitud_que_no_caduco', function () {
    // 1. UNA QUE AUN ESPERA.
    $vigente = dominioDeSolicitudesDelAviso()->create('Ana', 'vigente.'.uniqid().'@example.com');

    // 2. Y UNA QUE UN ADMINISTRADOR RECHAZO.
    $rechazada = solicitudRechazadaDelAviso('rechazada.'.uniqid().'@example.com');

    expect(app(EnrollmentExpiryNotice::class)->schedule($vigente))->toBeNull(
        'Se aviso de la caducidad de una solicitud que aun espera.'
    );

    expect(app(EnrollmentExpiryNotice::class)->schedule($rechazada))->toBeNull(
        'Se aviso de la caducidad de una solicitud que rechazo un administrador.'
    );

    Mail::assertNothingSent();

    expect(DB::table('document_deliveries')
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->count())->toBe(0);
});

/**
 * EL AVISO DE LA CADUCIDAD SE MANDA UNA SOLA VEZ.
 *
 * Y UNA SOLICITUD CERRADA NO SE REAVISA: el aviso se decide otra vez (el
 * reproductor lo reencola), pero el trabajo solo envia si consigue reclamar
 * el acuse, y un acuse ya enviado no se reclama. Un correo que se manda dos
 * veces no es un aviso: es ruido.
 */
test('test_el_aviso_de_la_caducidad_se_manda_una_sola_vez', function () {
    $id = solicitudVencidaDelAviso('una-vez.'.uniqid().'@example.com');

    app(EnrollmentExpiryNotice::class)->schedule($id);

    Mail::assertSent(EnrollmentExpiryMail::class, 1);

    // LA SEGUNDA DECISION DEL AVISO (el reproductor): el mismo acuse, y el
    // trabajo no puede mandarlo otra vez.
    app(EnrollmentExpiryNotice::class)->schedule($id);

    Mail::assertSent(EnrollmentExpiryMail::class, 1);
});

/**
 * EL ACUSE DEL AVISO DE LA CADUCIDAD NO ES EL DEL AVISO DEL ALTA.
 *
 * Y NO SON MENSAJES: el aviso del alta y el aviso de la caducidad son dos
 * mensajes del mismo documento (la solicitud de alta) y por el mismo canal
 * (el correo), y cada uno tiene que decir si llego por su cuenta. Por eso el
 * acuse lleva el TIPO DE MENSAJE en la clave.
 */
test('test_el_acuse_del_aviso_de_la_caducidad_no_es_el_del_aviso_del_alta', function () {
    $correo = 'dos-acuses.'.uniqid().'@example.com';

    // EL AVISO DEL ALTA: el de la puerta publica.
    $this->post('/register', ['name' => 'Ana', 'email' => $correo])
        ->assertRedirect(route('register.pending'));

    $id = (int) DB::table('enrollment_requests')->where('email', $correo)->value('id');

    // EL RELOJ se adelanta: la solicitud caduca, y el tiempo la cierra.
    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    dominioDeSolicitudesDelAviso()->expire($id);

    // Y EL AVISO DE LA CADUCIDAD.
    app(EnrollmentExpiryNotice::class)->schedule($id);

    $acuseDelAlta = DB::table('document_deliveries')
        ->where('document_type', 'enrollment_request')
        ->where('document_id', $id)
        ->where('message_type', 'registration')
        ->first();

    $acuseDeLaCaducidad = DB::table('document_deliveries')
        ->where('document_type', 'enrollment_request')
        ->where('document_id', $id)
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->first();

    expect($acuseDelAlta)->not->toBeNull()
        ->and($acuseDeLaCaducidad)->not->toBeNull()
        ->and((int) $acuseDelAlta->id)->not->toBe((int) $acuseDeLaCaducidad->id)
        ->and(DB::table('document_deliveries')->count())->toBe(2);
});

/**
 * SI EL CORREO DE LA CADUCIDAD FALLA, EL FALLO QUEDA EN EL ACUSE.
 *
 * Y NO SE PROPAGA: la solicitud ya esta CERRADA (el cierre es un hecho y no
 * se deshace), y un aviso que se pierde no puede tirar el cierre. El fallo
 * queda escrito con su motivo, para que el operador lo vea.
 */
test('test_si_el_correo_de_la_caducidad_falla_el_fallo_queda_en_el_acuse', function () {
    // EL TRANSPORTE CAIDO.
    Mail::shouldReceive('to')->andThrow(new RuntimeException('El transporte no acepto el envio.'));

    $id = solicitudVencidaDelAviso('caido.'.uniqid().'@example.com');

    app(EnrollmentExpiryNotice::class)->schedule($id);

    $acuse = DB::table('document_deliveries')
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->first();

    expect((string) $acuse->status)->toBe('failed')
        ->and((string) $acuse->failure_reason)->toContain('El transporte no acepto el envio.');

    // Y LA SOLICITUD ESTA CERRADA: el cierre no se deshace.
    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and($fila->decided_by)->toBeNull('La caducidad no la decidio nadie.')
        ->and($fila->rejection_reason)->toBeNull('La caducidad no tiene motivo.');
});

/**
 * EL AVISO DE LA CADUCIDAD ES UN TRABAJO EN COLA.
 *
 * Y EL QUE AVISA NO SE QUEDA ESPERANDO UN SERVIDOR DE CORREO: el aviso se
 * encola, y el correo lo manda el trabajador de la cola.
 */
test('test_el_aviso_de_la_caducidad_es_un_trabajo_en_cola', function () {
    Queue::fake();

    $id = solicitudVencidaDelAviso('encolado.'.uniqid().'@example.com');

    app(EnrollmentExpiryNotice::class)->schedule($id);

    // 1. El trabajo esta EN LA COLA.
    Queue::assertPushed(DeliverEnrollmentExpiryNotice::class, 1);

    // 2. Y no se ha enviado NINGUN correo: el que avisa no espera al
    //    servidor de correo.
    Mail::assertNothingSent();
});

/**
 * EL CANAL DEL AVISO ES EL CORREO, COMO EL DEL AVISO DEL ALTA.
 *
 * Y NO SE INVENTA UN CANAL NUEVO: el canal dice el TRANSPORTE, y los dos
 * mensajes van por el correo. Fabricar un canal "de la caducidad" seria una
 * mentira en la fila del acuse.
 */
test('test_el_aviso_de_la_caducidad_va_por_el_canal_del_correo', function () {
    $id = solicitudVencidaDelAviso('canal.'.uniqid().'@example.com');

    app(EnrollmentExpiryNotice::class)->schedule($id);

    $acuse = DB::table('document_deliveries')
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->first();

    expect((string) $acuse->channel)->toBe(DocumentDelivery::CANAL_CORREO);
});
