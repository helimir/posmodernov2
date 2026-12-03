<?php

namespace Tests\Support;

use App\Domain\Exceptions\DomainErrorCode;

/**
 * El ESCANER de las CLAVES del catalogo de la i18n (F3-13a).
 *
 * REGLA que hace ejecutable: *el copy de la aplicacion es DATO, y ninguna
 * pantalla puede pedir una clave que el catalogo no tiene*.
 *
 * EL PROBLEMA que este escaner cierra: cuando el copy pasa de codigo a dato,
 * NADA lo ata. Si el seeder pierde `common.print.queued`, la caja enseña
 * `common.print.queued` en vez del texto, y la suite sigue en VERDE: nadie
 * mira la pantalla, y el seeder no sabe quien lo lee. Un catalogo y un
 * codigo que no se hablan son dos verdades.
 *
 * QUE ESCANEA:
 *
 *  - `resources/js/**`: las claves que pide el NAVEGADOR con `t('...')`.
 *  - `app/**`: las claves que pide el SERVIDOR con `trans('...')`.
 *
 * Y CONTRA QUE: el catalogo declarado en
 * `database/seeders/LanguageCatalogSeeder.php`. El escaner mira el DECLARADO
 * y no la base: el catalogo es un dato sembrado, y su declaracion es lo que
 * se escribe en `language_translations`.
 *
 * Y EL CATALOGO SE LEE CON LAS DOS FORMAS: `=>` (el array de PHP del
 * seeder) y `:` (el objeto del fixture), porque lo que se busca es una
 * DECLARACION de clave y sus dos textos, no un lenguaje concreto.
 *
 * LOS TRES HALLAZGOS:
 *
 *  - `usada-no-sembrada`: el codigo pide una clave que el catalogo no tiene.
 *    La pantalla enseñaria la clave en crudo.
 *  - `sembrada-no-usada`: el catalogo tiene una clave que nadie pide. Es
 *    copy muerto: una traduccion que nadie lee y que nadie mantiene.
 *  - `clave-dinamica`: el codigo pide una clave que COMPUTA. El escaner solo
 *    ve literales, y una clave dinamica escapa de las dos garantias: nadie
 *    comprueba que exista.
 *
 * Y ES UN ESCANER, NO UNA LISTA: no lleva el catalogo dentro. Crece solo
 * cuando F3-13b extraiga mas pantallas, y no hay que tocarlo para que la
 * garantia siga valiendo.
 */
final class TranslationKeyScanner
{
    /**
     * El LENGUAJE de los ficheros: el navegador (`ts`) o el servidor (`php`).
     */
    private const TS = 'ts';

    private const PHP = 'php';

    /**
     * La raiz del proyecto. Se deduce del propio fichero y no de la
     * aplicacion: el escaner tiene que poder usarse tambien desde un test de
     * `tests/Unit`, donde Laravel no arranca.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El directorio del NAVEGADOR que se escanea por defecto.
     */
    public static function directorioTsPorDefecto(): string
    {
        return self::raiz().'/resources/js';
    }

    /**
     * El directorio del SERVIDOR que se escanea por defecto.
     */
    public static function directorioPhpPorDefecto(): string
    {
        return self::raiz().'/app';
    }

    /**
     * El fichero donde se DECLARA el catalogo.
     */
    public static function ficheroCatalogoPorDefecto(): string
    {
        return self::raiz().'/database/seeders/LanguageCatalogSeeder.php';
    }

    /**
     * Las CLAVES que pide el codigo de un directorio.
     *
     * @return list<array{clave: string, ruta: string, linea: int}>
     */
    public static function clavesUsadas(?string $directorio = null, string $lenguaje = self::TS): array
    {
        $directorio = $directorio ?? ($lenguaje === self::TS ? self::directorioTsPorDefecto() : self::directorioPhpPorDefecto());

        $usadas = [];

        foreach (self::ficheros($directorio, $lenguaje) as $fichero) {
            $codigo = (string) file_get_contents($fichero);

            foreach (self::coincidencias($codigo, self::patronDeLiteral($lenguaje)) as $coincidencia) {
                $usadas[] = [
                    'clave' => $coincidencia['valor'],
                    'ruta' => self::ruta($fichero),
                    'linea' => $coincidencia['linea'],
                ];
            }
        }

        // Y LOS CODIGOS DEL DOMINIO son claves usadas: la lista DECLARADA de
        // `DomainErrorCode` es el sitio del que salen, y el catalogo tiene que
        // tenerlos. Sin esta parte, el escaner los daria por copy MUERTO (una
        // clave sembrada que nadie pide) y no avisaria de los que faltan.
        if ($lenguaje === self::PHP) {
            foreach (DomainErrorCode::all() as $codigo) {
                $usadas[] = [
                    'clave' => $codigo,
                    'ruta' => 'app/Domain/Exceptions/DomainErrorCode.php',
                    'linea' => 0,
                ];
            }
        }

        return $usadas;
    }

