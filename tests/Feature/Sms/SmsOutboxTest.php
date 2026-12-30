<?php

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Sms\SmsOutbox;
use App\Domain\Sms\SmsStatus;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Facades\DB;

/**
 * F3-79-c — EL OUTBOX DEL SMS: LA FILA QUE SE ENCOLA Y EL TRABAJO QUE LA
 * RECLAMA.
 *
 * REGLA que fija este fichero: *el SMS se ESCRIBE primero y se ENVIA despues*.
 * Y el envio es de segundo plano, con su reclamo atomico y su tope de intentos.
 *
 * Y POR QUE UN OUTBOX y no un envio en la peticion: un mostrador que espera
 * a Twilio es un mostrador que se cuelga cuando Twilio se cae; y un envio que
 * se pierde porque el proceso murio a mitad es un envio que NADIE sabe que
 * fallo (ADR-0009).
 *
 * Y EL RECLAMO ES ATOMICO: el estado pasa a `sending` en una sola sentencia, y
 * solo la que lo cambia envia. Dos trabajos del mismo mensaje no pueden mandar
 * el mismo SMS dos veces.
 *
 * Y LOS INTENTOS TIENEN TOPE: al tope el mensaje queda `dead`, con su motivo
 * escrito y a la vista. Reenviarlo es un ACTO HUMANO.
 */
beforeEach(function () {
    $this->seed(SmsProviderSeeder::class);

    $this->outbox = app(SmsOutbox::class);
});

/**
 * EL SMS SE ESCRIBE PRIMERO: la fila queda EN ESPERA y el transporte no sabe
 * nada.
 *
 * REGLA que fija: *encolar es escribir la fila, y nada mas*. El mensaje sale
 * despues, con el trabajo de la cola: un envio en la peticion bloquearia al
 * mostrador.
 */
test('test_el_sms_se_escribe_primero_y_queda_en_espera', function () {
    $id = $this->outbox->encolar('+584121234567', 'Estimado cliente: le recordamos su saldo.', 'Ana');

    $mensaje = DB::table('sms_messages')->where('id', $id)->first();

    expect((int) $mensaje->id)->toBe($id)
        ->and((string) $mensaje->status)->toBe(SmsStatus::Pending->value)
        ->and((string) $mensaje->mobile_number)->toBe('+584121234567')
        ->and((string) $mensaje->recipient_name)->toBe('Ana')
        ->and((string) $mensaje->body)->toBe('Estimado cliente: le recordamos su saldo.')
        ->and((int) $mensaje->attempts)->toBe(0)
        ->and($mensaje->sent_at)->toBeNull()
        ->and($mensaje->lease_expires_at)->toBeNull();
});

/**
 * EL NUMERO SE VALIDA EN EL DOMINIO, y no en el transporte.
 *
 * REGLA que fija: *un SMS sin numero no es un SMS, y un numero con letras no
 * va a llegar a ningun telefono*. Un outbox lleno de mensajes imposibles es un
 * outbox que no dice nada.
 */
test('test_un_sms_sin_numero_o_con_un_numero_que_no_es_un_telefono_no_se_encola', function () {
    expect(fn () => $this->outbox->encolar('', 'Hola'))
        ->toThrow(DomainException::class, null, 'domain.sms.sin_numero');

    expect(fn () => $this->outbox->encolar('no es un numero', 'Hola'))
        ->toThrow(DomainException::class, null, 'domain.sms.numero_invalido');

    expect(fn () => $this->outbox->encolar('123', 'Hola'))
        ->toThrow(DomainException::class, null, 'domain.sms.numero_invalido');

    // Y NO SE ESCRIBE NADA: el outbox no se llena de mensajes imposibles.
    expect(DB::table('sms_messages')->count())->toBe(0);
});

/**
 * Y EL TEXTO TAMBIEN: un mensaje sin texto no es un mensaje.
 */
