<?php

namespace Tests\Support;

/**
 * El ESCANER del COPY A PELO del BORDE (F3-13b).
 *
 * REGLA que hace ejecutable: *el servidor no escribe sus mensajes en el
 * codigo*. El `errorMsg` del contrato de la API es un texto que sale del
 * CATALOGO (F3-13a), y un literal escrito en un controlador es un mensaje
 * que nadie traduce, nadie revisa y nadie sabe que existe.
 *
 * Y POR QUE HACE FALTA UN ESCANER Y NO UNA LISTA: cuando el copy pasa de
 * codigo a dato, NADA lo ata. Si alguien escribe un mensaje en castellano
 * dentro de un controlador, la suite sigue en VERDE: nadie mira la pantalla
 * y el catalogo no sabe que ese texto existe. El escaner ata el codigo y el
 * catalogo en la DIRECCION que el escaner de claves no cubre: el de los
 * mensajes que NO LLEGAN al catalogo.
 *
 * Y QUE ESCANEA, en `app/Http/**` (el BORDE: los controladores y el
 * middleware). El BORDE escribe un mensaje de MUCHAS formas, y una regla
 * que solo mira una no certifica nada:
 *
 *  - `errorMsg-a-pelo`: el valor de `'errorMsg' =>` es un literal.
 *  - `abort-a-pelo`: el segundo argumento de `abort(...)` es un literal.
 *  - `abort_if-a-pelo`: el tercer argumento de `abort_if(...)` es un
 *    literal (el primero es la condicion y el segundo el estado).
 *  - `throw-a-pelo`: el primer argumento de `new <Excepcion>(...)` en un
 *    `throw` es un literal.
 *  - `message-a-pelo`: el valor de `['message' => ...]` o de
 *    `['error' => ...]` es un literal.
 *  - `heredoc-a-pelo`: el mensaje va en un HEREDOC (que el tokenizador ve
 *    como otra cosa, y por eso hay que mirarlo aparte).
 *  - `productor-a-pelo`: un PRODUCTOR de mensajes (un metodo que devuelve o
 *    recibe el texto que se escribe al usuario) devuelve un literal. Los
 *    productores son un CONJUNTO CERRADO, y esta en el escaner: un metodo
 *    que devuelve un texto de dato (un nombre, un codigo, una fecha) no es
 *    un productor, y no se confunde con uno.
 *
 * Y EL CONJUNTO CERRADO tiene una EXCEPCION deliberada: `exigeLaCajaAbierta`
 * NO es un productor, porque su texto viaja como el fallo de una excepcion
 * que el borde reenvia (el dominio habla, el borde reenvia: es la deuda de
 * las excepciones tipadas, no de esta unidad).
 *
 * Y ESCANEA CON EL TOKENIZADOR de PHP, no con expresiones regulares: un
 * regex no distingue un literal de un comentario, y un mensaje en un
 * docblock no es un mensaje en el codigo. El tokenizador si.
 *
 * Y ES UN ESCANER, NO UNA LISTA: no lleva el codigo dentro. Y NO ES VACIO:
 * lleva un fixture con una forma de cada tipo, y la prueba comprueba que las
 * ve todas.
 */
final class HardcodedMessageScanner
{
    /**
     * Los METODOS que PRODUCEN un mensaje: devuelven el texto que se
     * escribe al usuario, o lo reciben para escribirlo.
     *
     * @var list<string>
     */
    private const PRODUCTORES = [
        'error',
        'conflicto',
        'prohibido',
        'noAutorizado',
        'sinSesion',
        'validar',
        'validarAlta',
        'validarEdicion',
        'validarCobro',
        'validarConteo',
        'validarDevolucion',
        'valida',
        'exigeTiendaEnAmbito',
        'exigeSinSecreto',
        'creditoSinCliente',
    ];

    /**
     * Las CLAVES de un arreglo que llevan el texto que ve el usuario.
     *
     * @var list<string>
     */
    private const CLAVES_DE_MENSAJE = ['errorMsg', 'message', 'error'];

