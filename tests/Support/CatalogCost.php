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
 * gzip en la pagina del mostrador (el 68 % del peso de la pagina).
 *
 * Y LO QUE SE MIDE, con nombre:
 *
 *  - el JSON de UN AREA (el bote que el navegador se descarga) y su peso con
 *    GZIP: es lo que pesa el copy.
 *  - el peso de UNA PAGINA del mostrador CON el catalogo y SIN el: es lo
 *    que paga el cliente en cada pantalla.
 *
 * Y EL TECHO es POR AREA (F3-29): el techo viejo media el catalogo ENTERO, y
 * con la particion por areas esa suma ya no viaja por ningun sitio (lo que
 * viaja es el `common.*` en la prop y el bote de un area por recurso). Un
 * techo que mide una cifra que nadie descarga no vigila nada: vigila el
 * area, que es lo que el navegador baja de una vez.
 *
 * Y EL TECHO DEL CATALOGO ENTERO ESTA RETIRADO (F3-32), con su motivo: desde
 * la F3-32 el `common` tambien es un area, y la prop compartida NO lleva
 * NINGUN copy. La suma de las 1 220 claves no la baja nadie de una vez: la
 * baja el navegador, area por area, y cada area tiene su propio techo. Un
 * techo que mide una suma que nadie descarga no vigila nada; el que vigila es
 * el del area (lo que se descarga) y el de la pagina (que ya no lleva copy).
 *
 * Y EL JSON LLEVA LOS ACENTOS: `JSON_UNESCAPED_UNICODE` los deja como son.
 * Un catalogo con los acentos escapados (`\u00e1` pesa seis bytes) pesa mas
 * y se lee peor en cualquier herramienta que lo mire.
 */
final class CatalogCost
{
    /**
     * El TECHO de UN AREA del catalogo, en bytes de JSON.
     *
     * Y POR QUE EL TECHO ES POR AREA y NO DEL CATALOGO ENTERO (F3-29): el
     * techo viejo media una SUMA que YA NO VIAJA POR NINGUN SITIO. Con la
     * particion por area de la F3-25, el catalogo entero no viaja en la prop
     * compartida: lo que viaja es el `common.*` (en la prop) y el bote de UN
     * area por recurso (`GET /i18n/{locale}/{area}`, con cache). Medir la
     * suma era medir una cifra que el navegador NUNCA descarga de una vez:
     * el techo vigilaba un gasto que no existe y dejaba sin vigilar el que si
     * (un area que se dispara).
     *
     * Y POR QUE 40 000: el area mas grande es `domain` (la que crece con el
     * dominio: 249 claves, 32 215 bytes de JSON medidos con esta unidad), y
     * el techo deja un 24 % de margen. Es menos de la mitad del techo viejo
     * del catalogo entero, asi que un area nunca pesa mas de lo que pesaba
     * el catalogo COMPLETO en cada pagina.
     */
    public const TECHO_AREA_JSON = 40000;

    /**
     * El TECHO de JSON del area del DOMINIO, que es la unica area que NO se
     * puede partir por prefijo (todos los errores del dominio comparten
     * prefijo), asi que un techo igual para todas no la puede vigilar. El
     * TECHO de GZIP (lo que de verdad viaja al navegador) no se toca: ese
     * sigue vigilando.
     *
     * Y POR QUE 50 000: el area del dominio CRECE con cada codigo nuevo del
     * dominio, y su copy ya es escueto (son frases de error, y no hay nada
     * que recortar). El prestamo trajo diecinueve codigos mas y la dejo en
     * 45 811 bytes de JSON medidos con esta unidad. El techo sube con la
     * misma margen que la primera vez (45 000 sobre 40 830 medidos, un 10 %):
     * medido 45 811, el techo nuevo deja un 9 %.
     */
    public const TECHO_AREA_DOMAIN_JSON = 50000;

    /**
     * El TECHO de UN AREA del catalogo, con gzip.
     *
     * Y POR QUE 10 000: el area mas grande pesa 7 088 bytes con gzip (medido
     * con esta unidad), y el techo deja un 41 % de margen. Es MENOS DE LA
     * MITAD del techo viejo del catalogo entero (25 000 bytes), que era lo
     * que cada pagina pagaba por el copy: un area pesa, como mucho, la
     * mitad de lo que antes pagaba TODO el catalogo en cada pantalla.
     *
     * Y EL `common` (que si viaja en cada pagina) tiene su propio techo: el
     * de la pagina, que no cambia.
     */
    public const TECHO_AREA_GZIP = 10000;

    /**
     * El TECHO de JSON de un area: el del area del DOMINIO es el suyo, y el
     * de las demas, el comun.
     */
    public static function techoJsonDeArea(string $area): int
    {
        return $area === 'domain' ? self::TECHO_AREA_DOMAIN_JSON : self::TECHO_AREA_JSON;
    }

