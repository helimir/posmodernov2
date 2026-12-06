<?php

namespace Tests\Support;

/**
 * El ESCANER de las AREAS del catalogo (F3-25).
 *
 * REGLA que hace ejecutable: *el catalogo se parte por areas, y cada pantalla
 * DECLARA las areas que usa*.
 *
 * EL PROBLEMA que este escaner cierra: el catalogo viaja por areas, y el
 * navegador pide el area que la pantalla necesita. Si una pantalla usa una
 * clave de un area que NO ha declarado, el area no se pide, la clave no llega
 * y la persona ve `cash.day.title` en vez del texto: un fallo que nadie ve,
 * porque la suite esta en verde y la pantalla "funciona".
 *
 * Y EL MAPA DE AREAS es la DECLARACION: esta en
 * `resources/js/lib/i18n-areas.json` (lo lee el navegador, y lo lee este
 * escaner). No hay dos verdades: el mapa es el unico sitio donde se declara
 * que area usa cada pantalla.
 *
 * Y EL ALCANCE de la comprobacion es la PANTALLA COMPLETA: los archivos que
 * la pantalla importa (y los que importan esos). Un componente con copy de
 * otro area (`components/reports/report-shell.tsx`, que usa `reports.*`)
 *belongs a la pantalla que lo usa, y por eso la pantalla tiene que declarar
 * esa area.
 *
 * Y LOS HALLAZGOS:
 *
 *  - `pantalla-sin-declarar`: una pantalla que no esta en el mapa. Sin
 *    declaracion, el navegador no pide ninguna area y la pantalla enseña
 *    claves.
 *  - `pantalla-que-no-existe`: una entrada del mapa sin pantalla. El mapa
 *    miente sobre lo que hay.
 *  - `area-no-declarada`: la pantalla usa una clave de un area que no
 *    declara. La clave no llegara. Y EL `common` NO ESTA EXENTO (F3-32): es un
 *    area como cualquier otra, y se pide por su recurso como las demas.
 *  - `area-inventada`: la pantalla declara un area que el catalogo no tiene.
 */
final class CatalogAreaScanner
{
    /**
     * La raiz del proyecto: se deduce del propio fichero.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El fichero donde se DECLARAN las areas de cada pantalla.
     */
    public static function ficheroMapa(): string
    {
        return self::raiz().'/resources/js/lib/i18n-areas.json';
    }

    /**
     * El directorio del NAVEGADOR.
     */
    public static function directorioPaginas(): string
    {
        return self::raiz().'/resources/js/pages';
    }

    /**
     * El MAPA declarado: pantalla => areas.
     *
     * @return array<string, list<string>>
     */
    public static function mapa(): array
    {
        $fichero = self::ficheroMapa();

        if (! is_file($fichero)) {
            return [];
        }

        $mapa = json_decode((string) file_get_contents($fichero), true);

        if (! is_array($mapa)) {
            return [];
        }

        $areas = [];

        foreach ($mapa as $pantalla => $lista) {
            $areas[(string) $pantalla] = array_values(array_map('strval', (array) $lista));
        }

        return $areas;
    }

