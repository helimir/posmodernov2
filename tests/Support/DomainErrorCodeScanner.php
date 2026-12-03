<?php

namespace Tests\Support;

use App\Domain\Exceptions\DomainErrorCode;

/**
 * El ESCANER de los CODIGOS del DOMINIO (F3-21).
 *
 * REGLA que hace ejecutable: *todo codigo que el dominio declara esta
 * sembrado en el catalogo, en los dos idiomas, y ninguna clave del catalogo
 * sobra*.
 *
 * EL PROBLEMA que este escaner cierra: el codigo del fallo es un DATO, y
 * como dato no lo ata nadie. Si el seeder pierde `domain.cash_day.ya_abierta`,
 * la pantalla ensena el codigo en crudo, y la suite sigue en VERDE: nadie
 * mira la pantalla y el seeder no sabe quien lo lee. Un codigo y un catalogo
 * que no se hablan son dos verdades, y la segunda no la mira nadie.
 *
 * LAS CUATRO DIRECCIONES:
 *
 *  - `codigo-no-sembrado`: el dominio declara un codigo que el catalogo no
 *    tiene. La pantalla ensenaria el codigo, no la frase.
 *  - `codigo-sin-ingles` / `codigo-sin-espanol`: la fila existe pero uno de
 *    los dos idiomas no tiene texto. Un idioma sin traducir es un idioma que
 *    ensena la clave.
 *  - `clave-sobrante`: el catalogo tiene una clave `domain.*` que ningun
 *    codigo declara. Es copy muerto: se acumula en silencio.
 *  - `parametro-sin-valor`: la frase usa un marcador (`{store}`) que el
 *    dominio no manda. El marcador se veria a la vista en la pantalla: mejor
 *    que un texto mudo, pero es un descuido.
 *
 * Y DE DONDE SALE CADA COSA: los codigos, de la lista DECLARADA
 * (`DomainErrorCode`); las filas, del catalogo DECLARADO (el seeder, que es lo
 * que se escribe en `language_translations`); y los parametros, de los
 * `throw` del dominio.
 *
 * Y ES UN ESCANER, NO UNA LISTA: no lleva el codigo dentro. Crece solo
 * cuando el dominio crece, y la garantia sigue valiendo sin tocarlo.
 */
final class DomainErrorCodeScanner
{
    /**
     * La raiz del proyecto: se deduce del propio fichero.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El fichero donde se DECLARA el catalogo.
     */
    public static function ficheroCatalogoPorDefecto(): string
    {
        return self::raiz().'/database/seeders/LanguageCatalogSeeder.php';
    }

