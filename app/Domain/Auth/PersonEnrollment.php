<?php

namespace App\Domain\Auth;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Stores\BusinessStores;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Connection;

/**
 * El ALTA de una PERSONA: lo que una persona es cuando nace.
 *
 * REGLA que fija esta clase: *una persona se instala CON SU ROL, CON SU AMBITO
 * DE TIENDAS y CON SUS CREDENCIALES, o no se instala*. Una persona sin rol no
 * puede hacer nada (los permisos vienen del rol) y una persona sin ambito no
 * puede cobrar en ninguna parte: instalar a alguien sin las tres piezas es
 * instalar a alguien que no puede operar.
 *
 * Y LAS REGLAS DEL ALTA SON DEL DOMINIO, y no de la puerta que las pide: las
 * lee esta clase, y las dos puertas que instalan a una persona (la del
 * administrador y la que aprueba una solicitud) las leen aqui. Una segunda
 * copia de la regla es una regla que se queda atras.
 *
 * Y LAS TRES REGLAS:
 *
 *  - el ROL tiene que EXISTIR: sin rol, la persona no puede hacer nada;
 *  - las TIENDAS tienen que ser del NEGOCIO: la tienda de demostracion no es
 *    una tienda del negocio (la regla es la de `BusinessStores`, la misma que
 *    leen la puerta del arranque y el selector del mostrador);
 *  - y las TIENDAS tienen que estar dentro del AMBITO DEL ROL: el ambito del
 *    rol es la FRONTIERA, y nadie se instala donde su rol no llega. Un ambito
 *    VACIO significa "todas": es la regla del ambito.
 *
 * Y LA CONTRASENA LA PONE EL ADMINISTRADOR: la solicitud de alta solo guarda
 * un nombre y un correo, y la tabla no tiene columna de contrasena. La clave
 * que llega aqui se guarda CON HASH (nunca en claro, como en el legacy).
 */
final readonly class PersonEnrollment
{
    public function __construct(private Connection $connection) {}

    /**
     * INSTALA a una persona y devuelve su identificador.
     *
     * Y LA INSTALACION ES DE TODO O DE NADA: la persona, su vinculo por
     * tienda y su ambito se escriben juntos, y la transaccion la abre esta
     * clase (una persona sin vinculo no puede cobrar en ninguna parte, y una
     * persona a medias es un cambio que nadie puede defender).
     *
     * @param  list<int>  $storeIds  El ambito de tiendas con el que se
     *                               instala a la persona.
     *
     * @throws DomainException Cuando el rol no existe, cuando una tienda no es
     *                         del negocio, o cuando una tienda queda fuera del
     *                         ambito del rol.
     */
    public function enroll(
        string $username,
        string $name,
        string $email,
        ?string $mobile,
        string $password,
        int $roleId,
        array $storeIds,
    ): int {
        $rol = $this->rol($roleId);

        $tiendas = $this->tiendasDelNegocio();

        $ids = $this->tiendasElegidas($storeIds, $tiendas);

        $this->exigeAlcance($rol, $ids, $tiendas);

        return $this->connection->transaction(function () use ($username, $name, $email, $mobile, $password, $rol, $ids): int {
            $persona = User::query()->create([
                'username' => trim($username),
                'name' => trim($name),
                'email' => trim($email),
                'mobile' => $mobile === null ? null : trim($mobile),
                'password' => $password,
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

            return (int) $persona->id;
        });
    }

    /**
     * El ROL de la persona: tiene que EXISTIR.
     *
     * Y SIN ROL no hay persona: los permisos vienen del rol, y una persona sin
     * rol no puede hacer nada.
     *
     * @throws DomainException Cuando el rol no existe.
     */
    private function rol(int $roleId): Role
    {
        $rol = Role::query()->find($roleId);

        if ($rol === null) {
            throw new DomainException(DomainErrorCode::PERSONAS_ROL_NO_EXISTE, ['role' => $roleId]);
        }

        return $rol;
    }

    /**
     * Las TIENDAS DEL NEGOCIO: las que cuentan, y las que no.
     *
     * Y LA REGLA es la de `BusinessStores`: la tienda de DEMOSTRACION no es
     * una tienda del negocio, y una persona no se da de alta en una tienda de
     * mentira.
     *
     * @return array<int, string> El nombre de cada tienda, por su id.
     */
    private function tiendasDelNegocio(): array
    {
        $tiendas = (new BusinessStores($this->connection))->storesOfTheInstallation();

        return array_column($tiendas, 'name', 'id');
    }

    /**
     * Las TIENDAS ELEGIDAS: las que son del negocio, y solo esas.
     *
     * @param  list<int>  $storeIds
     * @param  array<int, string>  $tiendas
     * @return list<int>
     *
     * @throws DomainException Cuando una tienda no es del negocio.
     */
    private function tiendasElegidas(array $storeIds, array $tiendas): array
    {
        $ids = array_values(array_unique(array_map('intval', $storeIds)));

        foreach ($ids as $tiendaId) {
            if (! array_key_exists($tiendaId, $tiendas)) {
                throw new DomainException(DomainErrorCode::PERSONAS_TIENDA_NO_DISPONIBLE, ['store' => $tiendaId]);
            }
        }

        return $ids;
    }

    /**
     * EL AMBITO DEL ROL es la FRONTIERA: nadie se instala donde su rol no
     * llega.
     *
     * Y UN AMBITO VACIO significa "todas": es la regla del ambito, y por eso
     * un rol sin ambito declarado alcanza cualquier tienda del negocio.
     *
     * @param  list<int>  $ids
     * @param  array<int, string>  $tiendas
     *
     * @throws DomainException Cuando una tienda queda fuera del ambito.
     */
    private function exigeAlcance(Role $rol, array $ids, array $tiendas): void
    {
        $ambito = $this->connection->table('role_store_scopes')
            ->where('role_id', (int) $rol->id)
            ->pluck('store_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($ambito === []) {
            return;
        }

        foreach ($ids as $tiendaId) {
            if (in_array($tiendaId, $ambito, true)) {
                continue;
            }

            throw new DomainException(DomainErrorCode::PERSONAS_TIENDA_FUERA_DEL_AMBITO, [
                'role' => (string) $rol->name,
                'store' => (string) ($tiendas[$tiendaId] ?? $tiendaId),
            ]);
        }
    }
}