    /**
     * Las llamadas con una clave DINAMICA: la que el escaner no puede ver.
     *
     * @return list<array{argumento: string, ruta: string, linea: int}>
     */
    public static function llamadasDinamicas(?string $directorio = null, string $lenguaje = self::TS): array
    {
        $directorio = $directorio ?? ($lenguaje === self::TS ? self::directorioTsPorDefecto() : self::directorioPhpPorDefecto());

        $dinamicas = [];

        foreach (self::ficheros($directorio, $lenguaje) as $fichero) {
            $codigo = (string) file_get_contents($fichero);

            foreach (self::coincidencias($codigo, self::patronDeDinamica($lenguaje)) as $coincidencia) {
                $dinamicas[] = [
                    'argumento' => $coincidencia['valor'],
                    'ruta' => self::ruta($fichero),
                    'linea' => $coincidencia['linea'],
                ];
            }
        }

        return $dinamicas;
    }

    /**
     * Las CLAVES del catalogo DECLARADO.
     *
     * @return list<string>
     */
    public static function clavesDelCatalogo(?string $fichero = null): array
    {
        $fichero = $fichero ?? self::ficheroCatalogoPorDefecto();

        if (! is_file($fichero)) {
            return [];
        }

        $codigo = (string) file_get_contents($fichero);

        $claves = [];

        foreach (self::coincidencias($codigo, "/^\s*'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)'\s*(?:=>|:)\s*\[/m") as $coincidencia) {
            $claves[] = $coincidencia['valor'];
        }

        return array_values(array_unique($claves));
    }

    /**
     * Los HALLAZGOS DE USO: una clave que el codigo pide y el catalogo no
     * tiene, y una clave que el codigo COMPUTA (y que nadie comprueba).
     *
     * @return list<array{tipo: string, clave: string, ruta: string, linea: int}>
     */
    public static function hallazgosDeUso(?string $directorioTs = null, ?string $directorioPhp = null): array
    {
        $catalogo = self::clavesDelCatalogo();

        $hallazgos = [];

        foreach ([self::TS, self::PHP] as $lenguaje) {
            $directorio = $lenguaje === self::TS ? $directorioTs : $directorioPhp;

            foreach (self::clavesUsadas($directorio, $lenguaje) as $usada) {
                if (in_array($usada['clave'], $catalogo, true)) {
                    continue;
                }

                $hallazgos[] = [
                    'tipo' => 'usada-no-sembrada',
                    'clave' => $usada['clave'],
                    'ruta' => $usada['ruta'],
                    'linea' => $usada['linea'],
                ];
            }

            foreach (self::llamadasDinamicas($directorio, $lenguaje) as $dinamica) {
                $hallazgos[] = [
                    'tipo' => 'clave-dinamica',
                    'clave' => $dinamica['argumento'],
                    'ruta' => $dinamica['ruta'],
                    'linea' => $dinamica['linea'],
                ];
            }
        }

        return $hallazgos;
    }

