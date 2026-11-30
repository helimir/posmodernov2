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
 * QUE ESCANEA, en `app/Http/**` (el BORDE: los controladores y el
 * middleware):
 *
 *  - `errorMsg-a-pelo`: el valor de `'errorMsg' =>` es un literal. El
 *    mensaje tiene que salir de una variable, y esa variable tiene que
 *    venir del catalogo o del dominio.
 *
 *  - `mensaje-a-pelo`: un PRODUCTOR de mensajes (un metodo que devuelve o
 *    recibe el texto que se escribe al usuario) recibe o devuelve un
 *    literal. Los productores son un CONJUNTO CERRADO, y esta en el
 *    escaner: un metodo que devuelve un texto de dato (un nombre, un
 *    codigo, una fecha) no es un productor, y no se confunde con uno.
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
 * lleva un fixture con un mensaje a pelo, y la prueba comprueba que lo ve.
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
            foreach (self::hallazgosDe((string) file_get_contents($fichero), self::ruta($fichero)) as $hallazgo) {
                $hallazgos[] = $hallazgo;
            }
        }

        return $hallazgos;
    }

    /**
     * Los HALLAZGOS de un fichero.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, texto: string}>
     */
    private static function hallazgosDe(string $codigo, string $ruta): array
    {
        $hallazgos = [];
        $tokens = self::tokens($codigo);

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

            // 2. El `errorMsg` con un LITERAL: se reconoce el `=>` que sigue
            //    a la clave.
            if ($id === T_DOUBLE_ARROW && self::esLaClave($tokens, $indice - 1, 'errorMsg')) {
                $valor = self::literalDe($tokens, $indice + 1);

                if ($valor !== null) {
                    $hallazgos[] = [
                        'tipo' => 'errorMsg-a-pelo',
                        'ruta' => $ruta,
                        'linea' => $linea,
                        'texto' => $valor,
                    ];
                }
            }

            // 3. La llamada a un PRODUCTOR con un literal: `$this->error('...')`.
            if ($id === T_STRING && in_array($texto, self::PRODUCTORES, true)) {
                $anterior = self::tokenEn($tokens, $indice - 1, -1);

                // Un `Log::error(...)` NO es un mensaje: es un log.
                $esLlamadaEstatica = $anterior !== null && $anterior[0] === T_DOUBLE_COLON;

                $siguiente = $tokens[$indice + 1] ?? null;

                if (! $esLlamadaEstatica && $siguiente !== null && $siguiente[1] === '(') {
                    $literal = self::literalDe($tokens, $indice + 2);

                    if ($literal !== null) {
                        $hallazgos[] = [
                            'tipo' => 'mensaje-a-pelo',
                            'ruta' => $ruta,
                            'linea' => $linea,
                            'texto' => $literal,
                        ];
                    }
                }
            }

            // 4. El LITERAL con PALABRAS dentro de un PRODUCTOR: el mensaje se
            //    escribe en el sitio que lo produce, no en el catalogo.
            if ($productor && ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE)) {
                if (self::tienePalabras($texto)) {
                    $hallazgos[] = [
                        'tipo' => 'mensaje-a-pelo',
                        'ruta' => $ruta,
                        'linea' => $linea,
                        'texto' => trim($texto),
                    ];
                }
            }

            // 5. El fin del METODO: la llave que cierra su cuerpo.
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
     * ¿Es este token la clave que se busca?
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function esLaClave(array $tokens, int $indice, string $clave): bool
    {
        $token = self::tokenEn($tokens, $indice, -1);

        if ($token === null || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return false;
        }

        return trim($token[1], "'\"") === $clave;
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
