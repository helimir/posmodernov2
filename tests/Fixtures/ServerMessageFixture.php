<?php

namespace Tests\Fixtures;

/**
 * El FIXTURE del escaner del copy A PELO (F3-13b).
 *
 * REGLA que fija este fixture: *el escaner tiene que ver algo*. Un escaner
 * que no escanea pasa en verde sin comprobar nada, y su garantia es una
 * promesa. Este fichero lleva, a proposito, un mensaje escrito a mano en un
 * `errorMsg`, y la prueba comprueba que el escaner lo ve y con que tipo.
 *
 * Y NO ES CODIGO DE LA APLICACION: vive en las pruebas, en un directorio que
 * la aplicacion no carga, y su unico trabajo es romper el escaner si este
 * deja de escanear.
 */
final class ServerMessageFixture
{
    /**
     * Un `errorMsg` escrito a mano: el escaner lo tiene que ver.
     *
     * @return array<string, string>
     */
    public function mensajeAPelo(): array
    {
        return [
            'errorMsg' => 'Este mensaje esta escrito en el codigo y no en el catalogo.',
        ];
    }
}
