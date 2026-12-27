<?php

namespace App\Domain\Enrollment;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Exceptions\DomainException;
use App\Jobs\DeliverEnrollmentExpiryNotice;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Connection;
use Throwable;

/**
 * EL AVISO DE LA CADUCIDAD: el correo que le dice a quien pidio el alta que
 * su solicitud CADUCO.
 *
 * REGLA que fija esta clase: *la caducidad NO es un rechazo, y quien pidio el
 * alta tiene que enterarse*. El planificador cierra las solicitudes vencidas
 * (F3-74) SIN AUTOR y SIN MOTIVO, porque no fue una persona quien las
 * rechazo: las cerro el tiempo. Y un hecho que nadie se cuenta no lo cuenta
 * nadie: entre el aviso del alta ("su solicitud esta registrada y espera") y
 * el silencio del planificador habia un hueco, y en ese hueco estaba la
 * persona que pidio el alta.
 *
 * Y EL AVISO DICE LA VERDAD: que la solicitud CADUCO, que la CERRO EL TIEMPO
 * (nadie la rechazo) y que PUEDE VOLVER A PEDIRLA. Y lo ultimo no es un
 * deseo: es lo que hace el dominio (una solicitud ya decidida libera el
 * correo), y sin esa regla el aviso prometeria algo que no podria cumplir.
 *
 * Y SOLO SE AVISA DE LO QUE LA CERRO EL TIEMPO: una solicitud que aun espera
 * no caduco, y una que un administrador rechazo la rechazo una persona. Un
 * aviso de la caducidad de cualquiera de las dos seria una mentira.
 *
 * Y EL AVISO ES UN TRABAJO EN COLA, y su fallo no es un fallo de la puerta:
 * la solicitud ya esta CERRADA (el cierre es un hecho y no se deshace), y el
 * fallo queda en el ACUSE, no en un 500.
 *
 * Y EL ACUSE ES SU PROPIA FILA: el aviso de la caducidad es un SEGUNDO
 * mensaje del mismo documento (la solicitud de alta) y por el mismo canal
 * (el correo) que el aviso del alta, asi que lleva su tipo de mensaje en la
 * clave del acuse (`expiry`). Y EL CANAL NO SE INVENTA: el canal dice el
 * TRANSPORTE, y los dos mensajes van por el correo.
 *
 * Y NO SE REVELA NADA: el aviso va solo al correo de quien pidio la solicitud
 * y no dice si ese correo ya existia en el sistema. El aviso habla de la
 * solicitud, no del sistema.
 */
final readonly class EnrollmentExpiryNotice
{
    /**
     * El TIPO de documento del acuse: la solicitud de alta (la misma del
     * aviso del alta: es la misma fila de la que hablan los dos mensajes).
     */
    public const TIPO_DOCUMENTO = 'enrollment_request';

    /**
     * El TIPO de MENSAJE del acuse: el aviso de la CADUCIDAD.
     *
     * Y ES OTRO MENSAJE, y por eso tiene su fila: el aviso del alta y el
     * aviso de la caducidad son dos mensajes del mismo documento por el
     * mismo canal, y cada uno tiene que decir SI LLEGO por su cuenta.
     */
    public const TIPO_MENSAJE = 'expiry';

    public function __construct(
        private Connection $connection,
        private EnrollmentRequests $solicitudes,
        private DocumentDelivery $delivery,
        private Dispatcher $bus,
    ) {}

    /**
     * DECIDE el aviso de la caducidad de una solicitud, y lo encola.
     *
     * Y EL ACUSE SE ESCRIBE ANTES DE ENCOLAR: si el proceso muere entre las
     * dos cosas, el reproductor encuentra el aviso sin enviar y lo encola. Al
     * reves, un aviso que se decidio y no llego a la cola no deja rastro, y se
     * pierde en silencio.
     *
     * Y SI LA COLA ESTA CAIDA, NO SE PROPAGA: la solicitud ya esta cerrada y
     * no se deshace. El fallo queda en el acuse, que es donde queda todo, y el
     * reproductor lo recoge.
     *
     * @return int|null El identificador del acuse, o `null` si no hubo aviso
     *                  (la solicitud no existe, no la cerro el tiempo, no
     *                  tiene correo, o la cola esta caida).
     */
    public function schedule(int $requestId): ?int
    {
        $solicitud = $this->connection->table('enrollment_requests')
            ->where('id', $requestId)
            ->first();

        if ($solicitud === null) {
            return null;
        }

        // SOLO DE LO QUE CERRO EL TIEMPO: una solicitud que aun espera no
        // caduco, y una que un administrador rechazo la rechazo una persona.
        if (! $this->solicitudes->laCerroElTiempo($requestId)) {
            return null;
        }

        $correo = trim((string) $solicitud->email);

        if ($correo === '') {
            // SIN CORREO NO HAY AVISO: y no hay acuse, porque no hubo envio
            // que acusar.
            return null;
        }

        $acuse = $this->delivery->abrir(
            self::TIPO_DOCUMENTO,
            $requestId,
            DocumentDelivery::CANAL_CORREO,
            self::TIPO_MENSAJE,
            $correo
        );

        try {
            $this->bus->dispatch(new DeliverEnrollmentExpiryNotice((int) $acuse->id));
        } catch (DomainException $fallo) {
            // EL FALLO TIPADO NO SE TRAGA: su codigo se pierde si se mezcla
            // con el generico (F3-24).
            throw $fallo;
        } catch (Throwable $fallo) {
            // LA COLA ESTA CAIDA: el aviso no sale, pero la solicitud ya
            // esta CERRADA y no se deshace. El fallo queda en el acuse.
            $this->delivery->marcarFallido((int) $acuse->id, $fallo->getMessage());

            return null;
        }

        return (int) $acuse->id;
    }
}
