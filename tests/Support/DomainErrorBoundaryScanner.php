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
