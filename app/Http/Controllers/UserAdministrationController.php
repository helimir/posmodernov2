<?php

namespace App\Http\Controllers;

use App\Domain\Stores\BusinessStores;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La ADMINISTRACION de las personas: quien es, que rol tiene y en que
 * tiendas opera.
 *
 * REGLA que fija esta clase: *el rol de una persona es DATO, y cambiarlo se
 * AUDITA*. La pantalla lista las personas con su rol y sus tiendas, la
 * escritura asigna el rol de una persona y deja la nota de quien lo hizo y
 * desde donde.
 *
 * Y LA ALTA DE UNA PERSONA (F3-71): *una persona se da de alta desde la
 * aplicacion, con su rol, con su ambito de tiendas y con sus credenciales*.
 * Las tres piezas son las que ya hay: el rol es `users.group_id`, el ambito es
 * el vinculo por tienda (`user_stores`) dentro de la frontera del rol
 * (`role_store_scopes`), y las credenciales son el usuario, el correo y la
 * clave.
 *
 * Y LA COMPROBACION ESTA EN EL SERVIDOR: el permiso de la ruta
 * (`user.read` para ver, `user.update` para cambiar el rol, `user.create` para
 * dar de alta) lo aplica el middleware, y el boton lo oculta con el MISMO
 * slug.
 *
 * EL GUARDA DE AUTOCIERRE: una persona no puede quitarse a si misma el rol
 * de superusuario. Sin ese rol no se puede volver a asignar (el permiso de
 * administrar usuarios es del superusuario), asi que quitarselo es dejar la
 * instalacion sin administracion.
 */
class UserAdministrationController extends Controller
{
    /**
     * La ACCION de la auditoria: el rol de una persona ha cambiado.
     */
    private const ACCION = 'user.role_assigned';

    /**
     * La ACCION de la auditoria: una persona se ha dado de alta.
     */
    private const ACCION_ALTA = 'user.created';

    /**
     * La ENTIDAD de la auditoria.
     */
    private const ENTIDAD = 'user';

    public function __construct(
        private readonly Connection $connection,
        private readonly AuditWriter $audit,
    ) {}

    /**
     * La PANTALLA de las personas.
     *
     * EL CONTRATO de los props es el de
     * `resources/js/pages/users/index.tsx`:
     *
     *  - `users`: lista de `{ id, name, email, role, stores }`. El rol es
     *    `{ id, name, slug }` o `null`, y las tiendas son
     *    `{ id, name, code_name }`.
     *  - `roles`: los roles del sistema, para el selector.
     *  - `stores`: las tiendas donde se puede dar de alta a una persona, para
     *    el selector del ambito.
     *
     * @return array<string, mixed>
     */
    public function index(Request $request): Response
    {
        return Inertia::render('users/index', [
            'users' => $this->usuarios(),
            'roles' => $this->roles(),
            'stores' => $this->tiendasDeAlta(),
        ]);
    }