    /**
     * Los HALLAZGOS: los codigos y el catalogo que no se hablan.
     *
     * @return list<array{tipo: string, clave: string, ruta: string, detalle: string}>
     */
    public static function hallazgos(?string $ficheroCatalogo = null): array
    {
        $ficheroCatalogo = $ficheroCatalogo ?? self::ficheroCatalogoPorDefecto();

        $declarados = DomainErrorCode::all();
        $sembradas = self::filasDelCatalogo($ficheroCatalogo);
        $parametros = self::parametrosDelDominio();

        $hallazgos = [];

        // 1. Todo codigo DECLARADO esta sembrado, en los DOS idiomas.
        foreach ($declarados as $codigo) {
            $fila = $sembradas[$codigo] ?? null;

            if ($fila === null) {
                $hallazgos[] = [
                    'tipo' => 'codigo-no-sembrado',
                    'clave' => $codigo,
                    'ruta' => self::ruta($ficheroCatalogo),
                    'detalle' => 'el dominio declara el codigo y el catalogo no lo tiene',
                ];

                continue;
            }

            if (trim($fila['ingles']) === '') {
                $hallazgos[] = [
                    'tipo' => 'codigo-sin-ingles',
                    'clave' => $codigo,
                    'ruta' => self::ruta($ficheroCatalogo),
                    'detalle' => 'la fila no tiene texto en ingles',
                ];
            }

            if (trim($fila['espanol']) === '') {
                $hallazgos[] = [
                    'tipo' => 'codigo-sin-espanol',
                    'clave' => $codigo,
                    'ruta' => self::ruta($ficheroCatalogo),
                    'detalle' => 'la fila no tiene texto en espanol',
                ];
            }

            // 2. Y la FRASE usa los parametros que el DOMINIO manda: un
            //    marcador sin valor se veria a la vista en la pantalla.
            $marcadores = self::marcadoresDe($fila['ingles'].' '.$fila['espanol']);
            $mandados = $parametros[$codigo] ?? [];

            foreach ($marcadores as $marcador) {
                if (! in_array($marcador, $mandados, true)) {
                    $hallazgos[] = [
                        'tipo' => 'parametro-sin-valor',
                        'clave' => $codigo,
                        'ruta' => self::ruta($ficheroCatalogo),
                        'detalle' => 'la frase usa {'.$marcador.'} y el dominio no lo manda',
                    ];
                }
            }
        }

        // 3. Y ninguna clave del catalogo SOBRA: el copy muerto se acumula
        //    en silencio si nadie lo dice.
        foreach (array_keys($sembradas) as $clave) {
            if (in_array($clave, $declarados, true)) {
                continue;
            }

            $hallazgos[] = [
                'tipo' => 'clave-sobrante',
                'clave' => $clave,
                'ruta' => self::ruta($ficheroCatalogo),
                'detalle' => 'el catalogo tiene la clave y ningun codigo la declara',
            ];
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre
     * de la regla.
     *
     * @param  list<array{tipo: string, clave: string, ruta: string, detalle: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: los codigos del dominio y el catalogo no se hablan ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta']
                .'  tipo='.$hallazgo['tipo']
                .'  clave='.$hallazgo['clave']
                .'  '.$hallazgo['detalle'];
        }

        return $mensaje."\n".'El copy es DATO: todo codigo del dominio esta sembrado en los dos '
            .'idiomas, ninguna clave del catalogo sobra, y la frase usa los parametros que el '
            .'dominio manda.';
    }

    /**
     * Las FILAS `domain.*` del catalogo DECLARADO: `clave => [ingles, espanol]`.
     *
     * @return array<string, array{ingles: string, espanol: string}>
     */
    public static function filasDelCatalogo(?string $fichero = null): array
    {
        $fichero = $fichero ?? self::ficheroCatalogoPorDefecto();

        if (! is_file($fichero)) {
            return [];
        }

        $codigo = (string) file_get_contents($fichero);
        $filas = [];

        // Se busca cada clave `domain.*` y se lee su par de textos con el
        // CONTADOR de corchetes: los textos son largos y llevan comas.
        if (! preg_match_all("/'domain\.[a-z0-9_.]+'\s*=>\s*\[/", $codigo, $coincidencias, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($coincidencias[0] as $coincidencia) {
            $clave = null;

            if (preg_match("/'domain\.[a-z0-9_.]+'/", $coincidencia[0], $m)) {
                $clave = trim($m[0], "'");
            }

            if ($clave === null) {
                continue;
            }

            $apertura = $coincidencia[1] + strlen($coincidencia[0]);
            $contenido = self::contenidoDelArreglo($codigo, $apertura);

            if ($contenido === null) {
                continue;
            }

            $textos = self::textosDe($contenido);

            $filas[$clave] = [
                'ingles' => $textos[0] ?? '',
                'espanol' => $textos[1] ?? '',
            ];
        }

        return $filas;
    }

    /**
     * Los PARAMETROS que manda el DOMINIO, por codigo.
     *
     * Se leen de los `throw new DomainException(DomainErrorCode::X, [...])`:
     * el dominio es el que sabe que datos lleva el fallo.
     *
     * @return array<string, list<string>>
     */
    public static function parametrosDelDominio(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::raiz().'/app';

        $parametros = [];

        foreach (self::ficheros($directorio) as $fichero) {
            $codigo = (string) file_get_contents($fichero);

            if (! preg_match_all('/throw new DomainException\(\s*DomainErrorCode::(\w+)\s*,\s*\[([^\]]*)\]/', $codigo, $coincidencias, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($coincidencias as $coincidencia) {
                // El `throw` nombra la CONSTANTE; el codigo es su VALOR.
                $codigo = (string) constant('App\\Domain\\Exceptions\\DomainErrorCode::'.$coincidencia[1]);

                $nombres = [];

                if (preg_match_all("/'([A-Za-z0-9_]+)'\s*=>/", $coincidencia[2], $claves)) {
                    $nombres = $claves[1];
                }

                $existentes = $parametros[$codigo] ?? [];

                $parametros[$codigo] = array_values(array_unique(array_merge($existentes, $nombres)));
            }
        }

        return $parametros;
    }

    /**
     * Los MARCADORES de un texto: `{nombre}`.
     *
     * @return list<string>
     */
    public static function marcadoresDe(string $texto): array
    {
        if (! preg_match_all('/\{([A-Za-z0-9_]+)\}/', $texto, $coincidencias)) {
            return [];
        }

        return array_values(array_unique($coincidencias[1]));
    }

    /**
     * El CONTENIDO del arreglo que empieza en una posicion: del `[` al `]`
     * que lo cierra.
     */
    private static function contenidoDelArreglo(string $codigo, int $apertura): ?string
    {
        // La apertura ya esta COUNTADA: `$apertura` apunta DESPUES del `[`.
        $profundidad = 1;
        $contenido = '';

        for ($i = $apertura; $i < strlen($codigo); $i++) {
            $caracter = $codigo[$i];

            if ($caracter === '[') {
                $profundidad++;
            }

            if ($caracter === ']') {
                $profundidad--;

                if ($profundidad === 0) {
                    return $contenido;
                }
            }

            $contenido .= $caracter;
        }

        return null;
    }

    /**
     * Los dos TEXTOS de una fila del catalogo: el ingles y el espanol.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function textosDe(string $contenido): ?array
    {
        if (! preg_match("/^\s*'((?:[^'\\\\]|\\\\.)*)'\s*,\s*'((?:[^'\\\\]|\\\\.)*)'/s", $contenido, $coincidencia)) {
            return null;
        }

        return [$coincidencia[1], $coincidencia[2]];
    }

    /**
     * Los ficheros PHP de un directorio, recursivamente.
     *
     * @return list<string>
     */
    private static function ficheros(string $directorio): array
    {
        if (! is_dir($directorio)) {
            return [];
        }

        $ficheros = [];

        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterador as $fichero) {
            if (! $fichero->isFile() || strtolower($fichero->getExtension()) !== 'php') {
                continue;
            }

            $ficheros[] = $fichero->getPathname();
        }

        sort($ficheros);

        return $ficheros;
    }

    /**
     * La ruta relativa a la raiz del proyecto.
     */
    private static function ruta(string $fichero): string
    {
        $raiz = str_replace('\\', '/', self::raiz()).'/';
        $relativa = str_replace('\\', '/', $fichero);

        return str_starts_with($relativa, $raiz) ? substr($relativa, strlen($raiz)) : $relativa;
    }
}
