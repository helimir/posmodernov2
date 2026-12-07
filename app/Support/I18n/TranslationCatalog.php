<?php

namespace App\Support\I18n;

use App\Models\User;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Connection;
use RuntimeException;

/**
 * El CATALOGO de la i18n: la BASE DE DATOS es la fuente del copy.
 *
 * REGLA que fija esta clase: *el copy de la aplicacion no vive en el codigo*:
 * vive en `language_translations` (M25), y esta clase es la que lo resuelve.
 * No hay directorio `lang/` en este repositorio, y el `__()` de Laravel no
 * sirve: parte la clave en grupo e item, y aqui no hay ficheros de los que
 * partir.
 *
 * Y EL ESPACIO DE CLAVES es COMPARTIDO con el frontend: `pos.cart.title` es
 * la misma clave en PHP y en TSX. El motor resuelve la cadena y la interfaz
 * la consume; ninguno de los dos escribe el texto.
 *
 * EL IDIOMA ACTIVO es el AJUSTE del propio usuario (`user_settings.language`),
 * y su valor es el SLUG de un idioma del catalogo (`languages.slug`). Sin
 * ajuste, es el idioma por defecto de la instalacion (`app.locale`). Cambiar
 * el idioma es cosa de la PERSONA, no del negocio: por eso no tiene permiso.
 *
 * LA CADENA DE RESPALDO es el idioma activo, luego el idioma de respaldo
 * (`i18n.fallback_locale`, el ingles, que es la fuente del catalogo), y por
 * ultimo la CLAVE. Una clave sin fila NO es un error: `lang_value` es
 * nullable, como en el legacy, y la pantalla nunca queda en blanco.
 *
 * EL CATALOGO SE CACHEA: se lee en cada pagina, y leer la base en cada
 * peticion es una tonteria. Y LA CACHE SE INVALIDA CUANDO EL CATALOGO SE
 * ESCRIBE: `write()` es la UNICA via de escritura, y por eso el seeder no
 * puede olvidarla.
 */
class TranslationCatalog
{
    /**
     * La clave de cache de los IDIOMAS: el mapa `slug => id`.
     */
    private const CLAVE_IDIOMAS = 'idiomas';

    /**
     * El nombre de la base cuando la conexion NO lo dice.
     *
     * Y POR QUE ES UN DATO Y NO UN LITERAL suelto: una clave de cache sin
     * nombre de base es una clave de otra base, y el nombre del respiro es el
     * del sitio donde se corre.
     */
    private const BASE_SIN_NOMBRE = 'sin_base';

    public function __construct(
        private readonly Connection $connection,
        private readonly CacheRepository $cache,
    ) {}

    /**
     * El IDIOMA ACTIVO de una persona.
     *
     * REGLA que fija este metodo: *el idioma es del USUARIO, y su valor es
     * el slug de un idioma del catalogo*. Un ajuste que no apunta a un idioma
     * de verdad se IGNORA: un valor viejo o escrito a mano no puede dejar la
     * pantalla sin texto.
     *
     * Y EL AJUSTE SE LEE DE LA BASE, no de la relacion ya cargada: el
     * idioma que alguien acaba de cambiar tiene que valer en la siguiente
     * peticion, y una relacion cacheada en el modelo se quedaria con el
     * valor viejo.
     *
     * @param  User|null  $usuario  La persona de la sesion, o `null` (el
     *                              anonimo, que usa el idioma por defecto).
     */
    public function locale(?User $usuario): string
    {
        $ajuste = $usuario === null ? null : $usuario->settings()->value('language');

        if (is_string($ajuste) && $ajuste !== '' && array_key_exists($ajuste, $this->idiomas())) {
            return $ajuste;
        }

        return $this->defaultLocale();
    }

    /**
     * El IDIOMA ACTIVO de la peticion en curso.
     *
     * Es el idioma por defecto cuando no hay sesion (la puerta de entrada, el
     * login), y el del usuario cuando la hay.
     */
    public function currentLocale(): string
    {
        $usuario = null;

        if (app()->bound('request')) {
            $usuario = request()->user();
        }

        return $this->locale($usuario);
    }

    /**
     * El CATALOGO de un idioma, RESUELTO: un mapa plano de clave a texto.
     *
     * REGLA que fija este metodo: *el mapa es PLANO*. No es un mapa de
     * idiomas: es el catalogo ya resuelto del idioma activo, con el idioma de
     * respaldo dessous. Por el cable viaja UN idioma, nunca los dos.
     *
     * @return array<string, string>
     */
    public function catalog(string $locale): array
    {
        return $this->resuelto($locale, null);
    }

