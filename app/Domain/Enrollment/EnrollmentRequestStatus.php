<?php

namespace App\Domain\Enrollment;

/**
 * Los ESTADOS de una solicitud de alta.
 *
 * REGLA que fija este enum: *son TRES, y son cerrados*. Una solicitud
 * PIDE, una solicitud se APRUEBA o se RECHAZA, y no hay un cuarto desenlace:
 * una solicitud que caduca se CIERRA (queda `rejected`, sin autor, porque
 * nadie la rechazo: la cerro el tiempo).
 *
 * Y POR QUE UN ENUM Y NO UN TEXTO SUELTO: el estado es DATO, y ahi se lee.
 * Un `status` escrito a mano en la consulta es un estado que cada sitio
 * escribe a su manera, y una solicitud que nadie sabe si esta pendiente o
 * cerrada es una solicitud que nadie puede atender.
 */
enum EnrollmentRequestStatus: string
{
    /** La solicitud ESPERA: nadie la ha atendido todavia. */
    case Pending = 'pending';

    /** La solicitud se APROBO: una persona quedo instalada con su rol y su ambito. */
    case Approved = 'approved';

    /** La solicitud se RECHAZO (o CADUCO): no se instalo a nadie. */
    case Rejected = 'rejected';

    /**
     * ¿Esta solicitud ESPERA todavia?
     */
    public function isPending(): bool
    {
        return $this === self::Pending;
    }
}
