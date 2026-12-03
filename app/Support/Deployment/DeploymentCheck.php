<?php

namespace App\Support\Deployment;

/**
 * UNA comprobacion del despliegue, con su veredicto.
 *
 * Es un dato y nada mas: la comprobacion (que se ha mirado) y su veredicto
 * (si esta, si avisa, si falta). El comando decide el codigo de salida a
 * partir de estos objetos, y el operador lee el detalle.
 *
 * Y LOS TRES ESTADOS, porque son tres hechos distintos:
 *
 *  - `ok`: la precondicion esta;
 *  - `warning`: no es un fallo, pero alguien tiene que mirar (un interruptor
 *    encendido, un transporte de correo que no envia);
 *  - `failed`: la precondicion NO esta, y el despliegue no esta listo.
 */
final readonly class DeploymentCheck
{
    /**
     * La precondicion esta.
     */
    public const OK = 'ok';

    /**
     * La precondicion NO esta: el despliegue no esta listo.
     */
    public const FAILED = 'failed';

    /**
     * No es un fallo, pero alguien tiene que mirarlo.
     */
    public const WARNING = 'warning';

    public function __construct(
        /**
         * La clave de la comprobacion: su nombre, en ingles.
         */
        public string $key,
        /**
         * Lo que se comprueba, en castellano.
         */
        public string $label,
        /**
         * El veredicto: `ok`, `warning` o `failed`.
         */
        public string $status,
        /**
         * Lo que se ha visto. En un fallo, esto NOMBRA lo que falta.
         */
        public string $detail,
    ) {}

    /**
     * Esta comprobacion FALLA.
     */
    public function failed(): bool
    {
        return $this->status === self::FAILED;
    }

    /**
     * Esta comprobacion AVISA.
     */
    public function warns(): bool
    {
        return $this->status === self::WARNING;
    }
}