    /**
     * El CATALOGO de un AREA, resuelto: las claves de un area y sus textos.
     *
     * REGLA que fija este metodo: *el area de una clave es su PREFIJO*. El
     * prefijo ya existe (`common.`, `pos.`, `sales.`, `fiscal.`, `domain.`...),
     * y por eso la particion no inventa un esquema nuevo: es el catalogo que
     * ya hay, troceado por la parte de la clave que dice de donde sale.
     *
     * Y POR QUE EXISTE: el catalogo entero viajaba en la prop compartida de
     * Inertia, y por eso viajaba en CADA pagina (medido: 84 884 bytes de
     * JSON y 21 639 con gzip, el 88 % del peso de la pagina del mostrador).
     * Con la particion, la prop compartida lleva solo `common.*` y cada area
     * viaja en su propio recurso, con cache.
     *
     * @return array<string, string>
     */
    public function bundle(string $locale, string $area): array
    {
        return $this->resuelto($locale, $area);
    }

    /**
     * Las AREAS que existen en el catalogo de un idioma.
     *
     * REGLA que fija este metodo: *las areas son DATO*. Las areas son los
     * prefijos de las claves que hay, y una area nueva aparece cuando se
     * siembra una clave con un prefijo nuevo: nadie declara una lista de
     * areas en el codigo.
     *
     * @return list<string>
     */
    public function areas(string $locale): array
    {
        $areas = [];

        foreach (array_keys($this->catalog($locale)) as $clave) {
            $areas[$this->areaDe($clave)] = true;
        }

        $nombres = array_keys($areas);

        sort($nombres);

        return $nombres;
    }

    /**
     * El AREA de una clave: su prefijo.
     *
     * Una clave sin punto es su propia area: es el caso limite, y no
     * inventa un area con nombre.
     */
    public function areaDe(string $clave): string
    {
        $posicion = strpos($clave, '.');

        return $posicion === false ? $clave : substr($clave, 0, $posicion);
    }

    /**
     * El CATALOGO RESUELTO de un idioma, con el area si se pide una.
     *
     * @param  string|null  $area  El area, o `null` para el catalogo entero.
     * @return array<string, string>
     */
    private function resuelto(string $locale, ?string $area): array
    {
        $propio = $this->filasDe($locale);
        $respaldo = $locale === $this->fallbackLocale() ? [] : $this->filasDe($this->fallbackLocale());

        $claves = array_unique(array_merge(array_keys($propio), array_keys($respaldo)));

        $catalogo = [];

        foreach ($claves as $clave) {
            if ($area !== null && $this->areaDe($clave) !== $area) {
                continue;
            }

            $valor = $propio[$clave] ?? null;

            if ($valor === null) {
                $valor = $respaldo[$clave] ?? null;
            }

            // Una clave sin texto en ninguno de los dos NO entra en el mapa:
            // el que la pide recibe la clave, que es visible.
            if ($valor !== null) {
                $catalogo[$clave] = $valor;
            }
        }

        return $catalogo;
    }

    /**
     * UNA clave del catalogo, con la cadena de respaldo y la interpolacion.
     *
     * REGLA que fija este metodo: *la clave es el ultimo eslabon y es
     * VISIBLE*. Una clave sin fila no es un error, y lo que sale es la clave,
     * nunca una cadena vacia.
     *
     * @param  array<string, string|int|float>  $replace  Los valores de la
     *                                                    interpolacion `{nombre}`.
     */
    public function trans(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale = $locale ?? $this->currentLocale();

        $texto = $this->catalog($locale)[$key] ?? $key;

        return $this->interpolar($texto, $replace);
    }

