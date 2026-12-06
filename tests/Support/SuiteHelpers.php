<?php

namespace Tests\Support;

use SimpleXMLElement;

/**
 * LOS AYUDANTES DE LA SUITE: lo que se mira desde fuera.
 *
 * Esta clase responde a DOS preguntas de la misma familia:
 *
 *  1. **¿ALGUIEN PRESTA UN AYUDANTE DE UNA PRUEBA A OTRA?** Un ayudante
 *     declarado en un fichero de pruebas y usado en otro solo funciona si el
 *     primero se carga antes que el segundo: eso no es un contrato, es un
 *     accidente que el orden alfabetico esconde.
 *  2. **¿LOS DOS ORDENES DE LA SUITE SON EL MISMO?** La suite corre en dos
 *     configuraciones (`phpunit.xml` y `phpunit.inverso.xml`), y las dos
 *     tienen que declarar el MISMO entorno y cubrir los MISMOS ficheros: si
 *     no, el segundo orden no prueba nada y su verde es falso.
 *
 * LA LECTURA ES CON EL TOKENIZADOR de PHP y no con una expresion regular: el
 * tokenizador sabe donde acaba el cuerpo de una funcion y donde empieza una
 * llamada, y distingue `Foo::bar()` (un metodo) de `bar()` (una funcion).
 */
final class SuiteHelpers
{
    /**
     * Las carpetas donde viven los FICHEROS DE PRUEBAS.
     *
     * `tests/Support`, `tests/Fixtures` y `tests/Concerns` NO son carpetas de
     * pruebas: son la casa de los ayudantes compartidos, y un ayudante que
     * vive ahi no esta prestado por nadie.
     *
     * @var list<string>
     */
    private const CARPETAS_DE_PRUEBAS = ['tests/Unit', 'tests/Feature', 'tests/Architecture'];

    /**
     * El SUFIJO de un fichero de pruebas: lo que PHPUnit busca por defecto en
     * una carpeta de pruebas (`<directory>` sin atributo `suffix`).
     */
    private const SUFIJO = 'Test.php';

    /**
     * Las CONFIGURACIONES de la suite: la de siempre y la del orden inverso.
     *
     * @var list<string>
     */
    public const CONFIGURACIONES = ['phpunit.xml', 'phpunit.inverso.xml'];

    /**
     * Los FICHEROS de pruebas, en orden.
     *
     * @return list<string> Rutas relativas a la raiz del proyecto, con `/`.
     */
    public static function ficherosDePrueba(): array
    {
        $raiz = self::raizDelProyecto();

        $ficheros = [];

        foreach (self::CARPETAS_DE_PRUEBAS as $carpeta) {
            $directorio = $raiz.'/'.$carpeta;

            if (! is_dir($directorio)) {
                continue;
            }

            $iterador = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterador as $fichero) {
                if (! $fichero instanceof \SplFileInfo || ! $fichero->isFile()) {
                    continue;
                }

                if (! str_ends_with($fichero->getFilename(), self::SUFIJO)) {
                    continue;
                }

                $ficheros[] = self::ruta($fichero->getPathname());
            }
        }

        sort($ficheros);

