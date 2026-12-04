<?php

namespace Tests\Fixtures\DomainErrorOrderFixture;

use App\Domain\Exceptions\DomainException;
use Throwable;

/**
 * El fixture del ORDEN de los `catch`: el GENERICO antes del TIPADO.
 *
 * REGLA que fija: *el `catch` de la excepcion TIPADA va antes del `catch`
 * generico*. PHP comprueba los `catch` en orden, asi que con el orden
 * equivocado la excepcion tipada cae en el generico y el codigo del dominio
 * se pierde.
 *
 * Y ESTE FICHERO ESTA MAL A PROPOSITO: el escaner tiene que encontrarlo, y
 * un escaner que no encuentra nada no prueba nada.
 */
final class OrdenIncorrecto
{
    /**
     * El `catch` generico va PRIMERO: la excepcion tipada nunca llega a su
     * sitio, y el codigo se pierde.
     */
    public function ejecuta(callable $accion): void
    {
        try {
            $accion();
        } catch (Throwable $fallo) {
            throw $fallo;
        } catch (DomainException $fallo) {
            throw $fallo;
        }
    }
}
