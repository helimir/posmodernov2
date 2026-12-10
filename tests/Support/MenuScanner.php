<?php

namespace Tests\Support;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Inertia\Response as InertiaResponse;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * El ESCANER del MENU LATERAL (F3-43).
 *
 * REGLA que hace ejecutable: *el menu lateral apunta a sus pantallas por el
 * NOMBRE de su ruta, y cada entrada se pinta con el MISMO permiso que
 * protege esa pantalla*.
 *
 * EL PROBLEMA que esta regla cierra: el menu se escribia con las URL A MANO
 * (`url: '/ventas'`), y las URL escritas a mano son una SEGUNDA verdad: la
 * ruta se renombra y el menu se queda apuntando a un 404 que nadie ve, porque
 * el menu solo se prueba a ojo. Y el PERMISO de la entrada era otro valor
 * escrito a mano, con lo que una entrada podia abrir una pantalla que su
 * usuario no puede abrir: un enlace roto.
 *
 * Y EL ALCANCE del escaner: el fichero del menu (`app-sidebar.tsx`), del que
 * lee las ENTRADAS (el titulo, la ruta, el icono y el permiso). El pie del
 * menu (los enlaces externos) queda fuera: no son pantallas del sistema.
 *
 * Y POR QUE EL ESCANER LEE EL CODIGO Y NO UNA LISTA: la lista de las
 * entradas del menu seria una TERCERA verdad. El menu es el codigo, y el
 * escaner lo lee.
 */
final class MenuScanner
{
    /**
     * La raiz del proyecto: se deduce del propio fichero.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El FICHERO del menu lateral.
     */
    public static function fichero(): string
    {
        return self::raiz().'/resources/js/components/app-sidebar.tsx';
    }

    /**
     * Las ENTRADAS del menu: las del cuerpo, no las del pie.
     *
     * Cada entrada es un objeto con su titulo (la CLAVE del catalogo), su
     * ruta (el NOMBRE de la ruta de Laravel), su icono y su permiso.
     *
     * @param  string|null  $fichero  El fichero del menu, o `null` para el de
     *                                verdad. El parametro existe para que el
     *                                escaner pueda probarse con un fixture.
     * @return list<array{
     *     titulo: string|null,
     *     url: string|null,
     *     ruta: string|null,
     *     icono: string|null,
     *     permiso: string|null
     * }>
     */
    public static function entradas(?string $fichero = null): array
    {
        $fichero = $fichero ?? self::fichero();

        if (! is_file($fichero)) {
            return [];
        }

        $codigo = (string) file_get_contents($fichero);

        $bloque = self::bloqueDe($codigo, 'mainNavItems');

        if ($bloque === null) {
            return [];
        }

        $entradas = [];

        // Los OBJETOS del menu: cada uno es un `{ ... }` sin llaves dentro.
        if (preg_match_all('/\{([^{}]*)\}/s', $bloque, $objetos) === 0) {
            return [];
        }

        foreach ($objetos[1] as $cuerpo) {
            $entradas[] = [
                'titulo' => self::claveDe(self::valorDe($cuerpo, 'title')),
                'url' => self::valorDe($cuerpo, 'url'),
                'ruta' => self::rutaDe(self::valorDe($cuerpo, 'url')),
                'icono' => self::valorDe($cuerpo, 'icon'),
                'permiso' => self::valorDe($cuerpo, 'permission'),
            ];
        }

        return $entradas;
    }

    /**
     * Las ENTRADAS que apuntan a una pantalla del sistema (no a un enlace
     * externo).
     *
     * @return list<array{
     *     titulo: string|null,
     *     url: string|null,
     *     ruta: string|null,
     *     icono: string|null,
     *     permiso: string|null
     * }>
     */
    public static function entradasConRuta(): array
    {
        return array_values(array_filter(
            self::entradas(),
            static fn (array $entrada): bool => $entrada['ruta'] !== null,
        ));
    }

