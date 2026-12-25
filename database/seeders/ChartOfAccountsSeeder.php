<?php

namespace Database\Seeders;

use App\Domain\Accounting\DefaultChartOfAccounts;
use App\Domain\Stores\BusinessStores;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * El PLAN DE CUENTAS de DEMOSTRACION: el catalogo de cuentas y su asignacion
 * a la tienda de demostracion.
 *
 * Un plan de cuentas es un DATO del negocio, no una configuracion del
 * despliegue: el negocio decide que cuenta es su caja, cual su cartera y cual
 * su ingreso, y esa decision cambia con el tiempo y es distinta en cada
 * tienda. Por eso el plan vive en la base de datos (`accounts` y
 * `store_accounts`) y no en un fichero de configuracion.
 *
 * Y LO QUE TRAE: el CATALOGO de cuentas (las cuatro que el sistema usa para
 * cobrar, con su codigo, su nombre y su TIPO contable, y algunas mas para que
 * el plan sea util de verdad) y la ASIGNACION a la tienda de demostracion
 * (cada rol con su cuenta).
 *
 * Y EL CATALOGO Y EL PLAN VIVEN EN EL DOMINIO (`DefaultChartOfAccounts`), y
 * no aqui: la tienda NUEVA que se da de alta desde la aplicacion recibe el
 * MISMO plan, y si cada uno tuviera su copia, dos tiendas tendrian dos
 * planes y el cobro de una fallaria donde el de la otra funciona.
 *
 * Y NO HAY PLAN POR DEFECTO PARA LAS DEMAS TIENDAS: si a una tienda le falta
 * un rol DEL COBRO, el cobro falla con un mensaje util. Esta tienda es la
 * unica que tiene plan sembrado, y lo tiene COMPLETO: los cinco roles del
 * plan, con el pasivo incluido, y ademas los tres roles OPCIONALES (el
 * capital, el inventario y la mercaderia en transito).
 *
 * Es IDEMPOTENTE: las cuentas se escriben con `upsert` por su codigo (su
 * clave natural), y los vinculos se resuelven por `(store_id, role)`, que es
 * la clave natural del plan. Sembrar dos veces no duplica ni una cuenta ni un
 * vinculo.
 */
class ChartOfAccountsSeeder extends Seeder
{
    /**
     * La clave natural de la tienda de demostracion.
     *
     * Y LA DEFINE `BusinessStores`, que es donde vive la regla que dice que
     * esta tienda NO es una tienda del negocio.
     */
    private const CODE_NAME = BusinessStores::DEMO_CODE_NAME;

    /**
     * Siembra el catalogo de cuentas y el plan de la tienda de demostracion.
     */
    public function run(): void
    {
        $tienda = $this->tienda();

        (new DefaultChartOfAccounts(DB::connection()))->assignTo($tienda);
    }

    /**
     * La TIENDA de demostracion, que es la unica con plan sembrado.
     */
    private function tienda(): int
    {
        $tienda = DB::table('stores')->where('code_name', self::CODE_NAME)->value('id');

        if ($tienda === null) {
            throw new RuntimeException(
                'No hay tienda de demostracion (code_name '.self::CODE_NAME.'): '
                .'el plan de cuentas se siembra DESPUES de la tienda.'
            );
        }

        return (int) $tienda;
    }
}