    /**
     * El TECHO de lo que el copy PAGA en una pagina, con gzip.
     *
     * Y EL NUMERO NO CAMBIA (F3-32), aunque lo que mide sea CERO: desde la
     * F3-32 la prop compartida no lleva NINGUN copy (el `common` es un area
     * mas, y se baja por su recurso), asi que la pagina del mostrador no paga
     * nada por el copy. Antes pagaba 2 465 bytes con gzip, y antes de eso
     * 23 052.
     *
     * Y POR QUE 5 000, entonces: lo que promete es que una pagina NUNCA
     * lleva mas de 5 KB de copy en su HTML. Hoy no lleva ninguno, y el dia
     * que alguien meta el catalogo en la prop compartida, la cifra salta y el
     * techo se rompe en la CI. El techo es la PROMESA, y la promesa no caduca
     * porque hoy valga cero.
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
     * El COSTE de CADA AREA de un catalogo: el bote que el navegador se
     * descarga, area por area.
     *
     * Y POR QUE EXISTE: el techo es POR AREA, y un techo por area necesita
     * medir area por area. Y el area de una clave es su PREFIJO (el mismo
     * criterio con el que el navegador pide el area).
     *
     * @param  array<string, string>  $catalogo
     * @return array<string, array{claves: int, json: int, gzip: int}>
     */
    public static function areas(array $catalogo): array
    {
        $areas = [];

        foreach ($catalogo as $clave => $valor) {
            $posicion = strpos($clave, '.');

            $area = $posicion === false ? $clave : substr($clave, 0, $posicion);

            $areas[$area][$clave] = $valor;
        }

        $cifras = [];

        foreach ($areas as $area => $pares) {
            $cifras[$area] = self::de($pares);
        }

        uasort($cifras, static fn (array $a, array $b): int => $b['gzip'] <=> $a['gzip']);

        return $cifras;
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
     * El COPY que viaja en los DATOS COMPARTIDOS de una pagina: las claves y
     * sus textos.
     *
     * Y SE MIDE POR SU CONTENIDO, no por su forma: lo que se busca es el mapa
     * `clave => texto` que la prop compartida lleva, y no un texto suelto. Una
     * pagina que lleva el catalogo entero lleva un mapa; una pagina que no
     * lleva copy, no lleva nada.
     *
     * Y LOS DATOS VIENEN ESCAPADOS: la prop se escribe DENTRO del HTML (cada
     * comilla son seis bytes), asi que hay que deshacer el escape antes de
     * leer el JSON. Un solo deshacer: dos devolverian el texto con las
     * entidades puestas.
     *
     * @return array<string, string>
     */
    public static function copyEn(string $html): array
    {
        $datos = html_entity_decode(self::datosDe($html), ENT_QUOTES | ENT_HTML401, 'UTF-8');

        $pagina = json_decode($datos, true);

        if (! is_array($pagina)) {
            return [];
        }

        $prop = $pagina['props'] ?? [];

        if (! is_array($prop)) {
            return [];
        }

        $i18n = $prop['i18n'] ?? [];

        if (! is_array($i18n)) {
            return [];
        }

        $traducciones = $i18n['translations'] ?? [];

        if (! is_array($traducciones)) {
            return [];
        }

        return array_map('strval', $traducciones);
    }

    /**
     * El COSTE del copy que viaja en una pagina: sus bytes de JSON y con
     * gzip.
     *
     * Y EL COPY QUE NO ESTA CUESTA CERO: una pagina sin copy no paga nada por
     * el copy, y decir "0 bytes" es lo que dice la verdad.
     *
     * @param  array<string, string>  $copy
     * @return array{claves: int, json: int, gzip: int}
     */
    public static function costeDeCopy(array $copy): array
    {
        if ($copy === []) {
            return ['claves' => 0, 'json' => 0, 'gzip' => 0];
        }

        return self::de($copy);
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
            // Y UNA MEDIDA puede ser un grupo (las areas, area por area): se
            // escribe en varias lineas, para que el log se lea.
            if (is_array($valor)) {
                $lineas[] = '  '.$nombre.':';

                foreach ($valor as $subnombre => $subvalor) {
                    if (is_array($subvalor)) {
                        $partes = [];

                        foreach ($subvalor as $clave => $cifra) {
                            $partes[] = $clave.'='.$cifra;
                        }

                        $lineas[] = '    '.$subnombre.': '.implode(' ', $partes);

                        continue;
                    }

                    $lineas[] = '    '.$subnombre.': '.$subvalor;
                }

                continue;
            }

            $lineas[] = '  '.$nombre.': '.$valor;
        }

        $lineas[] = '';

        return implode(PHP_EOL, $lineas);
    }
}
