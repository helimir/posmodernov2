<?php

namespace Tests\Fixtures;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use RuntimeException;

/**
 * El FIXTURE del escaner de las frases del DOMINIO (F3-27).
 *
 * Y POR QUE EXISTE: un escaner que no escanea pasa en VERDE. Este fichero
 * trae, a proposito, las formas que el escaner tiene que ver: una excepcion
 * pelada con la frase dentro (el caso que el dominio ya no debe tener), y un
 * codigo de COPY con una frase en los parametros (el copy que se ha colado
 * donde solo deberian ir DATOS).
 *
 * Y NO ES CODIGO DEL DOMINIO: vive en `tests/Fixtures`, que el escaner del
 * dominio no escanea (el escanea `app/Domain`).
 */
final class DomainLiteralFixture
{
    /**
     * Una excepcion PELADA: la frase va en el mensaje, como antes de la
     * F3-21. El escaner tiene que verla.
     */
    public function fraseEnElMensaje(): void
    {
        throw new RuntimeException('El talonario de contingencia 7 no existe.');
    }

    /**
     * Un codigo de COPY con una FRASE en los parametros: el copy se ha
     * colado donde solo deberian ir DATOS. El escaner tiene que verlo.
     */
    public function fraseEnUnCodigoDeCopy(): void
    {
        throw new DomainException(
            DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE,
            ['detail' => 'El talonario de contingencia 7 no existe.']
        );
    }
}