        return $ficheros;
    }

    /**
     * Las FUNCIONES GLOBALES que declaran los ficheros de pruebas.
     *
     * @return array<string, list<string>> Nombre => rutas de los ficheros que
     *                                     la declaran.
     */
    public static function funcionesDeclaradas(): array
    {
        $declaradas = [];

        foreach (self::ficherosDePrueba() as $fichero) {
            foreach (self::analiza($fichero)['declaradas'] as $nombre) {
                $declaradas[$nombre][] = $fichero;
            }
        }

        ksort($declaradas);

        return $declaradas;
    }

    /**
     * Los AYUDANTES PRESTADOS: una funcion declarada en un fichero de
     * pruebas y llamada desde OTRO que no la declara.
     *
     * Y LA REGLA ES PRECISA: un fichero que llama a una funcion que EL MISMO
     * declara no la esta prestando (la declara suya). Y un fichero que
     * llama a una funcion que nadie de la suite declara (un metodo del
     * framework, un helper de Laravel) tampoco: eso no es un prestamo.
     *
     * @return list<string> Una linea por prestamo, con los dos ficheros.
     */
    public static function ayudantesPrestados(): array
    {
        $declaradas = self::funcionesDeclaradas();

        $prestados = [];

        foreach (self::ficherosDePrueba() as $fichero) {
            $analisis = self::analiza($fichero);

            foreach ($analisis['llamadas'] as $nombre) {
                if (in_array($nombre, $analisis['declaradas'], true)) {
                    continue;
                }

                foreach ($declaradas[$nombre] ?? [] as $otro) {
                    if ($otro === $fichero) {
                        continue;
                    }

                    $prestados[] = $nombre.' (declarada en '.$otro.', usada en '.$fichero.')';
                }
            }
        }

        $prestados = array_values(array_unique($prestados));

        sort($prestados);

        return $prestados;
    }

    /**
     * El ENTORNO que declara una configuracion de PHPUnit: sus variables de
     * entorno, sus ajustes de PHP y su arranque.
     *
     * @return array<string, string>
     */
    public static function entornoDe(string $configuracion): array
    {
        $xml = self::xml($configuracion);

        $entorno = ['bootstrap' => (string) $xml['bootstrap']];

        foreach ($xml->php->env as $variable) {
            $entorno['env:'.(string) $variable['name']] = (string) $variable['value'];
        }

        foreach ($xml->php->ini as $ajuste) {
            $entorno['ini:'.(string) $ajuste['name']] = (string) $ajuste['value'];
        }

        foreach ($xml->php->const as $constante) {
            $entorno['const:'.(string) $constante['name']] = (string) $constante['value'];
        }

        ksort($entorno);

        return $entorno;
    }

    /**
     * Los FICHEROS DE PRUEBAS que cubre una configuracion de PHPUnit.
     *
     * Y LA FORMA DE LEER LA CONFIGURACION es la de PHPUnit: la ruta de un
     * `<directory>` (o de un `<file>`) es su TEXTO, no un atributo.
     *
     * @return list<string> Rutas relativas a la raiz del proyecto, con `/`.
     */
    public static function ficherosDeLaConfiguracion(string $configuracion): array
    {
        $xml = self::xml($configuracion);

        $raiz = self::raizDelProyecto();

        $ficheros = [];

        foreach ($xml->testsuites->testsuite as $suite) {
            foreach ($suite->directory as $directorio) {
                $ruta = $raiz.'/'.trim((string) $directorio, '/');

                if (! is_dir($ruta)) {
                    continue;
                }

                $iterador = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($ruta, \FilesystemIterator::SKIP_DOTS)
                );

                foreach ($iterador as $fichero) {
                    if (! $fichero instanceof \SplFileInfo || ! $fichero->isFile()) {
                        continue;
                    }

                    if (! str_ends_with($fichero->getFilename(), self::SUFIJO)) {
                        continue;
                    }

                    $ficheros[] = self::ruta($fichero->getPathname());
                }
            }

            foreach ($suite->file as $fichero) {
                $ficheros[] = self::ruta($raiz.'/'.trim((string) $fichero, '/'));
            }
        }

        $ficheros = array_values(array_unique($ficheros));

        sort($ficheros);

        return $ficheros;
    }

    /**
     * La raiz del PROYECTO.
     */
    public static function raizDelProyecto(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * La ruta relativa a la raiz del proyecto, con separadores `/`.
     */
    private static function ruta(string $fichero): string
    {
        $raiz = str_replace('\\', '/', self::raizDelProyecto()).'/';
        $relativa = str_replace('\\', '/', $fichero);

        return str_starts_with($relativa, $raiz) ? substr($relativa, strlen($raiz)) : $relativa;
    }

    /**
     * La XML de una configuracion de PHPUnit.
     */
    private static function xml(string $configuracion): SimpleXMLElement
    {
        $ruta = self::raizDelProyecto().'/'.$configuracion;

        $xml = @simplexml_load_file($ruta);

        if ($xml === false) {
            return new SimpleXMLElement('<phpunit/>');
        }

        return $xml;
    }

    /**
     * Lo que DECLARA y lo que LLAMA un fichero de pruebas.
     *
     * El tokenizado se hace UNA VEZ por fichero: leerlo dos veces es leerlo
     * dos veces.
     *
     * @return array{declaradas: list<string>, llamadas: list<string>}
     */
    private static function analiza(string $ficheroRelativa): array
    {
        $tokens = @token_get_all((string) file_get_contents(self::raizDelProyecto().'/'.$ficheroRelativa));

        $total = count($tokens);

        $profundidad = 0;

        // La profundidad de la clase en la que estamos (si la hay): un
        // METODO no es una funcion global, y su nombre no se puede llamar
        // desde fuera.
        $profundidadDeClase = null;

        $declaradas = [];
        $llamadas = [];

        for ($i = 0; $i < $total; $i++) {
            $token = $tokens[$i];

            if (is_array($token)) {
                if ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $profundidad++;

                    continue;
                }

                if (in_array($token[0], [T_CLASS, T_ENUM, T_INTERFACE, T_TRAIT], true)) {
                    // `Foo::class` NO es una declaracion de clase.
                    $anterior = self::anteriorSignificativo($tokens, $i);

                    if ($anterior === null || $tokens[$anterior] !== T_DOUBLE_COLON) {
                        $profundidadDeClase = $profundidad;
                    }

                    continue;
                }

                if ($token[0] === T_FUNCTION) {
                    // Una funcion declarada FUERA de una clase es global: la
                    // declaran los ficheros de pruebas, y se puede llamar
                    // desde cualquier otro fichero.
                    if ($profundidadDeClase === null) {
                        $nombre = self::nombreDeLaFuncion($tokens, $i);

                        if ($nombre !== null) {
                            $declaradas[] = $nombre;
                        }
                    }

                    continue;
                }

                if ($token[0] !== T_STRING) {
                    continue;
                }

                $abre = self::siguienteSignificativo($tokens, $i);

                if ($abre === null || $tokens[$abre] !== '(') {
                    continue;
                }

                $anterior = self::anteriorSignificativo($tokens, $i);

                // Un METODO (`$objeto->metodo()`, `Clase::metodo()`), una
                // clase (`new Clase()`) y el nombre de la propia declaracion
                // NO son llamadas a una funcion global.
                if ($anterior !== null) {
                    $anteriorToken = $tokens[$anterior];

                    if (is_array($anteriorToken) && in_array($anteriorToken[0], [
                        T_OBJECT_OPERATOR,
                        T_DOUBLE_COLON,
                        T_NULLSAFE_OBJECT_OPERATOR,
                        T_FUNCTION,
                        T_NEW,
                    ], true)) {
                        continue;
                    }

                    // Un nombre cualificado (`Clase\metodo`) no es una funcion
                    // global.
                    if (is_array($anteriorToken) && $anteriorToken[0] === T_NS_SEPARATOR) {
                        continue;
                    }
                }

                $llamadas[] = $token[1];

                continue;
            }

            if ($token === '{') {
                $profundidad++;
            } elseif ($token === '}') {
                $profundidad--;

                if ($profundidadDeClase !== null && $profundidad <= $profundidadDeClase) {
                    $profundidadDeClase = null;
                }
            }
        }

        return [
            'declaradas' => array_values(array_unique($declaradas)),
            'llamadas' => array_values(array_unique($llamadas)),
        ];
    }

    /**
     * El nombre que sigue a la palabra `function`.
     *
     * @param  array<int, mixed>  $tokens
     */
    private static function nombreDeLaFuncion(array $tokens, int $indice): ?string
    {
        $total = count($tokens);

        for ($i = $indice + 1; $i < $total; $i++) {
            $token = $tokens[$i];

            if (is_array($token) && $token[0] === T_WHITESPACE) {
                continue;
            }

            if (is_array($token) && $token[0] === T_STRING) {
                return $token[1];
            }

            return null;
        }

        return null;
    }

    /**
     * El indice del token que SIGUE, sin espacios ni comentarios.
     *
     * @param  array<int, mixed>  $tokens
     */
    private static function siguienteSignificativo(array $tokens, int $indice): ?int
    {
        $total = count($tokens);

        for ($i = $indice + 1; $i < $total; $i++) {
            $token = $tokens[$i];

            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }

    /**
     * El indice del token que PRECEDE, sin espacios ni comentarios.
     *
     * @param  array<int, mixed>  $tokens
     */
    private static function anteriorSignificativo(array $tokens, int $indice): ?int
    {
        for ($i = $indice - 1; $i >= 0; $i--) {
            $token = $tokens[$i];

            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }
}
