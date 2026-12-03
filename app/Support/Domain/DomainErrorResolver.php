<?php

namespace App\Support\Domain;

use App\Domain\Exceptions\DomainException;
use App\Support\I18n\TranslationCatalog;

/**
 * La RESOLUCION del codigo del dominio: UN SOLO SITIO.
 *
 * REGLA que fija esta clase: *el BORDE es quien traduce el codigo del
 * dominio*. El dominio lanza un codigo; aqui se convierte en el texto del
 * CATALOGO, en el idioma activo, con los parametros interpolados.
 *
 * EL PROBLEMA que esta clase cierra: el borde reenviaba el mensaje del
 * dominio tal cual (47 sitios), y el usuario leia castellano compilado. Con
 * esta clase, los 47 capturan la excepcion TIPADA y delegan aqui: el texto
 * sale del catalogo, se traduce, se revisa y se busca.
 *
 * Y SI EL CODIGO NO ESTA EN EL CATALOGO: lo que sale es el CODIGO. Nunca una
 * cadena vacia: un fallo sin texto es un fallo sin informacion, y el codigo
 * es al menos algo que se puede buscar.
 */
class DomainErrorResolver
{
    public function __construct(
        private readonly TranslationCatalog $catalog,
    ) {}

    /**
     * El TEXTO que ve la persona: el del catalogo, con los parametros.
     */
    public function resolve(DomainException $fallo): string
    {
        return $this->catalog->translateCode(
            $fallo->errorCode(),
            $fallo->parameters(),
        );
    }
}