    /**
     * DA DE ALTA a una persona: su nombre, su correo, su clave, su rol y su
     * ambito de tiendas (F3-71).
     *
     * Y LAS TRES PIEZAS DEL ALTA, Y SON LAS MISMAS QUE YA HAY: el rol es
     * `users.group_id`; el ambito es el vinculo por tienda (`user_stores`)
     * dentro de la FRONTIERA del rol (`role_store_scopes`); y las
     * credenciales son el usuario, el correo y la clave (con hash, nunca en
     * claro como en el legacy).
     *
     * Y EL ALTA ES DE TODO O DE NADA: la persona, su vinculo y la anotacion
     * se escriben juntas. Una persona sin vinculo no puede cobrar en ninguna
     * parte, y una sin anotar es un cambio que nadie puede defender.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $datos = $request->validate([
                'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'mobile' => ['nullable', 'string', 'max:20'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
                'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
                'stores' => ['required', 'array', 'min:1'],
                'stores.*' => ['integer', Rule::exists('stores', 'id')],
            ]);
        } catch (ValidationException $fallo) {
            // EL CONTRATO DE ERROR de la API es un 422 con su `errorMsg`, y el
            // motivo sale del CATALOGO: un texto escrito en el controlador es
            // un mensaje que nadie traduce y nadie revisa.
            return response()->json([
                'errorMsg' => $this->mensajeDeValidacion($fallo),
            ], 422);
        }

        $rol = Role::query()->find((int) $datos['role_id']);

        if ($rol === null) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('user.rol_no_existe', [
                    'role' => (int) $datos['role_id'],
                ]),
            ], 422);
        }

        $tiendas = $this->tiendasDeAlta();

        $ids = array_values(array_unique(array_map('intval', $datos['stores'])));

        $nombres = array_column($tiendas, 'name', 'id');

        // LA TIENDA DE DEMOSTRACION NO ES UNA TIENDA DEL NEGOCIO: el alta no
        // mete a nadie en una tienda de mentira. La regla es la de
        // `BusinessStores`, la misma que leen la puerta del arranque y el
        // selector del mostrador.
        foreach ($ids as $tiendaId) {
            if (! array_key_exists($tiendaId, $nombres)) {
                return response()->json([
                    'errorMsg' => app(TranslationCatalog::class)->trans('user.alta_tienda_no_disponible'),
                ], 422);
            }
        }

        // EL AMBITO DEL ROL es la FRONTIERA: una persona no puede operar donde
        // su rol no llega, y el alta no deja a nadie en esa situacion. Un
        // ambito VACIO significa "todas": es la regla del ambito.
        $ambito = $this->connection->table('role_store_scopes')
            ->where('role_id', (int) $rol->id)
            ->pluck('store_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        foreach ($ids as $tiendaId) {
            if ($ambito !== [] && ! in_array($tiendaId, $ambito, true)) {
                return response()->json([
                    'errorMsg' => app(TranslationCatalog::class)->trans('user.alta_tienda_fuera_del_ambito', [
                        'role' => (string) $rol->name,
                        'store' => (string) $nombres[$tiendaId],
                    ]),
                ], 422);
            }
        }

        $persona = $this->connection->transaction(function () use ($datos, $rol, $ids): User {
            $persona = User::query()->create([
                'username' => trim((string) $datos['username']),
                'name' => trim((string) $datos['name']),
                'email' => trim((string) $datos['email']),
                'mobile' => isset($datos['mobile']) ? trim((string) $datos['mobile']) : null,
                'password' => (string) $datos['password'],
                'group_id' => (int) $rol->id,
            ]);

            $orden = 0;

            foreach ($ids as $tiendaId) {
                $this->connection->table('user_stores')->insert([
                    'user_id' => $persona->id,
                    'store_id' => $tiendaId,
                    'status' => 'active',
                    'sort_order' => $orden,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $orden++;
            }

            return $persona;
        });

        $this->audit->recordFor(
            $request,
            self::ACCION_ALTA,
            self::ENTIDAD,
            (int) $persona->id,
            [
                'role_id' => (int) $rol->id,
                'role_slug' => (string) $rol->slug,
                'stores' => $ids,
            ],
        );

        return response()->json([
            'id' => (int) $persona->id,
            'username' => (string) $persona->username,
            'name' => (string) $persona->name,
            'email' => (string) $persona->email,
            'role' => [
                'id' => (int) $rol->id,
                'name' => (string) $rol->name,
                'slug' => (string) $rol->slug,
            ],
            'stores' => array_values(array_filter(
                $tiendas,
                static fn (array $tienda): bool => in_array((int) $tienda['id'], $ids, true),
            )),
        ], 201);
    }

    /**
     * El ROL de una persona: se asigna o se quita.
     *
     * Un rol `null` deja a la persona SIN rol, y una persona sin rol no puede
     * hacer nada: los permisos vienen del rol.
     */
    public function updateRole(Request $request, User $user): JsonResponse
    {
        $datos = $request->validate([
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')],
        ]);

        $roleId = $datos['role_id'] ?? null;

        $rol = $roleId === null
            ? null
            : Role::query()->find((int) $roleId);

        if ($roleId !== null && $rol === null) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('user.rol_no_existe', [
                    'role' => $roleId,
                ]),
            ], 422);
        }

        $anterior = $user->group_id === null ? null : (int) $user->group_id;

        // EL GUARDA DE AUTOCIERRE: nadie se quita su propio rol de
        // superusuario. Ese rol es el unico que puede administrar usuarios, y
        // sin el la instalacion se queda sin administracion.
        if ($anterior === $this->idDelSuperusuario()
            && (int) $request->user()?->id === (int) $user->id
            && ! $this->esSuperusuario($rol)) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('user.no_te_quitas_tu_superusuario'),
            ], 422);
        }

        $user->group_id = $roleId === null ? null : (int) $roleId;
        $user->save();

        $this->audit->recordFor(
            $request,
            self::ACCION,
            self::ENTIDAD,
            (int) $user->id,
            [
                'role_id' => $roleId === null ? null : (int) $roleId,
                'role_slug' => $rol?->slug,
                'previous_role_id' => $anterior,
            ],
        );

        return response()->json([
            'id' => (int) $user->id,
            'role' => $rol === null ? null : [
                'id' => (int) $rol->id,
                'name' => (string) $rol->name,
                'slug' => (string) $rol->slug,
            ],
        ]);
    }

    /**
     * LAS PERSONAS, con su rol y sus tiendas.
     *
     * @return list<array<string, mixed>>
     */
    private function usuarios(): array
    {
        $filas = $this->connection->table('users')
            ->leftJoin('roles', 'roles.id', '=', 'users.group_id')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get([
                'users.id as id',
                'users.name as name',
                'users.email as email',
                'users.group_id as group_id',
                'roles.name as role_name',
                'roles.slug as role_slug',
            ]);

        $tiendas = $this->tiendasPorUsuario();

        $usuarios = [];

        foreach ($filas as $fila) {
            $usuarios[] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
                'email' => (string) $fila->email,
                'role' => $fila->group_id === null ? null : [
                    'id' => (int) $fila->group_id,
                    'name' => (string) $fila->role_name,
                    'slug' => (string) $fila->role_slug,
                ],
                'stores' => $tiendas[(int) $fila->id] ?? [],
            ];
        }

        return $usuarios;
    }

    /**
     * Las TIENDAS de cada persona: las ACTIVO de su vinculo.
     *
     * @return array<int, list<array{id: int, name: string, code_name: string|null}>>
     */
    private function tiendasPorUsuario(): array
    {
        $filas = $this->connection->table('user_stores')
            ->join('stores', 'stores.id', '=', 'user_stores.store_id')
            ->where('user_stores.status', 'active')
            ->orderBy('stores.name')
            ->orderBy('stores.id')
            ->get([
                'user_stores.user_id as user_id',
                'stores.id as store_id',
                'stores.name as store_name',
                'stores.code_name as store_code_name',
            ]);

        $tiendas = [];

        foreach ($filas as $fila) {
            $tiendas[(int) $fila->user_id][] = [
                'id' => (int) $fila->store_id,
                'name' => (string) $fila->store_name,
                'code_name' => $fila->store_code_name,
            ];
        }

        return $tiendas;
    }

    /**
     * Los ROLES del sistema, para el selector.
     *
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function roles(): array
    {
        return Role::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Role $rol): array => [
                'id' => (int) $rol->id,
                'name' => (string) $rol->name,
                'slug' => (string) $rol->slug,
            ])
            ->all();
    }

    /**
     * El ID del rol superusuario, si existe.
     */
    private function idDelSuperusuario(): ?int
    {
        $id = Role::query()
            ->where('slug', (string) config('auth.superuser_role_slug'))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * ¿Es este rol el del superusuario?
     */
    private function esSuperusuario(?Role $rol): bool
    {
        if ($rol === null) {
            return false;
        }

        return (string) $rol->slug === (string) config('auth.superuser_role_slug');
    }

    /**
     * Las TIENDAS donde se puede dar de alta a una persona.
     *
     * Y LA REGLA ES LA DE `BusinessStores`: las tiendas DEL NEGOCIO, o la de
     * DEMOSTRACION cuando la instalacion no tiene ninguna del negocio. Una
     * persona no se da de alta en una tienda de mentira.
     *
     * @return list<array{id: int, name: string, code_name: string|null}>
     */
    private function tiendasDeAlta(): array
    {
        return (new BusinessStores($this->connection))->storesOfTheInstallation();
    }

    /**
     * El MOTIVO de un rechazo de validacion, en el COPY del catalogo.
     *
     * Y EL CORREO Y EL USUARIO SON LOS QUE MAS SE REPITEN: son las dos
     * unicidades de la persona, y el motivo tiene que nombrarlos.
     */
    private function mensajeDeValidacion(ValidationException $fallo): string
    {
        $campos = array_keys($fallo->errors());

        if (in_array('email', $campos, true) || in_array('username', $campos, true)) {
            return app(TranslationCatalog::class)->trans('user.alta_identidad_invalida');
        }

        return app(TranslationCatalog::class)->trans('user.alta_datos_invalidos');
    }
}
