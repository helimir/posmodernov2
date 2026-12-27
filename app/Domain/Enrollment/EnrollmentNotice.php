<?php

namespace App\Domain\Enrollment;

use App\Domain\Delivery\DocumentDelivery;
use App\Domain\Exceptions\DomainException;
use App\Jobs\DeliverEnrollmentNotice;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Connection;
use Throwable;

/**
 * EL AVISO del alta: el correo que le dice a quien pidio el alta que su
 * solicitud esta registrada y espera.
 *
 * REGLA que fija esta clase: *el aviso es un TRABAJO EN COLA, y su fallo no
 * es un fallo de la puerta*. Una peticion publica no puede depender de un
 * servidor de correo: si el transporte esta caido, la puerta caeria con el, y
 * una puerta caida no registra solicitudes. Por eso el aviso se encola, y por
 * eso un fallo de la cola queda en el ACUSE y no en un 500.
 *
 * Y EL AVISO NO ES EL APROBADO: el correo dice que la solicitud ESPERA a que
 * un administrador la apruebe. El que aprueba es el administrador, y su
 * credencial se la da el administrador: un aviso con la contrasena de alguien
 * es un correo robado.
 *
 * Y EL AVISO VA SOLO AL CORREO DE QUIEN LO PIDIO, y no dice si ese correo ya
 * existia en el sistema: el aviso habla de la solicitud, no del sistema.
 *
 * Y EL ACUSE lo dice la tabla general (`document_deliveries`): una fila por
 * (documento, canal, mensaje). El tipo de documento es `enrollment_request`
 * y el tipo de mensaje es `registration`, y por eso el correo de la
 * cotizacion puede adoptar la misma machinery sin tocar una linea.
 */
final readonly class EnrollmentNotice
{
    /**
     * El TIPO de documento del acuse: la solicitud de alta.
     */
    public const TIPO_DOCUMENTO = 'enrollment_request';

    /**
     * El TIPO de MENSAJE del acuse: el aviso del ALTA.
     *
     * Y POR QUE EL MENSAJE TAMBIEN ENTRA EN LA CLAVE: un documento puede
     * tener varios mensajes por el mismo canal (este y el aviso de la
     * caducidad), y cada uno necesita su fila para decir si llego.
     */
    public const TIPO_MENSAJE = 'registration';

    public function __construct(
        private Connection $connection,
        private DocumentDelivery $delivery,
        private Dispatcher $bus,
    ) {}

    /**
     * DECIDE el aviso de una solicitud de alta, y lo encola.
     *
     * Y EL ACUSE SE ESCRIBE ANTES DE ENCOLAR: si el proceso muere entre las
     * dos cosas, el reproductor encuentra el aviso sin enviar y lo encola. Al
     * reves, un aviso que se decidio y no llego a la cola no deja rastro, y se
     * pierde en silencio.
     *
     * Y SI LA COLA ESTA CAIDA, NO SE PROPAGA: la solicitud ya esta
     * registrada y no se deshace. El fallo queda en el acuse, que es donde
     * queda todo, y el reproductor lo recoge.
     *
     * @return int|null El identificador del acuse, o `null` si no hubo aviso
     *                  (la solicitud no existe, o no tiene correo, o la cola
     *                  esta caida).
     */
    public function schedule(int $requestId): ?int
    {
        $solicitud = $this->connection->table('enrollment_requests')
            ->where('id', $requestId)
            ->first();

        if ($solicitud === null) {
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
            $this->bus->dispatch(new DeliverEnrollmentNotice((int) $acuse->id));
        } catch (DomainException $fallo) {
            // EL FALLO TIPADO NO SE TRAGA: su codigo se pierde si se mezcla
            // con el generico (F3-24).
            throw $fallo;
        } catch (Throwable $fallo) {
            // LA COLA ESTA CAIDA: el aviso no sale, pero la solicitud ya esta
            // registrada y no se deshace. El fallo queda en el acuse.
            $this->delivery->marcarFallido((int) $acuse->id, $fallo->getMessage());

            return null;
        }

        return (int) $acuse->id;
    }
}