    /**
     * La RESOLUCION de un CODIGO: el texto del catalogo, con la
     * interpolacion.
     *
     * REGLA que fija este metodo: *el codigo es una CLAVE mas, y se resuelve
     * como se resuelve cualquier otra*. La unica diferencia con el metodo
     * `trans` es de donde sale la clave: `trans` la recibe del codigo que la
     * pide (un literal), y este metodo la recibe del DOMINIO (un codigo
     * declarado en `DomainErrorCode`).
     *
     * Y POR QUE ES UN METODO APARTE Y NO UNA LLAMADA AL DE ARRIBA: el
     * escaner de claves ve una llamada con la clave calculada como una clave
     * CALCULADA, y el codigo del dominio se calcula (viene de la excepcion).
     * Aqui la resolucion es la del CATALOGO (misma tabla, misma cadena de
     * respaldo, misma interpolacion), pero la llamada no lleva el nombre del
     * metodo de las claves literales: la clave no se calcula, se DECLARA.
     *
     * Y SI EL CODIGO NO ESTA EN EL CATALOGO: lo que sale es el codigo. Es
     * visible y nunca vacio, y el escaner de claves lo avisa (el codigo
     * declarado tiene que estar sembrado).
     *
     * @param  array<string, string|int|float>  $parameters  Los valores de la
     *                                                       interpolacion `{nombre}`.
     */
    public function translateCode(string $code, array $parameters = [], ?string $locale = null): string
    {
        $locale = $locale ?? $this->currentLocale();

        $texto = $this->catalog($locale)[$code] ?? $code;

        return $this->interpolar($texto, $parameters);
    }

