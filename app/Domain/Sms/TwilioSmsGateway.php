<?php

namespace App\Domain\Sms;

use App\Models\SmsProvider;
use Illuminate\Http\Client\Factory;

/**
 * EL TRANSPORTE DE TWILIO: el primero REAL.
 *
 * REGLA que fija esta clase: *el transporte real habla con el tercero y dice
 * lo que respondio*. Y NO LANZA: un transporte que falla se cuenta como un
 * fallo, con su motivo, y no como una excepcion. El motivo es lo que se
 * escribe en la fila del mensaje, y es lo que el operador ve en el informe.
 *
 * Y LAS CREDENCIALES NO ESTAN AQUI: la fila del proveedor guarda el PREFIJO
 * de la variable de entorno, y el secreto se resuelve en RUNTIME, en el momento
 * de usarlo (ADR-0009). Un secreto ausente NO es un error de arranque: es un
 * fallo de ESTE envio, con su motivo, y el mensaje se queda en `failed` para
 * que el operador lo vea y lo arregle.
 *
 * Y EL NUMERO DE ENVIO es lo que se escribe cuando lo aceptan: es lo unico
 * que permite auditar despues que salio (y es lo que Twilio devuelve, su
 * `sid`).
 *
 * Y LA PROGRAMACION la pone el v2, no el transporte: el `scheduled_at` del
 * outbox es la puerta del sistema (el mensaje no sale antes de su hora), y el
 * reproductor lo manda cuando llega. El transporte solo manda.
 */
final readonly class TwilioSmsGateway implements SmsGateway
{
    /**
     * La URL del envio de Twilio: la cuenta, el numero de envio y el cuerpo.
     */
    private const URL = 'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json';

    public function __construct(
        private SmsProvider $proveedor,
        private Factory $http,
    ) {}

    /**
     * Las VARIABLES que Twilio necesita, y si estan puestas.
     *
     * Y LOS NOMBRES COMPLETOS, con el prefijo delante: lo que el operador
     * tiene que poner en el entorno es el nombre entero.
     *
     * @return array<string, bool>
     */
    public function credenciales(): array
    {
        $variables = [];

        foreach (['ACCOUNT_SID', 'AUTH_TOKEN', 'FROM'] as $variable) {
            $valor = $this->proveedor->credential($variable);

            $variables[$this->nombreDe($variable)] = $valor !== null && $valor !== '';
        }

        return $variables;
    }

    /**
     * El NOMBRE COMPLETO de una variable: el prefijo del proveedor delante.
     */
    private function nombreDe(string $variable): string
    {
        return $this->proveedor->credential_env_prefix.'_'.strtoupper($variable);
    }

    /**
     * Manda el SMS a Twilio y dice QUE RESPONDIO.
     */
    public function enviar(SmsEnvio $envio): SmsRespuesta
    {
        $cuenta = $this->proveedor->credential('account_sid');
        $token = $this->proveedor->credential('auth_token');
        $remitente = $this->proveedor->credential('from');

        if ($cuenta === null || $cuenta === '' || $token === null || $token === '' || $remitente === null || $remitente === '') {
            return SmsRespuesta::rechazada(
                'El transporte de Twilio no tiene credenciales: revisa las variables de entorno del prefijo '
                .(string) $this->proveedor->credential_env_prefix.'.'
            );
        }

        $respuesta = $this->http
            ->asForm()
            ->withBasicAuth($cuenta, $token)
            ->post(sprintf(self::URL, $cuenta), [
                'To' => $envio->numero,
                'From' => $remitente,
                'Body' => $envio->cuerpo,
            ]);

        if ($respuesta->successful()) {
            $identificador = (string) ($respuesta->json('sid') ?? '');

            return SmsRespuesta::aceptada($identificador !== '' ? $identificador : 'aceptado por el transporte');
        }

        return SmsRespuesta::rechazada($this->motivo($respuesta->status(), $respuesta->body()));
    }

    /**
     * EL MOTIVO del rechazo: el de Twilio si lo dice, y el de la respuesta si
     * no.
     *
     * Y UN RECHAZO SIN MOTIVO NO SE PUEDE CORREGIR, asi que se dice lo que se
     * pueda: el codigo y el texto de la respuesta.
     */
    private function motivo(int $estado, string $cuerpo): string
    {
        $datos = json_decode($cuerpo, true);

        $codigo = is_array($datos) ? (string) ($datos['code'] ?? '') : '';
        $mensaje = is_array($datos) ? (string) ($datos['message'] ?? '') : '';

        if ($codigo !== '' || $mensaje !== '') {
            return trim('El transporte rechazo el envio ('.$estado.'): '.($codigo !== '' ? $codigo.': ' : '').$mensaje);
        }

        return 'El transporte rechazo el envio ('.$estado.'): '.mb_substr($cuerpo, 0, 200);
    }
}
