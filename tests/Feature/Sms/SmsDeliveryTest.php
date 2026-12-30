<?php

use App\Domain\Sms\SmsOutbox;
use App\Domain\Sms\SmsProviderResolver;
use App\Domain\Sms\SmsStatus;
use App\Jobs\DispatchSms;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Facades\DB;

/**
 * F3-79-e — EL TRABAJO QUE ENVIA EL SMS Y EL REPRODUCTOR QUE LO REPITE.
 *
 * REGLA que fija este fichero: *el envio es de SEGUNDO PLANO y lo hace UN
 * SOLO reproductor*.
 *
 * Y POR QUE UN SOLO: dos reproductores del mismo trabajo son el mismo trabajo
 * hecho dos veces (F3-09). Y el hueco del proceso muerto (un mensaje que se
 * quedo en `sending` con su lease caducado) lo cierra ese mismo comando.
 *
 * Y EL INTERRUPTOR PRIMERO: con el modulo apagado no se envia nada, ni lo que
 * quedo pendiente de antes, y el mensaje ni se reclama (quedarse en `sending`
 * sin enviar nada es un callejon sin salida).
 *
 * Y LO QUE DICE EL TRANSPORTE ES LO QUE SE ESCRIBE: si lo acepto, su
 * identificador; si no, su motivo. Un "enviado" que el transporte no dijo es
 * una mentira.
 */
beforeEach(function () {
    $this->seed(SmsProviderSeeder::class);

    $this->outbox = app(SmsOutbox::class);
});

/**
 * EL TRABAJO MANDA EL SMS Y DEJA EL RESULTADO ESCRITO.
 *
 * REGLA que fija: *el trabajo reclama el mensaje, lo manda por su transporte y
 * escribe lo que respondio*. Y el estado final es `sent` con el detalle del
 * transporte.
 */
test('test_el_trabajo_manda_el_sms_y_deja_el_resultado_escrito', function () {
    config(['sms.enabled' => true]);

    $id = $this->outbox->encolar('+584121234567', 'Le recordamos su saldo.');

    (new DispatchSms($id))->handle($this->outbox, app(SmsProviderResolver::class));

    $mensaje = DB::table('sms_messages')->where('id', $id)->first();

    expect((string) $mensaje->status)->toBe(SmsStatus::Sent->value)
        ->and((string) $mensaje->response)->toContain('registro local')
        ->and($mensaje->sent_at)->not->toBeNull()
        ->and((int) $mensaje->attempts)->toBe(1);
});

/**
 * CON EL MODULO APAGADO NO SE MANDA NADA, Y EL MENSAJE NO SE RECLAMA.
 *
 * REGLA que fija: *apagar el modulo no pierde el trabajo*. El mensaje se
 * queda en espera, y el reproductor lo dice.
 */
test('test_con_el_modulo_apagado_no_se_manda_nada_y_el_mensaje_no_se_reclama', function () {
    config(['sms.enabled' => false]);

    $id = $this->outbox->encolar('+584121234567', 'Le recordamos su saldo.');

    (new DispatchSms($id))->handle($this->outbox, app(SmsProviderResolver::class));

    $mensaje = DB::table('sms_messages')->where('id', $id)->first();

    expect((string) $mensaje->status)->toBe(SmsStatus::Pending->value)
        ->and((int) $mensaje->attempts)->toBe(0)
        ->and($mensaje->sent_at)->toBeNull();
});

/**
 * UN MENSAJE YA ENVIADO NO SE MANDA DOS VECES.
 *
 * REGLA que fija: *el reclamo es atomico*. Dos trabajos del mismo mensaje no
 * pueden mandar el mismo SMS dos veces, y uno que ya se envio no se toca.
 */
test('test_un_mensaje_ya_enviado_no_se_manda_dos_veces', function () {
    config(['sms.enabled' => true]);

    $id = $this->outbox->encolar('+584121234567', 'Le recordamos su saldo.');

    (new DispatchSms($id))->handle($this->outbox, app(SmsProviderResolver::class));
    (new DispatchSms($id))->handle($this->outbox, app(SmsProviderResolver::class));

    $mensaje = DB::table('sms_messages')->where('id', $id)->first();

    expect((string) $mensaje->status)->toBe(SmsStatus::Sent->value)
        ->and((int) $mensaje->attempts)->toBe(1);
});

/**
 * EL REPRODUCTOR ENCOLA LO PENDIENTE Y NO LO RESUELTO.
 *
 * REGLA que fija: *un envio que salio no se vuelve a mandar*. Y el comando es
 * UNO: el de los mensajes que no han salido.
 */
test('test_el_reproductor_encola_lo_pendiente_y_no_lo_resuelto', function () {
    config(['sms.enabled' => true]);

    $pendiente = $this->outbox->encolar('+584121234567', 'Hola');
    $enviado = $this->outbox->encolar('+584121234568', 'Hola otra vez');

    (new DispatchSms($enviado))->handle($this->outbox, app(SmsProviderResolver::class));

    $this->artisan('ops:deliver-sms')->assertSuccessful();

    // El PENDIENTE sale (la cola del suite es sincrona, asi que el trabajo se
    // ha ejecutado ya): y el ENVIADO no se toca.
    expect((string) DB::table('sms_messages')->where('id', $pendiente)->value('status'))
        ->toBe(SmsStatus::Sent->value)
        ->and((int) DB::table('sms_messages')->where('id', $enviado)->value('attempts'))
        ->toBe(1);
});

/**
 * CON EL MODULO APAGADO EL REPRODUCTOR NO MANDA NADA Y LO DICE.
 *
 * REGLA que fija: *un interruptor apagado no es un fallo*: el comando termina
 * bien y explica por que no ha hecho nada.
 */
test('test_con_el_modulo_apagado_el_reproductor_no_manda_nada_y_lo_dice', function () {
    config(['sms.enabled' => false]);

    $id = $this->outbox->encolar('+584121234567', 'Hola');

    $this->artisan('ops:deliver-sms')
        ->expectsOutput('El interruptor del SMS esta apagado: no se envia nada.')
        ->assertSuccessful();

    expect((string) DB::table('sms_messages')->where('id', $id)->value('status'))
        ->toBe(SmsStatus::Pending->value);
});

/**
 * Y LOS MUERTOS SE DICEN: se agotaron los intentos y no se reintentan.
 *
 * REGLA que fija: *un envio que se agota y no se ve es un envio que se pierde
 * en silencio*. El reproductor los dice, y el reenvio es un acto humano.
 */
test('test_el_reproductor_dice_los_muertos_y_no_los_reintenta', function () {
    config(['sms.enabled' => true]);

    $id = $this->outbox->encolar('+584121234567', 'Hola');

    for ($intento = 1; $intento <= SmsOutbox::MAX_INTENTOS; $intento++) {
        $this->outbox->reclamar($id);
        $this->outbox->marcarFallido($id, "El transporte rechazo el envio (intento {$intento}).");
    }

    $this->artisan('ops:deliver-sms')
        ->expectsOutput("SMS #{$id}: se agotaron los intentos y no se reintenta (su motivo esta en el informe).")
        ->assertSuccessful();

    expect((string) DB::table('sms_messages')->where('id', $id)->value('status'))
        ->toBe(SmsStatus::Dead->value)
        ->and((int) DB::table('sms_messages')->where('id', $id)->value('attempts'))
        ->toBe(SmsOutbox::MAX_INTENTOS);
});
