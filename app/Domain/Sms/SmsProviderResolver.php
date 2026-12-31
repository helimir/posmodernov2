<?php

namespace App\Domain\Sms;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Models\SmsProvider;
use Illuminate\Database\Connection;
use Illuminate\Http\Client\Factory;
use Psr\Log\LoggerInterface;

/**
 * EL RESOLVEDOR del transporte: la fila del proveedor y su IMPLEMENTACION.
 *
 * REGLA que fija esta clase: *el dominio declara el CONTRATO y la
 * implementacion la cumple*. El dominio (`SmsGateway`) no sabe que existe
 * Twilio: sabe que hay un transporte que coge un texto y devuelve un
 * resultado. Y aqui es donde se decide que transporte es el de cada fila del
 * catalogo.
 *
 * Y LA RESOLUCION ES UNA SOLA PUERTA: `resolver()` devuelve la
 * IMPLEMENTACION (y falla si el transporte no la tiene). La otra pregunta —si
 * un transporte la tiene o no— la hace la administracion (`SmsTransports`), que
 * es de la aplicacion: preguntar por un transporte no es enviar por un
 * transporte, y una pregunta no puede ser un fallo.
 *
 * Y UN TRANSPORTE SIN IMPLEMENTACION NO SE EMULA: el error lo dice con
 * mensaje. Un actor emulado mandaria SMS que no salen, y el operador veria
 * "enviado" en el informe.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: el envio ocurre en segundo plano
 * (el trabajador de la cola, y el comando que la reprise), y su fallo no lo ve
 * ninguna pantalla: lo ve el operador en la consola o en el log. Por eso su
 * frase viaja en el `detail` del codigo, que es texto libre, y no en el
 * catalogo.
 *
 * @frases diagnostico
 */
final readonly class SmsProviderResolver
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $registro,
        private Factory $http,
    ) {}

    /**
     * El TRANSPORTE de un mensaje: la implementacion de su proveedor.
     *
     * @throws DomainException Cuando el proveedor no existe, esta apagado o no
     *                         tiene implementacion.
     */
    public function resolver(int $proveedorId): SmsGateway
    {
        $fila = $this->connection->table('sms_providers')->where('id', $proveedorId)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::SMS_DIAGNOSTICO_TRANSPORTE_INEXISTENTE, [
                'detail' => "El transporte de SMS {$proveedorId} no existe.",
            ]);
        }

        if (! (bool) $fila->status) {
            throw new DomainException(DomainErrorCode::SMS_DIAGNOSTICO_TRANSPORTE_INACTIVO, [
                'provider' => (string) $fila->code,
                'detail' => "El transporte de SMS '{$fila->code}' esta apagado.",
            ]);
        }

        return $this->implementacion((string) $fila->code, (int) $fila->id);
    }

    /**
     * Las VARIABLES que necesita un transporte, y si estan puestas.
     *
     * Y UN TRANSPORTE SIN IMPLEMENTACION NO NECESITA NINGUNA: no hay a quien
     * preguntarle, y se responde con la lista vacia.
     *
     * @return array<string, bool> El nombre de la variable y si esta puesta.
     */
    public function credenciales(int $proveedorId): array
    {
        $fila = $this->connection->table('sms_providers')->where('id', $proveedorId)->first();

        if ($fila === null || ! SmsTransports::tieneImplementacion((string) $fila->code)) {
            return [];
        }

        return $this->resolver($proveedorId)->credenciales();
    }

    /**
     * LA IMPLEMENTACION del transporte.
     *
     * Y EL DOMINIO SOLO RAMIFICA SOBRE EL CODIGO del transporte: el codigo es
     * un dato generico del catalogo, y un codigo sin implementacion es un
     * ERROR CON MENSAJE, no un silencio.
     *
     * @throws DomainException Cuando el transporte no tiene implementacion.
     */
    private function implementacion(string $codigo, int $proveedorId): SmsGateway
    {
        return match ($codigo) {
            'local' => new LocalSmsGateway($this->registro),
            'twilio' => new TwilioSmsGateway($this->proveedor($proveedorId), $this->http),
            default => throw new DomainException(
                DomainErrorCode::SMS_DIAGNOSTICO_TRANSPORTE_SIN_IMPLEMENTACION,
                [
                    'provider' => $codigo,
                    'detail' => "El transporte de SMS '{$codigo}' no tiene implementacion en esta version: no puede enviar.",
                ]
            ),
        };
    }

    /**
     * La FILA del proveedor: la que lleva el prefijo de sus credenciales.
     */
    private function proveedor(int $proveedorId): SmsProvider
    {
        $proveedor = SmsProvider::query()->find($proveedorId);

        if ($proveedor === null) {
            throw new DomainException(DomainErrorCode::SMS_DIAGNOSTICO_TRANSPORTE_INEXISTENTE, [
                'detail' => "El transporte de SMS {$proveedorId} no existe.",
            ]);
        }

        return $proveedor;
    }
}
