<?php

namespace Tests\Support;

/**
 * El ESCANER del BORDE: el `catch` del DOMINIO va ANTES del GENERICO.
 *
 * REGLA que hace ejecutable: *la excepcion TIPADA del dominio se captura
 * antes que la generica*. PHP comprueba los `catch` en orden, y con el orden
 * equivocado la excepcion tipada cae en el `catch` generico: el codigo se
 * pierde y el usuario vuelve a leer el mensaje en crudo.
 *
 * Y POR QUE UN ESCANER Y NO UNA LISTA: el orden de los `catch` es una
 * PROPIEDAD del codigo, no un dato que alguien mantenga en una lista. Un
 * `catch` nuevo, copiado de otro sitio, rompe el orden en silencio: la
 * suite sigue en verde y el fallo vuelve a castellano.
 *
 * Y QUE MIRA: los `catch (RuntimeException $fallo)` del BORDE
 * (`app/Http/Controllers/**`), y el `catch` que los precede. Y CUENTA los
 * sitios que reenvian el fallo al `errorMsg` del 422: son los 47 de la
 * deuda, y tienen que seguir siendo 47 (ni mas ni menos: el numero es la
 * medida del alcance).
 */
final class DomainErrorBoundaryScanner
{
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
        return self::raiz().'/app/Http/Controllers';
    }

    /**
     * El directorio del DOMINIO que se escanea por defecto.
     *
     * Y POR QUE EL DOMINIO TAMBIEN (F3-24): el corredor de emision esta en el
     * dominio y su `catch (Throwable)` es el que se traga el codigo. Con el
     * orden equivocado, la excepcion tipada cae en el generico, el codigo se
     * pierde y el cajero vuelve a leer la frase en castellano.
     */
    public static function directorioDelDominioPorDefecto(): string
    {
        return self::raiz().'/app/Domain';
    }

    /**
     * Los HALLAZGOS: los `catch` genericos que llegan antes que el tipado.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, detalle: string}>
     */
    public static function hallazgos(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $hallazgos = [];

        foreach (self::ficheros($directorio) as $fichero) {
            $codigo = (string) file_get_contents($fichero);
            $tokens = token_get_all($codigo);
            $n = count($tokens);

            $anterior = null;

            for ($i = 0; $i < $n; $i++) {
                $token = $tokens[$i];

                if (! is_array($token) || $token[0] !== T_CATCH) {
                    continue;
                }

                $lista = '';
                $j = $i + 1;
                $profundidad = 0;

                for (; $j < $n; $j++) {
                    $pieza = $tokens[$j];
                    $texto = is_array($pieza) ? $pieza[1] : $pieza;
                    $lista .= $texto;

                    if ($texto === '(') {
                        $profundidad++;
                    }

                    if ($texto === ')') {
                        $profundidad--;

                        if ($profundidad === 0) {
                            break;
                        }
                    }
                }

                $linea = is_array($token) ? $token[2] : 0;

                // 1. El `catch` GENERICO del dominio: tiene que ir DESPUES del
                //    tipado.
                if (preg_match('/^\s*\(\s*RuntimeException\s+\$(\w+)\s*\)/', $lista)) {
                    if ($anterior === null || ! preg_match('/^\s*\(\s*DomainException\s+\$(\w+)\s*\)/', $anterior)) {
                        $hallazgos[] = [
                            'tipo' => 'orden-incorrecto',
                            'ruta' => self::ruta($fichero),
                            'linea' => $linea,
                            'detalle' => 'el catch de RuntimeException no va detras de uno de DomainException',
                        ];
                    }
                }

                $anterior = $lista;

                // 2. El salto al final del `catch`, para no leer el cuerpo
                //    como si fueran mas `catch`.
                $profundidad = 0;

                for ($k = $j + 1; $k < $n; $k++) {
                    $pieza = $tokens[$k];
                    $texto = is_array($pieza) ? $pieza[1] : $pieza;

                    if ($texto === '{') {
                        $profundidad++;
                    }

                    if ($texto === '}') {
                        $profundidad--;

                        if ($profundidad === 0) {
                            break;
                        }
                    }
                }

                $i = $k;
            }
        }

        return $hallazgos;
    }

    /**
     * Los HALLAZGOS del DOMINIO: el `catch` generico que se traga el codigo.
     *
     * REGLA que hace ejecutable: *en el DOMINIO, el `catch` de la excepcion
     * TIPADA va ANTES del `catch` generico*. PHP comprueba los `catch` en
     * orden, y con el orden equivocado la excepcion tipada cae en el
     * generico: el codigo se pierde y quien esta delante de la pantalla
     * vuelve a leer la frase en crudo.
     *
     * Y QUE MIRA, Y QUE NO: mira el `catch (Throwable $fallo)` que PROPAGA el
     * fallo (lo re-lanza, o lee su codigo o su mensaje). Ese es el sitio
     * donde el codigo se pierde. Un `catch (Throwable)` que se TRAGA el
     * fallo a proposito (el que no puede hacer perder una venta, el que no
     * puede convertir un fallo de emision en un fallo de auditoria) no es un
     * hallazgo: ahi no hay nada que_PROPAGAR_.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, detalle: string}>
     */
    public static function hallazgosDelDominio(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioDelDominioPorDefecto();

        $hallazgos = [];

        foreach (self::ficheros($directorio) as $fichero) {
            $codigo = (string) file_get_contents($fichero);
            $tokens = token_get_all($codigo);
            $n = count($tokens);

            // El `catch` ANTERIOR de la MISMA cadena: la cadena son los
            // `catch` seguidos de un `try`, sin nada entre ellos.
            $listaAnterior = null;
            $finDelAnterior = null;

            for ($i = 0; $i < $n; $i++) {
                $token = $tokens[$i];

                if (! is_array($token) || $token[0] !== T_CATCH) {
                    continue;
                }

                $lista = '';
                $j = $i + 1;
                $profundidad = 0;

                for (; $j < $n; $j++) {
                    $pieza = $tokens[$j];
                    $texto = is_array($pieza) ? $pieza[1] : $pieza;
                    $lista .= $texto;

                    if ($texto === '(') {
                        $profundidad++;
                    }

                    if ($texto === ')') {
                        $profundidad--;

                        if ($profundidad === 0) {
                            break;
                        }
                    }
                }

                $linea = is_array($token) ? $token[2] : 0;
                $cuerpo = self::cuerpoDelCatch($tokens, $j);

                // Y la CADENA: dos `catch` son de la misma cadena cuando
                //    entre el cuerpo del anterior y este no hay nada mas que
                //    espacios. Un `try` que se abre de nuevo empieza otra.
                $continua = $finDelAnterior !== null
                    && self::soloEspacios($tokens, $finDelAnterior + 1, $i);

                $previoDeCadena = $continua ? $listaAnterior : null;

                // 1. El `catch` GENERICO del DOMINIO: tiene que ir DESPUES del
                //    tipado, y SOLO cuando PROPAGA el fallo.
                if (preg_match('/^\s*\(\s*Throwable\s+\$(\w+)\s*\)/', $lista, $coincidencia) === 1) {
                    $variable = $coincidencia[1];

                    $tipado = $previoDeCadena !== null
                        && preg_match('/^\s*\(\s*DomainException\s+\$(\w+)\s*\)/', $previoDeCadena) === 1;

                    if (! $tipado && $cuerpo !== null && self::usaLaVariable($tokens, $cuerpo, $variable)) {
                        $hallazgos[] = [
                            'tipo' => 'orden-incorrecto',
                            'ruta' => self::ruta($fichero),
                            'linea' => $linea,
                            'detalle' => 'el catch de Throwable propaga el fallo y no va detras de uno de DomainException',
                        ];
                    }
                }

                // 2. Y el `catch` ANTERIOR, para el siguiente.
                $listaAnterior = $lista;

                if ($cuerpo !== null) {
                    $finDelAnterior = $cuerpo[1];
                }
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo del DOMINIO: la cabecera, una linea por hallazgo y
     * el cierre de la regla.
     *
     * @param  list<array{tipo: string, ruta: string, linea: int, detalle: string}>  $hallazgos
     */
    public static function mensajeDeFalloDelDominio(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el dominio no captura el fallo tipado antes que el generico ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta'].':'.$hallazgo['linea']
                .'  tipo='.$hallazgo['tipo']
                .'  '.$hallazgo['detalle'];
        }

        return $mensaje."\n".'El catch del DOMINIO va ANTES: con el orden equivocado la excepcion '
            .'tipada cae en el catch generico y el codigo se pierde.';
    }

    /**
     * El CUERPO de un `catch`: el rango de tokens entre sus llaves.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return array{0: int, 1: int}|null El indice de la llave que abre y el
     *                                    de la que cierra.
     */
    private static function cuerpoDelCatch(array $tokens, int $indice): ?array
    {
        $n = count($tokens);
        $apertura = null;

        for ($i = $indice + 1; $i < $n; $i++) {
            $texto = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];

            if ($texto === '{') {
                $apertura = $i;

                break;
            }

            if ($texto === ';') {
                return null;
            }
        }

        if ($apertura === null) {
            return null;
        }

        $profundidad = 0;

        for ($i = $apertura; $i < $n; $i++) {
            $texto = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];

            if ($texto === '{') {
                $profundidad++;
            }

            if ($texto === '}') {
                $profundidad--;

                if ($profundidad === 0) {
                    return [$apertura, $i];
                }
            }
        }

        return null;
    }

    /**
     * ¿El CUERPO usa la variable del `catch`?
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @param  array{0: int, 1: int}  $cuerpo
     */
    private static function usaLaVariable(array $tokens, array $cuerpo, string $variable): bool
    {
        for ($i = $cuerpo[0]; $i <= $cuerpo[1]; $i++) {
            $token = $tokens[$i];

            if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$'.$variable) {
                return true;
            }
        }

        return false;
    }

    /**
     * ¿Entre dos indices hay SOLO espacios?
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function soloEspacios(array $tokens, int $desde, int $hasta): bool
    {
        for ($i = $desde; $i < $hasta; $i++) {
            $token = $tokens[$i];

            if (is_array($token) && $token[0] === T_WHITESPACE) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * Los SITIOS que reenvian el fallo del dominio al `errorMsg` del 422.
     *
     * @return list<array{ruta: string, linea: int}>
     */
    public static function sitiosDelErrorMsg(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $sitios = [];

        foreach (self::ficheros($directorio) as $fichero) {
            $lineas = explode("\n", (string) file_get_contents($fichero));

            foreach ($lineas as $i => $linea) {
                if (preg_match("/errorMsg'\s*=>\s*\\\$fallo->getMessage\(\)/", $linea)) {
                    $sitios[] = [
                        'ruta' => self::ruta($fichero),
                        'linea' => $i + 1,
                    ];
                }
            }
        }

        return $sitios;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre
     * de la regla.
     *
     * @param  list<array{tipo: string, ruta: string, linea: int, detalle: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el borde no captura el fallo del dominio antes que el generico ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta'].':'.$hallazgo['linea']
                .'  tipo='.$hallazgo['tipo']
                .'  '.$hallazgo['detalle'];
        }

        return $mensaje."\n".'El catch del DOMINIO va ANTES: con el orden equivocado la excepcion '
            .'tipada cae en el catch generico y el codigo se pierde.';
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