    /**
     * La raiz del proyecto: se deduce del propio fichero.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El directorio del BORDE que se escanea por defecto.
     */
    public static function directorioPorDefecto(): string
    {
        return self::raiz().'/app/Http';
    }

    /**
     * Los HALLAZGOS: el copy del borde que sigue en el codigo.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, texto: string}>
     */
    public static function hallazgos(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $hallazgos = [];

        foreach (self::ficheros($directorio) as $fichero) {
            foreach (self::hallazgosDe(self::tokens((string) file_get_contents($fichero)), self::ruta($fichero)) as $hallazgo) {
                $hallazgos[] = $hallazgo;
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre
     * de la regla.
     *
     * @param  list<array{tipo: string, ruta: string, linea: int, texto: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el copy del borde sigue en el codigo ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta'].':'.$hallazgo['linea']
                .'  tipo='.$hallazgo['tipo']
                .'  texto='.$hallazgo['texto'];
        }

        return $mensaje."\n".'El copy es DATO: el mensaje del servidor sale del catalogo '
            .'(o del dominio, que es su deuda), y nunca de un literal del codigo.';
    }

    /**
     * Los HALLAZGOS de un fichero.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return list<array{tipo: string, ruta: string, linea: int, texto: string}>
     */
    private static function hallazgosDe(array $tokens, string $ruta): array
    {
        $hallazgos = [];

        $metodo = null;
        $productor = false;
        $profundidad = 0;
        $profundidadDelMetodo = 0;

        foreach ($tokens as $indice => $token) {
            [$id, $texto, $linea] = $token;

            // 1. El METODO en curso: el que se declara con `function`.
            if ($id === T_FUNCTION) {
                $nombre = self::nombreDe($tokens, $indice + 1);

                if ($nombre !== null) {
                    $metodo = $nombre;
                    $productor = in_array($nombre, self::PRODUCTORES, true);
                    $profundidadDelMetodo = $profundidad;
                }
            }

            // 2. El LITERAL de una CLAVE de mensaje: `'errorMsg' => ...`,
            //    `['message' => ...]`, `['error' => ...]`.
            if ($id === T_DOUBLE_ARROW) {
                $clave = self::claveDe($tokens, $indice - 1);

                if ($clave !== null && in_array($clave, self::CLAVES_DE_MENSAJE, true)) {
                    $literal = self::literalDe($tokens, $indice + 1);

                    if ($literal !== null && self::tienePalabras($literal)) {
                        $hallazgos[] = [
                            'tipo' => $clave.'-a-pelo',
                            'ruta' => $ruta,
                            'linea' => $linea,
                            'texto' => $literal,
                        ];
                    }
                }
            }

            // 3. Las LLAMADAS que llevan el texto: `abort(...)`,
            //    `abort_if(...)`, `throw new <Excepcion>(...)` y los
            //    PRODUCTORES.
            if ($id === T_STRING) {
                $hallazgo = self::mensajeDeLaLlamada($tokens, $indice, $ruta);

                if ($hallazgo !== null) {
                    $hallazgos[] = $hallazgo;
                }
            }

            // 4. El HEREDOC: el mensaje va en un, y el tokenizador lo ve
            //    como otra cosa.
            if ($id === T_START_HEREDOC) {
                $literal = self::literalDelHeredoc($tokens, $indice);

                if ($literal !== null) {
                    $hallazgos[] = [
                        'tipo' => 'heredoc-a-pelo',
                        'ruta' => $ruta,
                        'linea' => $linea,
                        'texto' => $literal,
                    ];
                }
            }

            // 5. El LITERAL con PALABRAS dentro de un PRODUCTOR: el mensaje
            //    se escribe en el sitio que lo produce, no en el catalogo.
            if ($productor && ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE)) {
                if (self::tienePalabras($texto)) {
                    $hallazgos[] = [
                        'tipo' => 'productor-a-pelo',
                        'ruta' => $ruta,
                        'linea' => $linea,
                        'texto' => trim($texto),
                    ];
                }
            }

            // 6. El fin del METODO: la llave que cierra su cuerpo.
            if ($texto === '{') {
                $profundidad++;
            }

            if ($texto === '}') {
                $profundidad--;

                if ($metodo !== null && $profundidad <= $profundidadDelMetodo) {
                    $metodo = null;
                    $productor = false;
                }
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE de una LLAMADA, si lo lleva.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return array{tipo: string, ruta: string, linea: int, texto: string}|null
     */
    private static function mensajeDeLaLlamada(array $tokens, int $indice, string $ruta): ?array
    {
        $nombre = $tokens[$indice][1];

        $siguiente = self::tokenEn($tokens, $indice + 1, 1);

        if ($siguiente === null || $siguiente[1] !== '(') {
            return null;
        }

        $argumentos = self::argumentos($tokens, self::indiceDe($tokens, $indice + 1, 1));

        // `abort($codigo, $mensaje)`: el mensaje es el SEGUNDO.
        if ($nombre === 'abort') {
            return self::hallazgoDeArgumento($argumentos, 1, 'abort-a-pelo', $tokens, $ruta, $indice);
        }

        // `abort_if($condicion, $codigo, $mensaje)`: el mensaje es el TERCERO.
        if ($nombre === 'abort_if') {
            return self::hallazgoDeArgumento($argumentos, 2, 'abort_if-a-pelo', $tokens, $ruta, $indice);
        }

        // `throw new <Excepcion>($mensaje)`: el mensaje es el PRIMERO, y la
        // excepcion es la que se lanza.
        if (self::esUnaExcepcionLanzada($tokens, $indice)) {
            return self::hallazgoDeArgumento($argumentos, 0, 'throw-a-pelo', $tokens, $ruta, $indice);
        }

        // Un PRODUCTOR: el mensaje es su primer argumento.
        if (in_array($nombre, self::PRODUCTORES, true) && ! self::esUnaLlamadaEstatica($tokens, $indice)) {
            return self::hallazgoDeArgumento($argumentos, 0, 'productor-a-pelo', $tokens, $ruta, $indice);
        }

        return null;
    }

    /**
     * El hallazgo de un ARGUMENTO, si el argumento lleva un literal con
     * palabras.
     *
     * @param  list<list<int>>  $argumentos
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return array{tipo: string, ruta: string, linea: int, texto: string}|null
     */
    private static function hallazgoDeArgumento(
        array $argumentos,
        int $posicion,
        string $tipo,
        array $tokens,
        string $ruta,
        int $indice
    ): ?array {
        $argumento = $argumentos[$posicion] ?? null;

        if ($argumento === null) {
            return null;
        }

        foreach ($argumento as $i) {
            [$id, $texto] = $tokens[$i];

            if (($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE)
                && self::tienePalabras($texto)) {
                return [
                    'tipo' => $tipo,
                    'ruta' => $ruta,
                    'linea' => $tokens[$indice][2],
                    'texto' => trim($texto),
                ];
            }
        }

        return null;
    }

    /**
     * ¿Este `new` es la excepcion que se LANZA?
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function esUnaExcepcionLanzada(array $tokens, int $indice): bool
    {
        $delNuevo = self::indiceDe($tokens, $indice - 1, -1);

        if ($delNuevo >= count($tokens) || $tokens[$delNuevo][0] !== T_NEW) {
            return false;
        }

        $delThrow = self::indiceDe($tokens, $delNuevo - 1, -1);

        return $delThrow < count($tokens) && $tokens[$delThrow][0] === T_THROW;
    }

    /**
     * Los ARGUMENTOS de una llamada: los indices de sus tokens, agrupados
     * por el ARGUMENTO al que pertenecen.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return list<list<int>>
     */
    private static function argumentos(array $tokens, int $indiceDeParentesis): array
    {
        $argumentos = [];
        $actual = [];
        $profundidad = 0;

        for ($i = $indiceDeParentesis + 1; $i < count($tokens); $i++) {
            [$id, $texto] = $tokens[$i];

            if ($id === -1) {
                if ($texto === '(' || $texto === '[' || $texto === '{') {
                    $profundidad++;
                }

                if ($texto === ')' || $texto === ']' || $texto === '}') {
                    if ($profundidad === 0) {
                        break;
                    }

                    $profundidad--;
                }

                if ($texto === ',' && $profundidad === 0) {
                    $argumentos[] = $actual;
                    $actual = [];

                    continue;
                }
            }

            $actual[] = $i;
        }

        if ($actual !== []) {
            $argumentos[] = $actual;
        }

        return $argumentos;
    }

    /**
     * El LITERAL de un HEREDOC: su texto.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function literalDelHeredoc(array $tokens, int $indice): ?string
    {
        $texto = '';

        for ($i = $indice + 1; $i < count($tokens); $i++) {
            [$id, $contenido] = $tokens[$i];

            if ($id === T_END_HEREDOC) {
                break;
            }

            if ($id === T_ENCAPSED_AND_WHITESPACE) {
                $texto .= $contenido;
            }
        }

        return self::tienePalabras($texto) ? trim($texto) : null;
    }

    /**
     * ¿Este literal es un TEXTO y no un separador?
     *
     * Un mensaje tiene PALABRAS: un espacio y letras. Un separador (`», «`)
     * tiene un espacio y nada mas, y no es un mensaje: es la union de dos.
     */
    private static function tienePalabras(string $texto): bool
    {
        if (! str_contains($texto, ' ')) {
            return false;
        }

        return preg_match('/\p{L}/u', $texto) === 1;
    }

    /**
     * Los TOKENS del codigo, con los COMENTARIOS fuera: un mensaje en un
     * docblock no es un mensaje en el codigo.
     *
     * @return list<array{0: int, 1: string, 2: int}>
     */
    private static function tokens(string $codigo): array
    {
        $tokens = [];

        foreach (token_get_all($codigo) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $tokens[] = [$token[0], $token[1], $token[2]];

                continue;
            }

            $tokens[] = [-1, $token, 0];
        }

        return $tokens;
    }

    /**
     * El nombre del metodo que se declara en `function`.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function nombreDe(array $tokens, int $indice): ?string
    {
        $token = self::tokenEn($tokens, $indice, 1);

        if ($token === null) {
            return null;
        }

        return $token[0] === T_STRING ? $token[1] : null;
    }

    /**
     * La CLAVE de un arreglo: el literal que esta antes del `=>`.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function claveDe(array $tokens, int $indice): ?string
    {
        $token = self::tokenEn($tokens, $indice, -1);

        if ($token === null || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }

        return trim($token[1], "'\"");
    }

    /**
     * El LITERAL que hay en una posicion, si lo hay.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function literalDe(array $tokens, int $indice): ?string
    {
        $token = self::tokenEn($tokens, $indice, 1);

        if ($token === null) {
            return null;
        }

        if ($token[0] !== T_CONSTANT_ENCAPSED_STRING && $token[0] !== T_ENCAPSED_AND_WHITESPACE) {
            return null;
        }

        return trim($token[1], "'\"");
    }

    /**
     * El INDICE del token que hay a una distancia dada, saltando los
     * espacios.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function indiceDe(array $tokens, int $indice, int $paso): int
    {
        while (isset($tokens[$indice])) {
            if ($tokens[$indice][0] !== T_WHITESPACE) {
                return $indice;
            }

            $indice += $paso;
        }

        return $indice;
    }

    /**
     * ¿La llamada es ESTATICA (`Log::error(...)`)? Un log no es un mensaje al
     * usuario: es la traza del servidor.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function esUnaLlamadaEstatica(array $tokens, int $indice): bool
    {
        $anterior = self::tokenEn($tokens, $indice - 1, -1);

        return $anterior !== null && $anterior[0] === T_DOUBLE_COLON;
    }

    /**
     * El token que hay a una distancia dada, saltando los espacios.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return array{0: int, 1: string, 2: int}|null
     */
    private static function tokenEn(array $tokens, int $indice, int $paso)
    {
        while (isset($tokens[$indice])) {
            $token = $tokens[$indice];

            if ($token[0] !== T_WHITESPACE) {
                return $token;
            }

            $indice += $paso;
        }

        return null;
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
            if (! $fichero instanceof \SplFileInfo || ! $fichero->isFile()) {
                continue;
            }

            if (strtolower($fichero->getExtension()) !== 'php') {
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