    /**
     * Los HALLAZGOS: las areas que no se declaran, las pantallas que no
     * estan y las que no existen.
     *
     * @return list<array{tipo: string, pantalla: string, area: string, detalle: string}>
     */
    public static function hallazgos(): array
    {
        $mapa = self::mapa();

        $pantallas = self::pantallas();

        $hallazgos = [];

        // 1. Una pantalla que NO esta en el mapa: el navegador no pide nada
        //    por ella, y sus claves no llegan.
        foreach ($pantallas as $pantalla) {
            if (! array_key_exists($pantalla, $mapa)) {
                $hallazgos[] = [
                    'tipo' => 'pantalla-sin-declarar',
                    'pantalla' => $pantalla,
                    'area' => '',
                    'detalle' => 'la pantalla no declara sus areas',
                ];
            }
        }

        // 2. Una entrada del mapa SIN pantalla: el mapa miente.
        foreach (array_keys($mapa) as $pantalla) {
            if (! in_array($pantalla, $pantallas, true)) {
                $hallazgos[] = [
                    'tipo' => 'pantalla-que-no-existe',
                    'pantalla' => $pantalla,
                    'area' => '',
                    'detalle' => 'el mapa declara areas de una pantalla que no existe',
                ];
            }
        }

        // 3. Y el area de cada clave de la pantalla (con sus imports) tiene
        //    que estar declarada.
        //
        //    Y EL `common` NO TIENE TRATO ESPECIAL (F3-32): antes viajaba en la
        //    prop compartida y por eso estaba exento; ahora es un area como
        //    cualquier otra, y una pantalla que lo use y no lo declare no
        //    pide el area: sus claves no llegan y la persona ve
        //    `common.total` en vez del texto.
        foreach ($pantallas as $pantalla) {
            $declaradas = $mapa[$pantalla] ?? [];

            foreach (self::areasNoDeclaradas($pantalla, $declaradas) as $area) {
                $hallazgos[] = [
                    'tipo' => 'area-no-declarada',
                    'pantalla' => $pantalla,
                    'area' => $area,
                    'detalle' => 'la pantalla usa claves de un area que no declara',
                ];
            }
        }

        // 4. Y un area INVENTADA: el catalogo no tiene ese area, y el
        //    navegador pediria un 404 en cada pantalla.
        $areasDelCatalogo = self::areasDelCatalogo();

        foreach ($mapa as $pantalla => $declaradas) {
            foreach ($declaradas as $area) {
                if (in_array($area, $areasDelCatalogo, true)) {
                    continue;
                }

                $hallazgos[] = [
                    'tipo' => 'area-inventada',
                    'pantalla' => $pantalla,
                    'area' => $area,
                    'detalle' => 'el area declarada no existe en el catalogo',
                ];
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre
     * de la regla.
     *
     * @param  list<array{tipo: string, pantalla: string, area: string, detalle: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: las areas del catalogo y las pantallas no se hablan ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['pantalla']
                .'  tipo='.$hallazgo['tipo']
                .'  area='.$hallazgo['area']
                .'  '.$hallazgo['detalle'];
        }

        return $mensaje."\n".'El catalogo se parte por AREAS: cada pantalla declara las suyas, '
            .'y el navegador pide solo esas.';
    }

    /**
     * Las PANTALLAS del navegador: el componente de Inertia y su fichero.
     *
     * @return list<string>
     */
    public static function pantallas(): array
    {
        $directorio = self::directorioPaginas();

        if (! is_dir($directorio)) {
            return [];
        }

        $pantallas = [];

        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterador as $fichero) {
            if (! $fichero instanceof \SplFileInfo || ! $fichero->isFile()) {
                continue;
            }

            if (! in_array(strtolower($fichero->getExtension()), ['tsx', 'ts'], true)) {
                continue;
            }

            $relativo = str_replace('\\', '/', substr($fichero->getPathname(), strlen(self::directorioPaginas()) + 1));

            $pantallas[] = substr($relativo, 0, -strlen('.'.$fichero->getExtension()));
        }

        sort($pantallas);

        return $pantallas;
    }

    /**
     * Las AREAS que usa una pantalla: las de sus claves y las de los
     * archivos que importa (y los que importan esos).
     *
     * @return list<string>
     */
    public static function areasDe(string $pantalla): array
    {
        $areas = [];

        foreach (self::ficherosDe($pantalla) as $fichero) {
            foreach (self::clavesDe($fichero) as $clave) {
                $posicion = strpos($clave, '.');

                if ($posicion === false) {
                    continue;
                }

                $areas[substr($clave, 0, $posicion)] = true;
            }
        }

        $nombres = array_keys($areas);

        sort($nombres);

        return $nombres;
    }

    /**
     * Las AREAS que una pantalla USA y NO DECLARA.
     *
     * REGLA que fija este metodo: *ninguna area queda sin declarar, y el
     * `common` tampoco*. El `common` era el area exenta (viajava en la prop
     * compartida); desde la F3-32 es un area como cualquier otra, y se pide
     * por su recurso como las demas.
     *
     * Y POR QUE ES UN METODO APARTE: la comprobacion tiene que poder hacerse
     * sobre una DECLARACION que no es la del mapa (una pantalla que se ha
     * olvidado del `common`), y eso solo se puede probar si el metodo recibe
     * las areas declaradas. Un escaner que solo sabe del mapa no puede
     * teaches que habria encontrado.
     *
     * @param  list<string>  $declaradas
     * @return list<string>
     */
    public static function areasNoDeclaradas(string $pantalla, array $declaradas): array
    {
        $sinDeclarar = [];

        foreach (self::areasDe($pantalla) as $area) {
            if (in_array($area, $declaradas, true)) {
                continue;
            }

            $sinDeclarar[] = $area;
        }

        return $sinDeclarar;
    }

    /**
     * Los FICHEROS de una pantalla: el suyo y los que importa (en cascada).
     *
     * @return list<string>
     */
    private static function ficherosDe(string $pantalla): array
    {
        $base = self::directorioDeJavascript();

        $inicial = self::ficheroDe($base.'/pages/'.$pantalla);

        if ($inicial === null) {
            return [];
        }

        $visitados = [];

        $pendientes = [$inicial];

        while ($pendientes !== []) {
            $fichero = array_shift($pendientes);

            if (in_array($fichero, $visitados, true)) {
                continue;
            }

            $visitados[] = $fichero;

            foreach (self::importacionesDe($fichero) as $importacion) {
                $resuelto = self::resuelve($fichero, $importacion);

                if ($resuelto !== null && ! in_array($resuelto, $visitados, true)) {
                    $pendientes[] = $resuelto;
                }
            }
        }

        return $visitados;
    }

    /**
     * Las CLAVES que pide un fichero del navegador.
     *
     * @return list<string>
     */
    private static function clavesDe(string $fichero): array
    {
        $codigo = (string) file_get_contents($fichero);

        if (preg_match_all("/(?<![A-Za-z0-9_\$.])t\(\s*'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)'/", $codigo, $encontradas) === 0) {
            return [];
        }

        return array_values(array_unique($encontradas[1]));
    }

    /**
     * Las IMPORTACIONES de un fichero del navegador.
     *
     * @return list<string>
     */
    private static function importacionesDe(string $fichero): array
    {
        $codigo = (string) file_get_contents($fichero);

        if (preg_match_all("/from\s+'([^']+)'/", $codigo, $encontradas) === 0) {
            return [];
        }

        return array_values(array_unique($encontradas[1]));
    }

    /**
     * La RUTA de una importacion, en el sistema de ficheros.
     */
    private static function resuelve(string $fichero, string $importacion): ?string
    {
        $base = self::directorioDeJavascript();

        if (str_starts_with($importacion, '@/')) {
            $ruta = $base.'/'.substr($importacion, 2);
        } elseif (str_starts_with($importacion, '.')) {
            $ruta = dirname($fichero).'/'.$importacion;
        } else {
            // Una libreria de `node_modules`: no es copy nuestro.
            return null;
        }

        return self::ficheroDe($ruta);
    }

    /**
     * El FICHERO de una ruta, con la extension que tenga.
     */
    private static function ficheroDe(string $ruta): ?string
    {
        foreach (['.tsx', '.ts', '.jsx', '.js'] as $extension) {
            if (is_file($ruta.$extension)) {
                return $ruta.$extension;
            }
        }

        foreach (['.tsx', '.ts', '.jsx', '.js'] as $extension) {
            if (is_file($ruta.'/index'.$extension)) {
                return $ruta.'/index'.$extension;
            }
        }

        return null;
    }

    /**
     * Las AREAS del CATALOGO declarado: los prefijos de las claves sembradas.
     *
     * @return list<string>
     */
    private static function areasDelCatalogo(): array
    {
        $seeder = self::raiz().'/database/seeders/LanguageCatalogSeeder.php';

        if (! is_file($seeder)) {
            return [];
        }

        $codigo = (string) file_get_contents($seeder);

        if (preg_match_all("/^\s*'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)'\s*(?:=>|:)\s*\[/m", $codigo, $encontradas) === 0) {
            return [];
        }

        $areas = [];

        foreach ($encontradas[1] as $clave) {
            $posicion = strpos($clave, '.');

            if ($posicion !== false) {
                $areas[substr($clave, 0, $posicion)] = true;
            }
        }

        $nombres = array_keys($areas);

        sort($nombres);

        return $nombres;
    }

    /**
     * El directorio del JAVASCRIPT del proyecto.
     */
    private static function directorioDeJavascript(): string
    {
        return self::raiz().'/resources/js';
    }
}