    /**
     * Los HALLAZGOS: lo que el menu hace mal.
     *
     * Los tipos:
     *
     *  - `url-a-mano`: la entrada escribe la URL en vez del NOMBRE de la ruta.
     *  - `ruta-que-no-existe`: la entrada nombra una ruta que no hay.
     *  - `permiso-que-no-protege`: la entrada pide un permiso que su ruta no
     *    acepta: un enlace roto para quien lo ve.
     *  - `la-entrada-no-es-una-pantalla`: la entrada abre una ruta que NO
     *    devuelve una pantalla (devuelve JSON): quien pincha ve un JSON crudo,
     *    no una pantalla. Un enlace del menu tiene que abrir una PANTALLA.
     *  - `sin-clave-de-catalogo`: el titulo no es una clave del catalogo.
     *  - `fuera-del-common`: el titulo no es del area `common`, y el menu es
     *    un componente de TODAS las pantallas: una clave de otra area no
     *    llegaria a las pantallas que no la declaran.
     *
     * @param  string|null  $fichero  El fichero del menu, o `null` para el de
     *                                verdad.
     * @return list<array{tipo: string, entrada: string, detalle: string}>
     */
    public static function hallazgos(?string $fichero = null): array
    {
        $hallazgos = [];

        foreach (self::entradas($fichero) as $entrada) {
            $nombre = (string) $entrada['titulo'];

            // 1. La URL A MANO: la entrada tiene que NAMBRAR su ruta.
            if ($entrada['ruta'] === null) {
                $hallazgos[] = [
                    'tipo' => 'url-a-mano',
                    'entrada' => $nombre,
                    'detalle' => 'la entrada escribe la URL en vez del nombre de la ruta',
                ];

                continue;
            }

            // 2. La RUTA QUE NO EXISTE: el menu aponta a un 404.
            if (self::laRutaNoExiste((string) $entrada['ruta'])) {
                $hallazgos[] = [
                    'tipo' => 'ruta-que-no-existe',
                    'entrada' => $nombre,
                    'detalle' => 'la ruta '.$entrada['ruta'].' no existe',
                ];

                continue;
            }

            // 3. El PERMISO QUE NO PROTEGE: la entrada se pinta para quien no
            //    puede abrir la pantalla: un enlace roto.
            if ($entrada['permiso'] !== null && ! self::laRutaAcepta((string) $entrada['ruta'], (string) $entrada['permiso'])) {
                $hallazgos[] = [
                    'tipo' => 'permiso-que-no-protege',
                    'entrada' => $nombre,
                    'detalle' => 'la ruta '.$entrada['ruta'].' no acepta el permiso '.$entrada['permiso'],
                ];
            }

            // 3.bis Y LA ENTRADA QUE NO ABRE UNA PANTALLA: una entrada del
            //      menu tiene que abrir una PANTALLA. Una ruta que devuelve un
            //      recurso JSON no es una pantalla: quien pincha ve un volcado,
            //      y un enlace que no lleva a ninguna parte no es un enlace.
            if (! self::laRutaEsPantalla((string) $entrada['ruta'])) {
                $hallazgos[] = [
                    'tipo' => 'la-entrada-no-es-una-pantalla',
                    'entrada' => $nombre,
                    'detalle' => 'la ruta '.$entrada['ruta'].' no devuelve una pantalla (devuelve un recurso)',
                ];
            }

            // 4. Y EL TITULO: una clave del catalogo, del area `common`.
            if ($entrada['titulo'] === null) {
                $hallazgos[] = [
                    'tipo' => 'sin-clave-de-catalogo',
                    'entrada' => (string) $entrada['url'],
                    'detalle' => 'el titulo no es una clave del catalogo',
                ];

                continue;
            }

            if (! str_starts_with((string) $entrada['titulo'], 'common.')) {
                $hallazgos[] = [
                    'tipo' => 'fuera-del-common',
                    'entrada' => (string) $entrada['titulo'],
                    'detalle' => 'el titulo no es una clave del area `common`',
                ];
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre de
     * la regla.
     *
     * @param  list<array{tipo: string, entrada: string, detalle: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el menu lateral y sus rutas no se hablan ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['entrada']
                .'  tipo='.$hallazgo['tipo']
                .'  '.$hallazgo['detalle'];
        }

        return $mensaje."\n".'El menu apunta a sus pantallas por el NOMBRE de la ruta, '
            .'y cada entrada pide el MISMO permiso que la protege.';
    }

    /**
     * El BLOQUE de una lista del menu: la del cuerpo (`mainNavItems`).
     */
    private static function bloqueDe(string $codigo, string $variable): ?string
    {
        $patron = '/const\s+'.$variable.'\s*(?::[^=]*)?=\s*\[(.*?)\n\s*\];/s';

        if (preg_match($patron, $codigo, $encontrado) !== 1) {
            return null;
        }

        return $encontrado[1];
    }

    /**
     * El VALOR de un campo del objeto: sin comillas y sin la llamada que lo
     * envuelve.
     */
    private static function valorDe(string $cuerpo, string $campo): ?string
    {
        if (preg_match('/(?<![\w$])'.$campo.'\s*:\s*(.+?),?\s*(?:\n|$)/', $cuerpo, $encontrado) !== 1) {
            return null;
        }

        $valor = trim($encontrado[1]);

        $valor = (string) preg_replace('/,$/', '', $valor);

        $valor = trim($valor, "'\" ");

        return $valor === '' ? null : $valor;
    }

    /**
     * El NOMBRE de la ruta de una URL: `route('ventas.index')` es
     * `ventas.index`, y `/ventas` no es ninguna ruta (una URL escrita a mano).
     */
    private static function rutaDe(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        if (preg_match('/^route\(\s*\'([^\']+)\'/', $url, $encontrado) !== 1) {
            return null;
        }

        return $encontrado[1];
    }

    /**
     * La CLAVE del catalogo de un titulo: `t('common.ventas')` es
     * `common.ventas`, y un literal (`'Ventas'`) no es ninguna clave.
     */
    private static function claveDe(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        if (preg_match('/^t\(\s*\'([^\']+)\'/', $valor, $encontrado) !== 1) {
            return null;
        }

        return $encontrado[1];
    }

    /**
     * ¿La ruta existe en la aplicacion?
     */
    private static function laRutaNoExiste(string $nombre): bool
    {
        return ! array_key_exists($nombre, self::rutas());
    }

    /**
     * Las RUTAS de la aplicacion, por nombre.
     *
     * @return array<string, Route>
     */
    private static function rutas(): array
    {
        $rutas = [];

        foreach (RouteFacade::getRoutes() as $ruta) {
            $nombre = $ruta->getName();

            if ($nombre === null) {
                continue;
            }

            $rutas[$nombre] = $ruta;
        }

        return $rutas;
    }

    /**
     * ¿La ruta de la entrada devuelve una PANTALLA?
     *
     * REGLA que fija este metodo: *una entrada del menu abre una pantalla*.
     * Y UNA PANTALLA es una pagina de Inertia (`Inertia\Response`): el
     * repositorio escribe las PAGAS en Inertia y las escrituras en JSON, y un
     * enlace del menu que abre un recurso JSON no lleva a ninguna parte (quien
     * pincha ve un volcado crudo).
     *
     * Y LO QUE NO SE JUZGA: una ruta sin controlador (un `closure`) o un
     * metodo sin tipo de retorno declarado. Distinguirlo alli seria adivinar,
     * y adivinar en un escaner es peor que no mirar.
     */
    private static function laRutaEsPantalla(string $nombre): bool
    {
        $ruta = self::rutas()[$nombre] ?? null;

        if ($ruta === null) {
            return true;
        }

        $accion = $ruta->getActionName();

        if (! is_string($accion) || ! str_contains($accion, '@')) {
            // Una ruta con un closure: no hay metodo que mirar.
            return true;
        }

        [$clase, $metodo] = explode('@', $accion, 2);

        if (! class_exists($clase) || ! method_exists($clase, $metodo)) {
            return true;
        }

        $tipo = (new ReflectionMethod($clase, $metodo))->getReturnType();

        if (! $tipo instanceof ReflectionNamedType) {
            return true;
        }

        return $tipo->getName() === InertiaResponse::class;
    }

    /**
     * ¿La ruta ACEPTA ese permiso?
     *
     * Y LO QUE MIRA es el middleware declarado en la ruta: el mismo que
     * exige el servidor. Una entrada con un permiso que su ruta no acepta es
     * un enlace que devuelve un 403 a quien lo ve.
     */
    private static function laRutaAcepta(string $nombre, string $permiso): bool
    {
        $ruta = self::rutas()[$nombre] ?? null;

        if ($ruta === null) {
            return false;
        }

        foreach ($ruta->middleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                continue;
            }

            $permisos = explode(',', substr($middleware, strlen('permission:')));

            if (in_array($permiso, array_map('trim', $permisos), true)) {
                return true;
            }
        }

        return false;
    }
}
