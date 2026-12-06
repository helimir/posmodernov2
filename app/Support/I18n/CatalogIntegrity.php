<?php

namespace App\Support\I18n;

use Database\Seeders\LanguageCatalogSeeder;

/**
 * LA INTEGRIDAD DEL CATALOGO: el de la BASE y el del CODIGO.
 *
 * REGLA que fija esta clase: *el catalogo de una base es el del codigo, y
 * cuando no lo es, la comprobacion DICE que clave falta*.
 *
 * EL PROBLEMA que esta clase cierra: *nadie miraba si la base de una
 * instalacion tenia el catalogo del codigo*. El catalogo del codigo lo declara
 * el sembrador (el copy vive en el codigo y se SIEMBRA), y el de la base son
 * las filas de `language_translations`. Son DOS verdades, y nada las ataba:
 * una base con el catalogo VIEJO servia un texto viejo (o la clave en crudo),
 * y el que lo descubria era el que probaba contra ella.
 *
 * Y EN EL E2E eso fue un ROJO HEREDADO: la F3-25 partio el catalogo por areas
 * (la prop compartida lleva solo el `common.*` y el resto viaja por areas, en
 * recursos aparte) y el E2E seguia buscando el copy en la prop compartida. El
 * E2E se caia con "el catalogo no tiene la clave 'pos.register.notice'", que
 * no dice si falta la clave, el area o el idioma.
 *
 * Y LA COMPARACION es entre las DOS verdades, no entre una y una lista
 * escrita a mano: el codigo DECLARA (el sembrador) y la base RESUELVE (el
 * motor, con su cadena de respaldo). Lo que no se resuelve, no esta.
 *
 * Y ESTA CLASE NO ES EL DOMINIO: no habla de ventas, ni de STOCK, ni de
 * comprobantes fiscales. Habla del COPY y de la BASE: de si la base de una
 * instalacion puede servir el copy que el codigo declara.
 */
final readonly class CatalogIntegrity
{
    public function __construct(
        private TranslationCatalog $catalogo,
    ) {}

    /**
     * Las CLAVES del catalogo del CODIGO que la base NO tiene, con su AREA.
     *
     * REGLA que fija este metodo: *la comprobacion NOMBRA la clave que falta y
     * su area*. Un nombre de clave sin area no dice por donde se la pide: el
     * area es el prefijo de la clave, y es lo que el E2E necesita para pedir
     * el area por el recurso.
     *
     * @return list<array{key: string, area: string}>
     */
    public function missingKeys(string $locale): array
    {
        $declaradas = (new LanguageCatalogSeeder)->catalogoDe($locale);

        if ($declaradas === []) {
            return [];
        }

        $base = $this->catalogo->catalog($locale);

        $faltan = [];

        foreach (array_keys($declaradas) as $clave) {
            if (array_key_exists($clave, $base)) {
                continue;
            }

            $faltan[] = [
                'key' => $clave,
                'area' => $this->catalogo->areaDe($clave),
            ];
        }

        return $faltan;
    }

    /**
     * ¿La base tiene el catalogo del CODIGO, en un idioma?
     *
     * REGLA que fija este metodo: *la base esta al dia cuando no falta
     * ninguna clave del catalogo del codigo*. Y UN IDIOMA QUE EL CODIGO NO
     * DECLARA NO ESTA AL DIA: el codigo no tiene copy para el, y una base sin
     * copy no es una base al dia.
     */
    public function isComplete(string $locale): bool
    {
        if ((new LanguageCatalogSeeder)->catalogoDe($locale) === []) {
            return false;
        }

        return $this->missingKeys($locale) === [];
    }

    /**
     * Los IDIOMAS que declara el codigo.
     *
     * Y PARA QUE SE PUEDA DECIR: el que vigila (el despliegue) no tiene que
     * saber que el codigo declara dos idiomas: pregunta, y este dice.
     *
     * @return list<string>
     */
    public function declaredLocales(): array
    {
        return array_keys((new LanguageCatalogSeeder)->idiomas());
    }

    /**
     * Las CLAVES que el CODIGO declara, en un idioma.
     *
     * Y PARA QUE SE PUEDA DECIR: el numero de claves es lo que le dice a
     * quien instala que el catalogo de su base no esta vacio de casualidad.
     */
    public function declaredKeys(string $locale): int
    {
        return count((new LanguageCatalogSeeder)->catalogoDe($locale));
    }

    /**
     * Las CLAVES que faltan, en TODOS los idiomas que declara el codigo.
     *
     * REGLA que fija este metodo: *se miran TODOS los idiomas del codigo*,
     * no solo el activo. El ingles es la FUENTE del catalogo: si a la base le
     * faltan sus filas, el espanol sale del respaldo... que tampoco esta. Y
     * una instalacion que sirve en un idioma que no tiene copy no esta lista,
     * aunque el otro idioma este perfecto.
     *
     * Y POR QUE AQUI Y NO EN EL QUE COMPRUEBA: el que vigila (el E2E, el
     * despliegue) solo tiene que preguntar; quien sabe que idiomas declara
     * el codigo es esta clase, que ya lo sabe.
     *
     * @return array<string, list<array{key: string, area: string}>>
     */
    public function missingKeysByLocale(): array
    {
        $faltan = [];

        foreach (array_keys((new LanguageCatalogSeeder)->idiomas()) as $locale) {
            $faltantes = $this->missingKeys($locale);

            if ($faltantes === []) {
                continue;
            }

            $faltan[$locale] = $faltantes;
        }

        return $faltan;
    }
}
