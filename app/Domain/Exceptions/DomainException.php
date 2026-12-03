<?php

namespace App\Domain\Exceptions;

use RuntimeException;

/**
 * La EXCEPCION DEL DOMINIO: habla CODIGOS, no frases.
 *
 * REGLA que fija esta clase: *el dominio lanza un CODIGO, y la frase vive en
 * el CATALOGO*.
 *
 * EL PROBLEMA que esta clase cierra: el dominio lanzaba `RuntimeException`
 * pelada, con la frase en castellano DENTRO del codigo. El borde la reenviaba
 * tal cual al `errorMsg` del 422, y el usuario leia castellano compilado: un
 * texto que no se traduce, que no se revisa y que nadie busca. El copy es
 * DATO desde F3-13, y el dominio era el ultimo sitio donde habia copy.
 *
 * Y LA FRASE NO VIVE AQUI: la clase lleva el CODIGO (estable), los
 * PARAMETROS (los datos que la frase usa) y un MENSAJE DE RESPALDO (un
 * diagnostico tecnico, para el log y para el `catch` generico). El texto que
 * ve la persona lo resuelve el BORDE, en un solo sitio, contra el catalogo.
 *
 * Y EL RESPALDO NUNCA ESTA VACIO: una excepcion del dominio que cae en un
 * `catch` generico sigue ensenando algo, y ese algo dice el codigo y sus
 * parametros. Un respaldo mudo seria un fallo sin diagnostico.
 *
 * Y EL CODIGO ES UN DATO, no un literal suelto: la lista de los codigos que
 * el dominio puede lanzar esta DECLARADA en `DomainErrorCode`, y un test
 * afirma que todo codigo declarado esta sembrado en el catalogo (en los dos
 * idiomas) y que ninguna clave del catalogo sobra.
 */
class DomainException extends RuntimeException
{
    /**
     * @param  string  $errorCode  El codigo ESTABLE del fallo (el que se
     *                             busca, el que se traduce y el que se
     *                             documenta).
     * @param  array<string, string|int|float>  $parameters  Los datos que la
     *                                                       FRASE del catalogo
     *                                                       usa (`{venta}`,
     *                                                       `{detalle}`).
     * @param  string|null  $fallbackMessage  El diagnostico tecnico para el
     *                                        log. Si no se declara, lo
     *                                        construye la clase con el
     *                                        codigo y los parametros.
     */
    public function __construct(
        private readonly string $errorCode,
        private readonly array $parameters = [],
        ?string $fallbackMessage = null,
    ) {
        parent::__construct($fallbackMessage ?? self::respaldoDe($errorCode, $parameters));
    }

    /**
     * El CODIGO del fallo: la clave que el catalogo traduce.
     */
    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * Los PARAMETROS del fallo: los datos que la frase del catalogo
     * interpola.
     *
     * @return array<string, string|int|float>
     */
    public function parameters(): array
    {
        return $this->parameters;
    }

    /**
     * El RESPALDO por defecto: el codigo y sus parametros.
     *
     * REGLA que fija este metodo: *el respaldo es un DIAGNOSTICO, no copy*.
     * No es la frase que ve la persona (esa vive en el catalogo): es la linea
     * que se escribe en el log cuando el fallo no pasa por el borde.
     *
     * @param  array<string, string|int|float>  $parameters
     */
    private static function respaldoDe(string $errorCode, array $parameters): string
    {
        if ($parameters === []) {
            return '['.$errorCode.']';
        }

        $partes = [];

        foreach ($parameters as $nombre => $valor) {
            $partes[] = $nombre.'='.$valor;
        }

        return '['.$errorCode.'] '.implode(' ', $partes);
    }
}
