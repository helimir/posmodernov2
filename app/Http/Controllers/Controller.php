<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Support\Domain\DomainErrorResolver;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * La BASE de los controladores: donde se RESUELVE el codigo del dominio.
 *
 * REGLA que fija esta clase: *el fallo del DOMINIO se enseNa con el TEXTO
 * del catalogo, y la resolucion vive aqui*. El dominio lanza un codigo; el
 * borde lo traduce. Y la traduccion tiene UN SOLO sitio: el que resuelve el
 * codigo (`DomainErrorResolver`), al que esta clase delega.
 *
 * Y POR QUE HAY TRES METODOS Y NO UNO: el `catch` del dominio va ANTES del
 * `catch` generico (PHP comprueba los `catch` en orden, y con el orden
 * equivocado la excepcion tipada caeria en el generico y se perderia el
 * codigo). El `catch` generico sigue existiendo para lo que NO es del
 * dominio (un fallo de infraestructura, un error de la base de datos), y ese
 * sigue enseñando su mensaje.
 *
 * Y EL CONTRATO NO CAMBIA: la carta de error sigue siendo
 * `{"errorMsg": "..."}` con un 422. Lo que cambia es DE DONDE sale el texto.
 */
abstract class Controller
{
    /**
     * La RESPUESTA de un fallo del DOMINIO: un 422 con el texto del catalogo.
     *
     * REGLA que fija este metodo: *el codigo del dominio se traduce una
     * vez, en el borde*. El 422 y el campo `errorMsg` son los de siempre.
     */
    protected function falloDelDominio(DomainException $fallo): JsonResponse
    {
        return response()->json(['errorMsg' => $this->mensajeDelDominio($fallo)], 422);
    }

    /**
     * El TEXTO de un fallo del DOMINIO: el del catalogo, con los parametros.
     */
    protected function mensajeDelDominio(DomainException $fallo): string
    {
        return app(DomainErrorResolver::class)->resolve($fallo);
    }

    /**
     * El TEXTO de cualquier fallo: el del catalogo si es del dominio, y su
     * propio mensaje si no lo es.
     *
     * Y POR QUE EXISTE: hay borde que reenvia el fallo a un sitio que no es
     * un `catch` (un helper compartido, un log). Esos sitios no pueden
     * distinguir el tipo de la excepcion con un `catch`, y esta es la forma
     * de que la distincion no se pierda por el camino.
     */
    protected function mensajeDelFallo(RuntimeException $fallo): string
    {
        return $fallo instanceof DomainException
            ? $this->mensajeDelDominio($fallo)
            : $fallo->getMessage();
    }
}