    /**
     * Los HALLAZGOS DE CATALOGO: una clave sembrada que nadie pide.
     *
     * @return list<array{tipo: string, clave: string, ruta: string, linea: int}>
     */
    public static function hallazgosDeCatalogo(?string $ficheroCatalogo = null): array
    {
        $catalogo = self::clavesDelCatalogo($ficheroCatalogo);

        $usadas = array_merge(
            self::clavesUsadas(self::directorioTsPorDefecto(), self::TS),
            self::clavesUsadas(self::directorioPhpPorDefecto(), self::PHP)
        );

        $peticiones = [];

        foreach ($usadas as $usada) {
            $peticiones[$usada['clave']] = true;
        }

        $hallazgos = [];

        foreach ($catalogo as $clave) {
            if (isset($peticiones[$clave])) {
                continue;
            }

            $hallazgos[] = [
                'tipo' => 'sembrada-no-usada',
                'clave' => $clave,
                'ruta' => self::ruta($ficheroCatalogo ?? self::ficheroCatalogoPorDefecto()),
                'linea' => 0,
            ];
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre de
     * la regla.
     *
     * @param  list<array{tipo: string, clave: string, ruta: string, linea: int}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el catalogo de la i18n y el codigo no se hablan ('.count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta'].':'.$hallazgo['linea']
                .'  tipo='.$hallazgo['tipo']
                .'  clave='.$hallazgo['clave'];
        }

        return $mensaje."\n".'El copy es DATO: toda clave que el codigo pide esta sembrada, '
            .'toda clave sembrada la pide alguien, y ninguna clave se calcula.';
    }

    /**
     * El PATRON de una llamada con LITERAL.
     *
     * La clave tiene que PARECER una clave del catalogo (area.subclave), y la
     * llamada tiene que ser la del traductor: `t('...')` en el navegador y
     * `trans('...')` en el servidor. El guardia impide que `format('...')` o
     * `emit('...')` se confunden con un `t(`.
     */
    private static function patronDeLiteral(string $lenguaje): string
    {
        if ($lenguaje === self::PHP) {
            return "/(?<![A-Za-z0-9_])trans\(\s*'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)'/";
        }

        return "/(?<![A-Za-z0-9_\$.])t\(\s*'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)'/";
    }

    /**
     * El PATRON de una llamada con una clave DINAMICA.
     *
     * Es el mismo guardia, pero el argumento NO puede empezar por una comilla:
     * si no la empieza, la clave se calcula y el escaner no la puede ver. El
     * argumento se captura para que el mensaje diga QUE se calcula.
     */
    private static function patronDeDinamica(string $lenguaje): string
    {
        if ($lenguaje === self::PHP) {
            return "/(?<!function )(?<![A-Za-z0-9_])trans\(\s*([^'\"\s][^,)]*)/";
        }

        return "/(?<![A-Za-z0-9_\$.])t\(\s*([^'\"\s][^,)]*)/";
    }

    /**
     * Las COINCIDENCIAS de un patron, con su linea.
     *
     * @return list<array{valor: string, linea: int}>
     */
    private static function coincidencias(string $codigo, string $patron): array
    {
        $coincidencias = [];

        if (preg_match_all($patron, $codigo, $encontradas, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            return $coincidencias;
        }

        foreach ($encontradas as $encontrada) {
            $valor = $encontrada[1][0];
            $desplazamiento = $encontrada[0][1];

            $coincidencias[] = [
                'valor' => $valor,
                'linea' => substr_count($codigo, "\n", 0, $desplazamiento) + 1,
            ];
        }

        return $coincidencias;
    }

    /**
     * Los ficheros de un directorio, recursivamente.
     *
     * @return list<string>
     */
    private static function ficheros(string $directorio, string $lenguaje): array
    {
        if (! is_dir($directorio)) {
            return [];
        }

        $extension = $lenguaje === self::PHP ? 'php' : null;

        $ficheros = [];

        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterador as $fichero) {
            if (! $fichero instanceof \SplFileInfo || ! $fichero->isFile()) {
                continue;
            }

            $extensionDelFichero = strtolower($fichero->getExtension());

            if ($extension !== null) {
                if ($extensionDelFichero !== $extension) {
                    continue;
                }
            } elseif (! in_array($extensionDelFichero, ['ts', 'tsx'], true)) {
                continue;
            }

            $ficheros[] = $fichero->getPathname();
        }

        sort($ficheros);

        return $ficheros;
    }

    /**
     * La ruta relativa a la raiz del proyecto, con separadores `/` para que
     * el mensaje sea el mismo en cualquier sistema.
     */
    private static function ruta(string $fichero): string
    {
        $raiz = str_replace('\\', '/', self::raiz()).'/';
        $relativa = str_replace('\\', '/', $fichero);

        return str_starts_with($relativa, $raiz) ? substr($relativa, strlen($raiz)) : $relativa;
    }
}