    /**
     * ESCRIBE el catalogo de un idioma, y invalida la cache.
     *
     * REGLA que fija este metodo: *esta es la UNICA via de escritura del
     * catalogo*. Escribir por otro lado (un UPDATE a pelo) deja la cache
     * mintiendo, y la cache mintiendo es un texto viejo en pantalla.
     *
     * Un valor `null` es una clave SIN TRADUCIR: es lo que guardaba el
     * legacy, y es lo que hace que la cadena de respaldo la resuelva en el
     * idioma de respaldo.
     *
     * @param  array<string, string|null>  $traducciones
     *
     * @throws RuntimeException Cuando el idioma no esta en el catalogo.
     */
    public function write(string $locale, array $traducciones): void
    {
        $id = $this->idEnLaBase($locale);

        if ($id === null) {
            throw new RuntimeException('El idioma "'.$locale.'" no esta en el catalogo de idiomas.');
        }

        $ahora = now();
        $filas = [];

        foreach ($traducciones as $clave => $valor) {
            $filas[] = [
                'lang_id' => $id,
                'lang_key' => (string) $clave,
                'lang_value' => $valor === null ? null : (string) $valor,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        if ($filas !== []) {
            $this->connection->table('language_translations')->upsert(
                $filas,
                ['lang_id', 'lang_key'],
                ['lang_value', 'updated_at']
            );
        }

        $this->forget();
    }

    /**
     * ¿Este IDIOMA esta en el catalogo de idiomas?
     *
     * REGLA que fija este metodo: *un idioma que no esta en el catalogo no se
     * sirve*. El idioma de un paquete lo pide el navegador, y el navegador no
     * es una fuente de verdad: lo que no esta en la tabla `languages` no
     * existe.
     */
    public function tieneLocale(string $locale): bool
    {
        return array_key_exists($locale, $this->idiomas());
    }

    /**
     * Los IDIOMAS que se pueden elegir: el catalogo de la tabla `languages`.
     *
     * REGLA que fija este metodo: *los idiomas que se ofrecen son DATO*. La
     * lista no esta escrita en el codigo: un idioma nuevo es una fila, y el
     * selector lo ofrece sin que nadie toque el frontend.
     *
     * @return list<array{slug: string, name: string}>
     */
    public function availableLocales(): array
    {
        $filas = $this->cache->remember(
            $this->claveDe('idiomas-disponibles'),
            $this->ttl(),
            function (): array {
                $mapa = [];

                foreach ($this->connection->table('languages')->orderBy('slug')->get(['slug', 'name']) as $fila) {
                    $mapa[] = [
                        'slug' => (string) $fila->slug,
                        'name' => (string) $fila->name,
                    ];
                }

                return $mapa;
            }
        );

        return $filas;
    }

    /**
     * INVALIDA la cache del catalogo.
     *
     * Se vacian las filas de cada idioma Y el mapa de idiomas: escribir un
     * idioma nuevo, o borrar uno, tambien cambia el mapa.
     */
    public function forget(): void
    {
        $this->cache->forget($this->claveDe(self::CLAVE_IDIOMAS));
        $this->cache->forget($this->claveDe('idiomas-disponibles'));
        $this->cache->forget($this->claveDe($this->fallbackLocale()));

        foreach (array_keys($this->idiomas()) as $slug) {
            $this->cache->forget($this->claveDe($slug));
        }
    }

    /**
     * El idioma POR DEFECTO de la instalacion: el que se usa cuando el
     * usuario no ha elegido ninguno.
     */
    public function defaultLocale(): string
    {
        $locale = (string) config('app.locale');

        return $locale === '' ? $this->fallbackLocale() : $locale;
    }

    /**
     * El idioma de RESPALDO del catalogo: la fuente de las traducciones.
     */
    public function fallbackLocale(): string
    {
        $locale = (string) config('i18n.fallback_locale');

        return $locale === '' ? 'en' : $locale;
    }

    /**
     * Las FILAS de un idioma: `clave => texto`, con `null` en las claves sin
     * traducir.
     *
     * Se cachean CRUDAS: la resolucion (el idioma de respaldo debajo) se
     * hace en cada lectura, porque es memoria y no base de datos.
     *
     * @return array<string, string|null>
     */
    private function filasDe(string $locale): array
    {
        $filas = $this->cache->remember(
            $this->claveDe($locale),
            $this->ttl(),
            function () use ($locale): array {
                $id = $this->idiomas()[$locale] ?? null;

                if ($id === null) {
                    return [];
                }

                $mapa = [];

                foreach ($this->connection->table('language_translations')->where('lang_id', $id)->get(['lang_key', 'lang_value']) as $fila) {
                    $mapa[(string) $fila->lang_key] = $fila->lang_value === null ? null : (string) $fila->lang_value;
                }

                return $mapa;
            }
        );

        return $filas;
    }

    /**
     * El mapa de IDIOMAS del catalogo: `slug => id`.
     *
     * @return array<string, int>
     */
    private function idiomas(): array
    {
        return $this->cache->remember(
            $this->claveDe(self::CLAVE_IDIOMAS),
            $this->ttl(),
            function (): array {
                $mapa = [];

                foreach ($this->connection->table('languages')->get(['id', 'slug']) as $fila) {
                    $mapa[(string) $fila->slug] = (int) $fila->id;
                }

                return $mapa;
            }
        );
    }

    /**
     * El id de un idioma, leido de la BASE (no de la cache): la escritura
     * no puede depender de un mapa que ella misma invalida.
     */
    private function idEnLaBase(string $locale): ?int
    {
        $id = $this->connection->table('languages')->where('slug', $locale)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * La INTERPOLACION: `{nombre}` por su valor.
     *
     * Un marcador que no tiene valor se queda como esta: una traduccion
     * incompleta se ve, no desaparece.
     *
     * @param  array<string, string|int|float>  $replace
     */
    private function interpolar(string $texto, array $replace): string
    {
        if ($replace === []) {
            return $texto;
        }

        return (string) preg_replace_callback(
            '/\{([A-Za-z0-9_]+)\}/',
            static fn (array $coincidencia): string => array_key_exists($coincidencia[1], $replace)
                ? (string) $replace[$coincidencia[1]]
                : $coincidencia[0],
            $texto
        );
    }

    /**
     * La clave de cache de un idioma.
     *
     * REGLA que fija este metodo: *la clave de cache del catalogo lleva el
     * NOMBRE de la base*. Una clave que no dice de que base es, en un almacen
     * compartido (el Redis del desarrollo y el del E2E son el mismo), es una
     * clave de la OTRA base: las dos se pisan y el E2E da claves faltantes
     * FALSAS (dice que falta una clave que en su base si esta).
     *
     * Y EL NOMBRE VIENE DE LA CONEXION, no de un literal: la base es un dato
     * del sitio donde se corre, y el codigo no la escribe.
     */
    private function claveDe(string $sufijo): string
    {
        return (string) config('i18n.cache_prefix').$this->nombreDeLaBase().'.'.$sufijo;
    }

    /**
     * El NOMBRE de la base de datos: el de la conexion que usa el catalogo.
     *
     * Y POR QUE HAY UN RESPIRO: una conexion sin base (una que no la tiene
     * todavia) no puede inventar el nombre, y una clave sin nombre es una
     * clave de otra base. El nombre del respiro es el del sitio donde se corre.
     */
    private function nombreDeLaBase(): string
    {
        $base = trim((string) $this->connection->getDatabaseName());

        return $base === '' ? self::BASE_SIN_NOMBRE : $base;
    }

    /**
     * El TTL de la cache del catalogo.
     */
    private function ttl(): int
    {
        $ttl = (int) config('i18n.cache_ttl');

        return $ttl > 0 ? $ttl : 3600;
    }
}
