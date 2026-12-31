<?php

use App\Domain\Sms\SmsEnvio;
use App\Domain\Sms\SmsProviderResolver;
use App\Domain\Sms\TwilioSmsGateway;
use App\Models\SmsProvider;
use Database\Seeders\SmsProviderSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Http;

/**
 * F3-79-f — EL TRANSPORTE DE TWILIO: EL PRIMERO REAL.
 *
 * REGLA que fija este fichero: *el transporte real habla con el tercero y dice
 * lo que respondio*. Y las credenciales NO estan en la base: la fila guarda el
 * prefijo de la variable de entorno, y el secreto se resuelve en runtime.
 *
 * Y UN SECRETO AUSENTE NO ES UN ERROR DE ARRANQUE: es un fallo de ESTE envio,
 * con su motivo, y el mensaje se queda en `failed` para que el operador lo vea
 * y lo arregle.
 *
 * Y LO QUE SE ESCRIBE CUANDO LO ACEPTAN es su identificador de envio (su
 * `sid`): es lo unico que permite auditar despues que salio.
 */
beforeEach(function () {
    $this->seed(SmsProviderSeeder::class);

    $this->proveedor = SmsProvider::query()->where('code', 'twilio')->firstOrFail();
});

/**
 * PONE las credenciales del transporte en el entorno.
 */
function credenciales_de_twilio(string $cuenta = 'AC123', string $token = 'el-token', string $remitente = '+15550001111'): void
{
    Env::getRepository()->set('TWILIO_ACCOUNT_SID', $cuenta);
    Env::getRepository()->set('TWILIO_AUTH_TOKEN', $token);
    Env::getRepository()->set('TWILIO_FROM', $remitente);
}

/**
 * EL TRANSPORTE MANDA EL SMS A TWILIO Y DEVUELVE SU IDENTIFICADOR.
 *
 * REGLA que fija: *el envio va a la cuenta del proveedor, con su numero y su
 * cuerpo*, y lo que Twilio devuelve es lo que se escribe.
 */
test('test_el_transporte_de_twilio_manda_el_sms_y_devuelve_su_identificador', function () {
    credenciales_de_twilio();

    Http::fake([
        'api.twilio.com/*' => Http::response(['sid' => 'SM1234567890', 'status' => 'queued'], 201),
    ]);

    $respuesta = (new TwilioSmsGateway($this->proveedor, app(Factory::class)))
        ->enviar(new SmsEnvio('+584121234567', 'Le recordamos su saldo.'));

    expect($respuesta->aceptado)->toBeTrue()
        ->and($respuesta->detalle)->toBe('SM1234567890');

    // Y LA PETICION VA A LA CUENTA DEL PROVEEDOR, con su numero y su cuerpo.
    Http::assertSent(function (Request $peticion): bool {
        return $peticion->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC123/Messages.json'
            && $peticion['To'] === '+584121234567'
            && $peticion['From'] === '+15550001111'
            && $peticion['Body'] === 'Le recordamos su saldo.';
    });
});

/**
 * SIN CREDENCIALES NO SALE NADA, Y SE DICE POR QUE.
 *
 * REGLA que fija: *un secreto ausente NO es un error de arranque*. Es un fallo
 * de este envio, con su motivo, y el mensaje se queda en `failed` para que el
 * operador lo vea y lo arregle.
 */
test('test_sin_credenciales_no_sale_nada_y_se_dice_por_que', function () {
    Env::getRepository()->clear('TWILIO_ACCOUNT_SID');
    Env::getRepository()->clear('TWILIO_AUTH_TOKEN');
    Env::getRepository()->clear('TWILIO_FROM');

    Http::fake();

    $respuesta = (new TwilioSmsGateway($this->proveedor, app(Factory::class)))
        ->enviar(new SmsEnvio('+584121234567', 'Le recordamos su saldo.'));

    expect($respuesta->aceptado)->toBeFalse()
        ->and($respuesta->detalle)->toContain('no tiene credenciales')
        ->and($respuesta->detalle)->toContain('TWILIO');

    // Y NO SE SALE NADA A LA RED.
    Http::assertNothingSent();
});

/**
 * UN RECHAZO DE TWILIO VUELVE CON SU MOTIVO.
 *
 * REGLA que fija: *un fallo sin motivo no se puede corregir*. El motivo es lo
 * que Twilio dice (su codigo y su texto), y se escribe en el mensaje.
 */
test('test_un_rechazo_de_twilio_vuelve_con_su_motivo', function () {
    credenciales_de_twilio();

    Http::fake([
        'api.twilio.com/*' => Http::response([
            'code' => 21211,
            'message' => 'The To number is not a valid phone number.',
        ], 400),
    ]);

    $respuesta = (new TwilioSmsGateway($this->proveedor, app(Factory::class)))
        ->enviar(new SmsEnvio('+584121234567', 'Le recordamos su saldo.'));

    expect($respuesta->aceptado)->toBeFalse()
        ->and($respuesta->detalle)->toContain('21211')
        ->and($respuesta->detalle)->toContain('not a valid phone number');
});

/**
 * Y EL RESOLVEDOR DEVUELVE EL TRANSPORTE DE TWILIO.
 *
 * REGLA que fija: *la fila del proveedor decide que transporte es*. Y el de
 * Twilio es el primero real: habla con el tercero.
 */
test('test_el_resolvedor_devuelve_el_transporte_de_twilio', function () {
    expect(app(SmsProviderResolver::class)->resolver((int) $this->proveedor->id))
        ->toBeInstanceOf(TwilioSmsGateway::class);
});
