<?php

use App\Domain\Enrollment\EnrollmentExpiryNotice;
use App\Domain\Enrollment\EnrollmentRequests;
use App\Mail\EnrollmentExpiryMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * F3-75-b2 — EL PLANIFICADOR QUE AVISA DE LA CADUCIDAD.
 *
 * REGLA que fija este fichero: *el plan que cierra las solicitudes vencidas
 * avisa a quien las pidio de que caducaron*. Y LO HACE EN EL MISMO TRABAJO:
 * el cierre y el aviso que lo cuenta son la misma cosa, y separarlos
 * dejaria el hueco entre los dos (un trabajo que cierra y otro que avisa, y
 * el proceso puede morir entre medias).
 *
 * Y EL PLAN NO SE QUEDA ESPERANDO UN SERVIDOR DE CORREO: el plan corre cada
 * cinco minutos y SOLO encola; el correo lo manda el trabajador de la cola.
 *
 * Y EL AVISO SE MANDA UNA SOLA VEZ: una solicitud cerrada no se reavisa, y el
 * acuse (`sent`) lo dice.
 *
 * Y SI EL CORREO FALLA, EL CIERRE NO SE DESHACE: el cierre es un hecho, y el
 * fallo del aviso queda en el acuse.
 */
beforeEach(function () {
    Mail::fake();
});

/**
 * El DOMINIO de las solicitudes de alta.
 */
function dominioDeSolicitudesDelPlanDelAviso(): EnrollmentRequests
{
    return new EnrollmentRequests(DB::connection());
}

/**
 * Una solicitud de alta VENCIDA (su plazo ya paso).
 */
function solicitudVencidaDelPlanDelAviso(string $correo): int
{
    $id = dominioDeSolicitudesDelPlanDelAviso()->create('Ana', $correo);

    DB::table('enrollment_requests')->where('id', $id)->update([
        'expires_at' => now()->subDay(),
    ]);

    return $id;
}

/**
 * EL PLANIFICADOR AVISA DE LA CADUCIDAD A QUIEN PIDIO EL ALTA.
 *
 * Y EL CORREO SALE DE VERDAD: el aviso se encola y el trabajo de la cola lo
 * manda. Y el acuse lo dice.
 */
test('test_el_planificador_avisa_de_la_caducidad_a_quien_pidio_el_alta', function () {
    $correo = 'plan.'.uniqid().'@example.com';

    $id = solicitudVencidaDelPlanDelAviso($correo);

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    // 1. LA SOLICITUD ESTA CERRADA (la cerro el tiempo, sin autor).
    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and($fila->decided_by)->toBeNull('La caducidad no la decidio nadie.');

    // 2. Y EL AVISO SALE, a su propio correo.
    Mail::assertSent(EnrollmentExpiryMail::class, 1);

    Mail::assertSent(EnrollmentExpiryMail::class, function ($enviado) use ($correo): bool {
        expect($enviado->hasTo($correo))->toBeTrue();

        return true;
    });

    // 3. Y EL ACUSE LO DICE.
    $acuse = DB::table('document_deliveries')
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->first();

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('sent');
});

/**
 * EL PLANIFICADOR NO REAVISA DE UNA SOLICITUD YA CERRADA.
 *
 * Y EL PLAN CORRE CADA CINCO MINUTOS: la segunda pasada no vuelve a mandar
 * el correo. Una solicitud cerrada no se reavisa.
 */
test('test_el_planificador_no_reavisa_de_una_solicitud_ya_cerrada', function () {
    solicitudVencidaDelPlanDelAviso('una-vez.'.uniqid().'@example.com');

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    Mail::assertSent(EnrollmentExpiryMail::class, 1);

    // LA SEGUNDA PASADA: el plan corre cada cinco minutos.
    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    Mail::assertSent(EnrollmentExpiryMail::class, 1);
});

/**
 * EL PLANIFICADOR AVISA DE UNA CADUCIDAD QUE SE PERDIO.
 *
 * Y EL HUECO DEL PROCESO MUERTO: si el proceso muere entre cerrar la
 * solicitud y encolar su aviso, la solicitud queda cerrada y sin aviso, y
 * nadie se entera. La siguiente pasada la encuentra (la cerro el tiempo) y
 * manda el aviso que faltaba.
 */
test('test_el_planificador_avisa_de_una_caducidad_que_se_perdio', function () {
    $correo = 'perdida.'.uniqid().'@example.com';

    $id = solicitudVencidaDelPlanDelAviso($correo);

    // EL PROCESO MURIO: la solicitud se cerro, pero su aviso no se encolo.
    dominioDeSolicitudesDelPlanDelAviso()->expire($id);

    Mail::assertNothingSent();

    // LA PASADA SIGUIENTE: el plan la encuentra y manda el aviso.
    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    Mail::assertSent(EnrollmentExpiryMail::class, 1);

    $acuse = DB::table('document_deliveries')
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->first();

    expect($acuse)->not->toBeNull()
        ->and((string) $acuse->status)->toBe('sent')
        ->and((string) $acuse->address)->toBe($correo);
});

/**
 * SI EL CORREO DE LA CADUCIDAD FALLA, EL CIERRE NO SE DESHACE.
 *
 * Y EL FALLO QUEDA EN EL ACUSE: la solicitud ya esta cerrada (el cierre es un
 * hecho y no se deshace), y el aviso que no salio queda escrito con su
 * motivo, para que el operador lo vea.
 */
test('test_el_planificador_no_deshace_el_cierre_si_el_correo_de_la_caducidad_falla', function () {
    // EL TRANSPORTE CAIDO.
    Mail::shouldReceive('to')->andThrow(new RuntimeException('El transporte no acepto el envio.'));

    $id = solicitudVencidaDelPlanDelAviso('caido.'.uniqid().'@example.com');

    $this->artisan('ops:expire-enrollment-requests')->assertSuccessful();

    // 1. LA SOLICITUD ESTA CERRADA: el cierre no se deshace.
    $fila = DB::table('enrollment_requests')->where('id', $id)->first();

    expect((string) $fila->status)->toBe('rejected')
        ->and($fila->decided_by)->toBeNull('La caducidad no la decidio nadie.')
        ->and($fila->rejection_reason)->toBeNull('La caducidad no tiene motivo.');

    // 2. Y EL FALLO ESTA EN EL ACUSE, con su motivo.
    $acuse = DB::table('document_deliveries')
        ->where('message_type', EnrollmentExpiryNotice::TIPO_MENSAJE)
        ->first();

    expect((string) $acuse->status)->toBe('failed')
        ->and((string) $acuse->failure_reason)->toContain('El transporte no acepto el envio.');
});
