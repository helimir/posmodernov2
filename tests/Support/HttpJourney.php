<?php

namespace Tests\Support;

/**
 * LOS AYUDANTES DEL CAMINO POR HTTP: lo que se lee de una pagina.
 *
 * REGLA que fija esta clase: *un ayudante que usan dos pruebas vive en
 * `tests/Support/`, no en el fichero de otra prueba*.
 *
 * EL POR QUE: `CatalogHttpJourneyTest` usaba `token_csrf_de()`, que solo
 * existia en `PosHttpJourneyTest`. El fichero reventaba si corria sin el
 * otro, y en la CI no se notaba porque el orden alfabetico ponia al de la caja
 * antes. Un ayudante que solo existe porque otro fichero estaba antes es un
 * ACCIDENTE, no un contrato: el dia que alguien reordena las carpetas, la
 * suite se cae por una linea de codigo que no tiene nada que ver con lo que
 * prueba.
 *
 * Y POR QUE UNA CLASE Y NO DOS FUNCIONES SUELTAS: las funciones globales de
 * PHP se declaran UNA vez por proceso. Un fichero de pruebas que declara una
 * funcion global la declara para todas las demas, y el fichero que la usa se
 * queda sin ella en cuanto el orden cambia. Una clase con metodos ESTATICOS
 * no tiene ese problema: se carga cuando se usa, y siempre.
 *
 * Y QUE HACE: lee el token CSRF del `<meta>` del blade, y lee la pagina de
 * Inertia del atributo `data-page` (con el JSON escapado: se desescapa para
 * poder afirmar sobre el COMPONENTE y las PROPS, y no sobre el HTML).
 */
final class HttpJourney
{
    /**
     * El token CSRF de una pagina: lo lee del `<meta>` del blade.
     *
     * Sin el, TODO POST responde 419: el token firma la peticion y el
     * navegador lo saca de la pagina que esta viendo.
     *
     * @return string El token, o una cadena vacia si la pagina no lo trae.
     */
    public static function tokenCsrf(string $html): string
    {
        if (preg_match('/name="csrf-token" content="([^"]+)"/', $html, $coincidencia) !== 1) {
            return '';
        }

        return $coincidencia[1];
    }

    /**
     * La PAGINA de Inertia que devuelve el servidor: el componente y sus props.
     *
     * El HTML lleva la pagina en el atributo `data-page`, con el JSON
     * escapado. Se lee y se desescapa, para poder afirmar sobre el componente
     * y sobre las props y no sobre el HTML.
     *
     * @return array<string, mixed> La pagina, o un array vacio si el HTML no
     *                              la trae.
     */
    public static function inertiaPage(string $html): array
    {
        if (preg_match('/data-page="([^"]+)"/', $html, $coincidencia) !== 1) {
            return [];
        }

        $json = html_entity_decode($coincidencia[1], ENT_QUOTES, 'UTF-8');

        $pagina = json_decode($json, true);

        return is_array($pagina) ? $pagina : [];
    }
}