test('test_un_sms_sin_texto_no_se_encola', function () {
    expect(fn () => $this->outbox->encolar('+584121234567', '   '))
        ->toThrow(DomainException::class, null, 'domain.sms.texto_vacio');

    expect(DB::table('sms_messages')->count())->toBe(0);
});

/**
 * EL TRANSPORTE TIENE QUE EXISTIR Y ESTAR ENCENDIDO.
 *
 * REGLA que fija: *el transporte del SMS es el que se pide, o el primero
 * encendido del catalogo*. Y uno que no existe o que esta apagado no es una
 * eleccion: es un error.
 */
test('test_el_transporte_que_no_existe_o_que_esta_apagado_no_se_encola', function () {
    expect(fn () => $this->outbox->encolar('+584121234567', 'Hola', transporte: 'nexiste'))
        ->toThrow(DomainException::class, null, 'domain.sms.proveedor_inexistente');

    DB::table('sms_providers')->where('code', 'twilio')->update(['status' => false]);

    expect(fn () => $this->outbox->encolar('+584121234567', 'Hola', transporte: 'twilio'))
        ->toThrow(DomainException::class, null, 'domain.sms.proveedor_inactivo');

    expect(DB::table('sms_messages')->count())->toBe(0);
});

/**
 * Y SIN TRANSPORTE SE USA EL PRIMERO ENCENDIDO: el local, que no sale a la red.
 */
test('test_sin_transporte_se_usa_el_primero_encendido_del_catalogo', function () {
    $id = $this->outbox->encolar('+584121234567', 'Hola');

    $esperado = (int) DB::table('sms_providers')
        ->where('code', 'local')
        ->value('id');

    expect((int) DB::table('sms_messages')->where('id', $id)->value('sms_provider_id'))->toBe($esperado);
});

/**
 * EL RECLAMO ES ATOMICO: solo manda el trabajo que lo cambia de estado.
 *
 * REGLA que fija: *el estado pasa a `sending` en una sola sentencia, y solo la
 * que lo cambia envia*. Dos trabajos del mismo mensaje no pueden mandar el
 * mismo SMS dos veces.
 */
test('test_el_reclamo_es_atomico_y_solo_manda_el_que_lo_reclama', function () {
    $id = $this->outbox->encolar('+584121234567', 'Hola');

    $reclamado = $this->outbox->reclamar($id);

    expect($reclamado)->not->toBeNull()
        ->and((string) $reclamado->status)->toBe(SmsStatus::Sending->value)
        ->and((int) $reclamado->attempts)->toBe(1)
        ->and($reclamado->lease_expires_at)->not->toBeNull();

    // Y EL SEGUNDO TRABAJO NO LO RECLAMA: ya lo tiene otro.
    expect($this->outbox->reclamar($id))->toBeNull();
});

/**
 * EL ENVIO RESUELTO ES UN HECHO: no se toca.
 *
 * REGLA que fija: *un mensaje enviado no se vuelve a mover*. Ni el fallo que
 * llegue despues, ni un reintento.
 */
test('test_un_mensaje_resuelto_no_se_toca', function () {
    $id = $this->outbox->encolar('+584121234567', 'Hola');

    $this->outbox->reclamar($id);
    $this->outbox->marcarEnviado($id, 'SM1234567890');

    $mensaje = DB::table('sms_messages')->where('id', $id)->first();

    expect((string) $mensaje->status)->toBe(SmsStatus::Sent->value)
        ->and((string) $mensaje->response)->toBe('SM1234567890')
        ->and($mensaje->sent_at)->not->toBeNull()
        ->and($mensaje->lease_expires_at)->toBeNull();

    // Y UN FALLO QUE LLEGA DESPUES NO LO TOCA.
    $this->outbox->marcarFallido($id, 'El transporte se fallo despues.');

    expect((string) DB::table('sms_messages')->where('id', $id)->value('status'))
        ->toBe(SmsStatus::Sent->value);
});

