<?php

namespace Tests\Fixtures;

use RuntimeException;

/**
 * El FIXTURE del escaner del copy A PELO (F3-13b).
 *
 * REGLA que fija este fixture: *el escaner tiene que ver TODAS las formas*.
 * El BORDE escribe un mensaje de muchas maneras, y una regla que solo mira
 * una no certifica nada: el mensaje se escapa por la forma que nadie
 * miraba, y la suite sigue en verde.
 *
 * Y POR QUE UN CASO DE CADA FORMA: las formas son las que el escaner
 * declara, y cada una tiene que estar probada. Si una forma no esta, su
 * regla puede estar rota y nadie se entera: un escaner que solo mira
 * `errorMsg` deja pasar el mensaje de un `abort()` y el de un `throw`.
 *
 * Las formas son:
 *
 *  - `'errorMsg' => <literal>` (el contrato de la API);
 *  - `abort(<literal>)`;
 *  - `abort_if(<condicion>, <codigo>, <literal>)`;
 *  - `throw new <Excepcion>(<literal>)`;
 *  - `['message' => <literal>]`;
 *  - `['error' => <literal>]`;
 *  - un HEREDOC.
 *
 * Y NO ES CODIGO DE LA APLICACION: vive en las pruebas, en un directorio que
 * la aplicacion no carga, y su unico trabajo es romper el escaner si este
 * deja de escanear.
 */
final class ServerMessageFixture
{
    /**
     * El `errorMsg` del contrato de la API.
     *
     * @return array<string, string>
     */
    public function errorMsg(): array
    {
        return [
            'errorMsg' => 'Este mensaje esta en el errorMsg y el escaner lo tiene que ver.',
        ];
    }

    /**
     * El mensaje de un `abort()`.
     */
    public function abort(): string
    {
        abort(404, 'Este mensaje esta en un abort y el escaner lo tiene que ver.');
    }

    /**
     * El mensaje de un `abort_if()`: el primero es la condicion y el
     * segundo el estado.
     */
    public function abortIf(bool $condicion): string
    {
        abort_if($condicion, 404, 'Este mensaje esta en un abort_if y el escaner lo tiene que ver.');
    }

    /**
     * El mensaje de una excepcion lanzada.
     */
    public function excepcion(): void
    {
        throw new RuntimeException('Este mensaje esta en un throw y el escaner lo tiene que ver.');
    }

    /**
     * El mensaje de un `message`.
     *
     * @return array<string, string>
     */
    public function message(): array
    {
        return [
            'message' => 'Este mensaje esta en una clave message y el escaner lo tiene que ver.',
        ];
    }

    /**
     * El mensaje de un `error`.
     *
     * @return array<string, string>
     */
    public function error(): array
    {
        return [
            'error' => 'Este mensaje esta en una clave error y el escaner lo tiene que ver.',
        ];
    }

    /**
     * El mensaje de un HEREDOC: el tokenizador lo ve como otra cosa, y por
     * eso hay que mirarlo aparte.
     */
    public function heredoc(): string
    {
        return <<<'TXT'
            Este mensaje esta en un heredoc y el escaner lo tiene que ver.
            TXT;
    }
}
