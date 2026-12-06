<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use App\Support\Pos\PosContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;
use RuntimeException;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $usuario = $request->user();

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $usuario,
                // Los PERMISOS del usuario: la lista de sus slugs.
                //
                // REGLA que fija esta clase: *la UI oculta un boton con el
                // MISMO slug que protege la ruta*. Para eso la pantalla
                // necesita la lista, y la lista sale del MISMO catalogo que
                // aplica el middleware: no hay una segunda verdad.
                'permissions' => $usuario === null ? [] : $usuario->permissions(),
                'role' => $usuario === null ? null : [
                    'id' => $usuario->role === null ? null : (int) $usuario->role->id,
                    'name' => $usuario->role === null ? null : (string) $usuario->role->name,
                    'slug' => $usuario->role === null ? null : (string) $usuario->role->slug,
                ],
                'is_superuser' => $usuario !== null && $usuario->isSuperuser(),
            ],
            // LA TIENDA ACTIVA y las tiendas donde el usuario puede operar.
            //
            // REGLA que fija esta clase: *el SELECTOR de tienda vive en los
            // datos COMPARTIDOS*, y no en una pantalla. La tienda activa es
            // de la sesion, asi que cualquier pagina que se sirva tiene que
            // saber cual es: si el selector solo viviera en la pagina de
            // ajustes, el cajero que esta en la caja no tendria donde
            // cambiar de tienda, que es justo donde hace falta.
            'active_store' => $usuario === null ? null : $this->activeStore($usuario),
            // EL IDIOMA ACTIVO. Y NADA MAS.
            //
            // REGLA que fija esta clase: *por el cable viaja UN idioma, el
            // activo*. Y SIN COPY: el copy viaja por areas, en recursos
            // aparte que el navegador pide una vez y reutiliza (F3-25), y el
            // `common` tambien es un area mas desde la F3-32. La prop
            // compartida lleva el idioma, que es lo que dice que area hay que
            // pedir.
            'i18n' => $this->i18n($usuario),
            // Los IDIOMAS que se pueden elegir: el catalogo de la tabla
            // `languages`. NO son las traducciones: son los nombres de los
            // idiomas, y sin ellos el selector de idioma no tendria nada que
            // ofrecer.
            'languages' => $this->languages(),
        ]);
    }

    /**
     * El IDIOMA ACTIVO. Y NADA MAS.
     *
     * REGLA que fija este metodo: *la prop compartida NO lleva copy*. Ni el
     * `common` ni ninguna otra area: el copy viaja por areas, en recursos
     * aparte que el navegador pide una vez y reutiliza (F3-25), y desde la
     * F3-32 el `common` tambien es un area mas.
     *
     * Y POR QUE: la prop compartida se escribe DENTRO del HTML, y cada
     * comilla del JSON son seis bytes en el HTML. El `common` son 243 claves
     * (7 720 bytes de JSON) que se pagaban en CADA pagina, mas o menos, sin
     * que la pantalla los usara. Medido: la pagina del mostrador pagaba 2 465
     * bytes con gzip por el copy, y ahora son cero.
     *
     * Y LO QUE QUEDA en la prop es el IDIOMA: es lo que dice que area hay que
     * pedir (el idioma va en la URL del recurso, porque la cache del
     * navegador es por idioma).
     *
     * @return array{locale: string}
     */
    private function i18n(?User $usuario): array
    {
        $catalogo = app(TranslationCatalog::class);

        return [
            'locale' => $catalogo->locale($usuario),
        ];
    }

    /**
     * Los IDIOMAS que se pueden elegir.
     *
     * @return list<array{slug: string, name: string}>
     */
    private function languages(): array
    {
        return app(TranslationCatalog::class)->availableLocales();
    }

    /**
     * La TIENDA ACTIVA y las tiendas donde el usuario puede operar.
     *
     * Y ES `null` CUANDO NO HAY TIENDA ACTIVA: una aplicacion sin tienda no
     * tiene donde cobrar, y la pantalla lo dice. Un prop vacio seria una
     * tienda que no existe.
     *
     * Y LA LISTA DE TIENDAS SOLO VA PARA QUIEN PUEDE ELEGIR: el selector es
     * una escritura con su permiso (`store.select`), y ofrecer un selector a
     * quien no puede usarlo es ofrecer un boton que va a fallar.
     *
     * @return array{id: int, name: string, code_name: string|null, stores: list<array{id: int, name: string, code_name: string|null}>}|null
     */
    private function activeStore(User $usuario): ?array
    {
        $contexto = new PosContext(DB::connection(), (int) $usuario->id);

        try {
            $tienda = $contexto->store();
        } catch (RuntimeException) {
            // Sin tienda activa no hay selector: no hay donde cambiar.
            return null;
        }

        return [
            'id' => (int) $tienda->id,
            'name' => (string) $tienda->name,
            'code_name' => $tienda->code_name,
            'stores' => $usuario->can('store.select') ? $contexto->permittedStores() : [],
        ];
    }
}