/**
 * AL TOPE DE INTENTOS EL MENSAJE QUEDA MUERTO: no se reintenta y no se pierde
 * en silencio.
 *
 * REGLA que fija: *un envio que falla una y otra vez no se reintenta PARA
 * SIEMPRE*. Al tope queda `dead`, con su motivo escrito y a la vista, y el
 * reenvio es un acto humano.
 */
test('test_al_tope_de_intentos_el_mensaje_queda_muerto_con_su_motivo', function () {
    $id = $this->outbox->encolar('+584121234567', 'Hola');

    for ($intento = 1; $intento <= SmsOutbox::MAX_INTENTOS; $intento++) {
        $this->outbox->reclamar($id);
        $this->outbox->marcarFallido($id, "El transporte rechazo el envio (intento {$intento}).");
    }

    $mensaje = DB::table('sms_messages')->where('id', $id)->first();

    expect((string) $mensaje->status)->toBe(SmsStatus::Dead->value)
        ->and((int) $mensaje->attempts)->toBe(SmsOutbox::MAX_INTENTOS)
        ->and((string) $mensaje->response)->toContain('El transporte rechazo el envio')
        ->and($mensaje->lease_expires_at)->toBeNull();
});

/**
 * EL REPRODUCTOR RECLAMA LO PENDIENTE Y NO LO RESUELTO.
 *
 * REGLA que fija: *un envio que salio no se vuelve a mandar*. El reproductor
 * mira lo que no ha salido: lo pendiente y lo fallido (mientras le queden
 * intentos).
 */
test('test_el_reproductor_reclama_lo_pendiente_y_no_lo_resuelto', function () {
    $pendiente = $this->outbox->encolar('+584121234567', 'Hola');
    $fallido = $this->outbox->encolar('+584121234568', 'Hola otra vez');
    $enviado = $this->outbox->encolar('+584121234569', 'Hola por tercera vez');

    $this->outbox->reclamar($fallido);
    $this->outbox->marcarFallido($fallido, 'El transporte rechazo el envio.');

    $this->outbox->reclamar($enviado);
    $this->outbox->marcarEnviado($enviado, 'SM1234567890');

    $pendientes = $this->outbox->pendientes();

    expect($pendientes)->toContain($pendiente)
        ->and($pendientes)->toContain($fallido)
        ->and($pendientes)->not->toContain($enviado);
});

/**
 * Y EL PROGRAMADO SE RESPETA: un mensaje con hora no sale antes de ella.
 *
 * REGLA que fija: *el mensaje programado espera su hora*. El `scheduled_at` es
 * la puerta del v2, y el transporte no decide cuando sale.
 */
test('test_un_mensaje_programado_no_sale_antes_de_su_hora', function () {
    $programado = $this->outbox->encolar(
        '+584121234567',
        'Hola',
        programadoPara: now()->addHour()
    );

    expect($this->outbox->pendientes())->not->toContain($programado);

    // Y CUANDO LLEGA SU HORA, ES PENDIENTE.
    DB::table('sms_messages')->where('id', $programado)->update(['scheduled_at' => now()->subMinute()]);

    expect($this->outbox->pendientes())->toContain($programado);
});

/**
 * Y UN MENSAJE QUE NO EXISTE NO SE MARCA: se dice con un codigo, no con un
 * fallo mudo.
 *
 * REGLA que fija: *el fallo del dominio es un CODIGO*. Y este es de
 * DIAGNOSTICO: lo ve el operador en la consola, no una persona en una pantalla.
 */
test('test_un_mensaje_que_no_existe_no_se_marca', function () {
    expect(fn () => $this->outbox->marcarEnviado(999, 'SM1234567890'))
        ->toThrow(DomainException::class, null, DomainErrorCode::SMS_DIAGNOSTICO_MENSAJE_INEXISTENTE);

    expect(fn () => $this->outbox->marcarFallido(999, 'El transporte rechazo el envio.'))
        ->toThrow(DomainException::class, null, DomainErrorCode::SMS_DIAGNOSTICO_MENSAJE_INEXISTENTE);
});
