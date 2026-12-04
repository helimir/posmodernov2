<?php

namespace Tests\Support;

/**
 * La MEDICION del coste del catalogo (F3-25).
 *
 * REGLA que hace ejecutable: *el catalogo se mide, y su coste tiene un TECHO*.
 *
 * EL PROBLEMA que esta medicion cierra: el catalogo Crece con cada unidad, y
 * nada lo vigila. Antes de esta medicion, el catalogo entero viajaba en la
 * prop compartida de Inertia, y por eso viajaba en CADA pagina: 1 220
 * claves, 83 332 bytes de JSON y 20 835 con gzip, y pagaba 23 052 bytes con
 * gzip en la pagina del mostrador (el 68 % de la pagina).
 *
 * Y LO QUE SE MIDE, con nombre:
 *
 *  - el JSON del catalogo de UN idioma (el activo, con el de respaldo
 *    debajo): es lo que pesa el copy.
 *  - su peso con GZIP: es lo que viaja por la red.
 *  - el peso de UNA PAGINA del mostrador CON el catalogo y SIN el: es lo
 *    que paga el cliente en cada pantalla.
 *
 * Y EL JSON LLEVA LOS ACENTOS: `JSON_UNESCAPED_UNICODE` los deja como son.
 * Un catalogo con los acentos escapados (`\u00e1` pesa seis bytes) pesa mas
 * y se lee peor en cualquier herramienta que lo mire.
 */
final class CatalogCost
{
    /**
     * El TECHO del catalogo ENTERO, en bytes de JSON.
     *
     * Y POR QUE 100 000: el catalogo son 1 220 claves y 83 332 bytes de JSON
     * hoy (el ingles, que es la fuente). El techo deja un 20 % de margen
     * (unas 240 claves) y esta por debajo del peso de una pagina con su
     * JavaScript: el copy nunca puede ser lo mas pesado que se descarga.
     */
    public const TECHO_JSON = 100000;

    /**
     * El TECHO del catalogo ENTERO, con gzip.
     *
     * Y POR QUE 25 000: el catalogo son 20 835 bytes con gzip hoy. El techo
     * deja un 20 % de margen (unas 120 claves) y esta por debajo del peso del
     * JavaScript de la aplicacion (285 KB con gzip): el copy no puede ser lo
     * mas pesado que se descarga.
     */
    public const TECHO_GZIP = 25000;

    /**
     * El TECHO de lo que el copy PAGA en una pagina, con gzip.
     *
     * Y POR QUE 5 000: esta es la cifra que ve el cliente. La pagina del
     * mostrador (`/caja`) pesa 13 871 bytes con gzip, y sin copy pesa 11 046:
     * el copy pagaba 23 052 bytes (el 68 % de la pagina) y con la particion
     * por areas paga 2 825 (el 20 %).
     *
     * Y EL MARGEN es de un 77 % sobre lo que mide hoy: el techo tiene que
     * dejar crescer el copy, pero no en silencio. Un copy que se dispara es un
     * copy que nadie ha leido.
     */
    public const TECHO_PAGINA = 5000;

    /**
     * El COSTE de un catalogo: sus claves, su JSON y su JSON con gzip.
     *
     * @param  array<string, string>  $catalogo
     * @return array{claves: int, json: int, gzip: int}
     */
    public static function de(array $catalogo): array
    {
        $json = (string) json_encode($catalogo, JSON_UNESCAPED_UNICODE);

        return [
            'claves' => count($catalogo),
            'json' => strlen($json),
            'gzip' => strlen((string) gzencode($json, 9)),
        ];
    }

    /**
     * El COSTE de una pagina: su HTML, su HTML con gzip y los DATOS que
     * viajan en ella (la prop de Inertia).
     *
     * @return array{html: int, html_gzip: int, datos: int, datos_gzip: int}
     */
    public static function pagina(string $html): array
    {
        $datos = self::datosDe($html);

        return [
            'html' => strlen($html),
            'html_gzip' => strlen((string) gzencode($html, 9)),
            'datos' => strlen($datos),
            'datos_gzip' => strlen((string) gzencode($datos, 9)),
        ];
    }

    /**
     * Los DATOS de la pagina: el atributo `data-page` de Inertia, que es
     * donde viaja la prop compartida (y el catalogo).
     */
    public static function datosDe(string $html): string
    {
        if (preg_match('/data-page="([^"]*)"/', $html, $encontrada) !== 1) {
            return '';
        }

        return $encontrada[1];
    }

    /**
     * El INFORME de la medicion: las cifras, una por linea.
     *
     * Y SE ESCRIBE A LA SALIDA DE ERROR: la medicion tiene que verse en el
     * log de la CI (el coste del catalogo es un dato que se vigila, y un
     * dato que solo existe en el codigo no se vigila).
     *
     * @param  array<string, mixed>  $medidas
     */
    public static function informe(string $titulo, array $medidas): string
    {
        $lineas = ['', '=== '.$titulo.' ==='];

        foreach ($medidas as $nombre => $valor) {
            $lineas[] = '  '.$nombre.': '.$valor;
        }

        $lineas[] = '';

        return implode(PHP_EOL, $lineas);
    }
}
