<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Sms\LocalSmsGateway;
use App\Domain\Sms\SmsEnvio;
use App\Domain\Sms\SmsGateway;
use App\Domain\Sms\SmsProviderResolver;
use App\Domain\Sms\SmsRespuesta;
use App\Domain\Sms\SmsTransports;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * F3-79-d — EL CONTRATO DEL TRANSPORTE Y EL TRANSPORTE LOCAL.
 *
 * REGLA que fija este fichero: *el dominio declara el CONTRATO y el
 * transporte local lo cumple*. El dominio no sabe que existe Twilio: sabe que
 * hay un transporte que coge un texto y devuelve un resultado.
 *
 * Y POR QUE HAY UN TRANSPORTE LOCAL: una instalacion recien hecha tiene el
 * modulo VIVO, y lo que no tiene son credenciales. Un modulo muerto es un
 * modulo que nadie puede ni probar ni enseñar.
 *
 * Y UN TRANSPORTE SIN IMPLEMENTACION NO SE EMULA: el resolutor lo dice con un
 * error con mensaje, y la pantalla avisa. Un actor emulado mandaria SMS que no
 * salen, y el operador veria "enviado" en el informe.
 */
beforeEach(function () {
    $this->seed(SmsProviderSeeder::class);

    $this->resolver = app(SmsProviderResolver::class);
});

/**
 * EL TRANSPORTE LOCAL ESCRIBE EL ENVIO EN EL REGISTRO Y LO ACEPTA.
 *
 * REGLA que fija: *el transporte local no sale a la red*. Escribe el mensaje
 * entero (el numero y el texto) y lo dice.
 */
test('test_el_transporte_local_escribe_el_envio_en_el_registro_y_lo_acepta', function () {
    Log::spy();

    $respuesta = (new LocalSmsGateway(app(LoggerInterface::class)))
        ->enviar(new SmsEnvio('+584121234567', 'Le recordamos su saldo.'));

    expect($respuesta->aceptado)->toBeTrue()
        ->and($respuesta->detalle)->toContain('registro local');

    Log::shouldHaveReceived('info')->once();
});

/**
 * Y NO MIENTE CON SU ESTADO: lo que dice es que lo ACEPTO, y no que llego a
 * ningun telefono.
 *
 * REGLA que fija: *no hay estado "entregado"*. Nadie confirma que el SMS
 * llegara, y un estado que afirma una entrega que nadie ha confirmado obliga a
 * MENTIR.
 */
test('test_el_transporte_local_no_afirma_una_entrega_que_nadie_ha_confirmado', function () {
    Log::spy();

    $respuesta = (new LocalSmsGateway(app(LoggerInterface::class)))
        ->enviar(new SmsEnvio('+584121234567', 'Le recordamos su saldo.'));

    expect($respuesta->detalle)->toContain('no sale a la red')
        ->and($respuesta->instante)->not->toBeNull();
});

/**
 * EL RESOLVEDOR DEVOLVE LA IMPLEMENTACION DEL TRANSPORTE.
 *
 * REGLA que fija: *la fila del proveedor decide que transporte es*. Y el
 * transporte local, que es el unico implementado en esta version, se resuelve
 * sin credenciales y sin red.
 */
test('test_el_resolvedor_devuelve_la_implementacion_del_transporte', function () {
    $local = (int) DB::table('sms_providers')->where('code', 'local')->value('id');

    expect($this->resolver->resolver($local))->toBeInstanceOf(SmsGateway::class)
        ->and($this->resolver->resolver($local))->toBeInstanceOf(LocalSmsGateway::class)
        ->and(SmsTransports::tieneImplementacion('local'))->toBeTrue();
});

/**
 * UN TRANSPORTE INEXISTENTE O APAGADO NO SE RESUELVE.
 *
 * REGLA que fija: *el envio ocurre en segundo plano*, y su fallo no lo ve
 * ninguna pantalla: lo ve el operador en la consola o en el log. Por eso sus
 * frases son DIAGNOSTICOS.
 */
test('test_un_transporte_inexistente_o_apagado_no_se_resuelve', function () {
    expect(fn () => $this->resolver->resolver(9999))
        ->toThrow(DomainException::class, null, 'domain.sms.diagnostico.transporte_inexistente');

    DB::table('sms_providers')->where('code', 'local')->update(['status' => false]);

    $local = (int) DB::table('sms_providers')->where('code', 'local')->value('id');

    expect(fn () => $this->resolver->resolver($local))
        ->toThrow(DomainException::class, null, 'domain.sms.diagnostico.transporte_inactivo');
});

/**
 * UN TRANSPORTE SIN IMPLEMENTACION NO SE EMULA.
 *
 * REGLA que fija: *un transporte declarado y no implementado es una
 * DECLARACION PENDIENTE, no un fallo silencioso*. El resolutor lo dice con un
 * error con mensaje, y la pantalla avisa con el mismo criterio.
 */
test('test_un_transporte_sin_implementacion_no_se_emula', function () {
    // UN TRANSPORTE DECLARADO que no tiene implementacion: el codigo no esta
    // en el `match` del resolutor.
    DB::table('sms_providers')->insert([
        'code' => 'otro',
        'name' => 'Otro transporte',
        'credential_env_prefix' => 'OTRO',
        'supports_scheduling' => false,
        'status' => true,
        'sort_order' => 20,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $otro = (int) DB::table('sms_providers')->where('code', 'otro')->value('id');

    expect(fn () => $this->resolver->resolver($otro))
        ->toThrow(DomainException::class, null, 'domain.sms.diagnostico.transporte_sin_implementacion');

    // Y LA PANTALLA PUEDE PREGUNTARLO sin que la pregunta sea un fallo.
    expect(SmsTransports::tieneImplementacion('otro'))->toBeFalse()
        ->and(SmsTransports::aviso('otro'))->not->toBeNull()
        ->and(SmsTransports::tieneImplementacion('twilio'))->toBeTrue()
        ->and(SmsTransports::aviso('twilio'))->toBeNull();
});

/**
 * Y LA RESPUESTA RECHAZADA LLEVA EL MOTIVO.
 *
 * REGLA que fija: *la respuesta dice si lo acepto y por que no*. El motivo es
 * lo que se escribe en la fila del mensaje, y es lo que el operador ve en el
 * informe.
 */
test('test_la_respuesta_rechazada_lleva_el_motivo', function () {
    $rechazada = SmsRespuesta::rechazada('El transporte rechazo el numero.');

    expect($rechazada->aceptado)->toBeFalse()
        ->and($rechazada->detalle)->toBe('El transporte rechazo el numero.')
        ->and($rechazada->instante)->not->toBeNull();
});
