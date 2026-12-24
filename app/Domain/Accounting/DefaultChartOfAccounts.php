<?php

namespace App\Domain\Accounting;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * El PLAN DE CUENTAS POR DEFECTO: el catalogo de cuentas del negocio y el
 * plan que cumple una TIENDA NUEVA.
 *
 * REGLA que fija esta clase: *el plan por defecto es DATO del dominio, y no
 * de un sembrador*. El catalogo (el codigo, el nombre y el tipo de cada
 * cuenta) y el plan (que rol cumple cada una en una tienda) son la DECISION
 * del negocio: se cambian en la fila, y son las mismas para todas sus
 * tiendas.
 *
 * Y POR QUE VIVE AQUI Y NO EN LA SEMBRADORA: la sembradora que siembra el
 * plan de la tienda de demostracion y el dominio que se lo da a una tienda
 * nueva necesitan el MISMO dato. Si viviera en la sembradora, el dominio
 * dependeria de `database/seeders/`: la dependencia al reves. Y con dos
 * copias, dos tiendas tendrian dos planes, y el cobro de una fallaria donde
 * el de la otra funciona.
 *
 * Y EL PLAN COMPLETO SON NUEVE ROLES: los cuatro del COBRO (la caja, la
 * cartera, los ingresos y el impuesto por pagar), el PASIVO (lo que la tienda
 * debe), el CAPITAL (la contrapartida del saldo de partida), el INVENTARIO
 * (donde se asienta el stock), el PASIVO DE LAS TARJETAS DE REGALO y la
 * MERCADERIA EN TRANSITO. Los tres ultimos son OPCIONALES para cobrar: una
 * tienda sin ellos cobra igual, y lo que no puede es asentar lo que falta.
 *
 * Y LA ASIGNACION ES DE LA TIENDA: el vinculo es por tienda, y una tienda
 * nueva no hereda el plan de otra.
 */
final readonly class DefaultChartOfAccounts
{
    /**
     * El CATALOGO de cuentas: codigo, nombre y tipo contable.
     *
     * Y LOS CODIGOS Y LOS NOMBRES SON DATOS: el negocio los cambia en la
     * fila, y el plan sigue siendo el mismo.
     *
     * @var list<array{code: string, name: string, type: string}>
     */
    private const CUENTAS = [
        ['code' => '1100000', 'name' => 'Efectivo y caja', 'type' => 'asset'],
        ['code' => '1110000', 'name' => 'Banco', 'type' => 'asset'],
        ['code' => '1200000', 'name' => 'Cuentas por cobrar a clientes', 'type' => 'asset'],
        ['code' => '1300000', 'name' => 'Inventario de mercaderia', 'type' => 'asset'],
        ['code' => '1310000', 'name' => 'Inventario de mercaderia en transito', 'type' => 'asset'],
        ['code' => '1400000', 'name' => 'Cuentas por cobrar a proveedores', 'type' => 'asset'],
        ['code' => '2100000', 'name' => 'Cuentas por pagar y creditos a favor de clientes', 'type' => 'liability'],
        ['code' => '2110000', 'name' => 'Impuesto por pagar', 'type' => 'liability'],
        ['code' => '2120000', 'name' => 'Pasivo de las tarjetas de regalo', 'type' => 'liability'],
        ['code' => '3100000', 'name' => 'Capital social', 'type' => 'equity'],
        ['code' => '4010000', 'name' => 'Ventas', 'type' => 'income'],
        ['code' => '4020000', 'name' => 'Otros ingresos', 'type' => 'income'],
        ['code' => '5010000', 'name' => 'Costo de ventas', 'type' => 'expense'],
        ['code' => '5110000', 'name' => 'Gastos de administracion', 'type' => 'expense'],
        ['code' => '5120000', 'name' => 'Gastos de promocion y marketing', 'type' => 'expense'],
    ];

    /**
     * El PLAN por defecto: rol => codigo de cuenta.
     *
     * Y EL ORDIN es el del plan: los cuatro del cobro, y despues los que la
     * tienda puede dejar de cumplir.
     *
     * @var array<string, string>
     */
    private const PLAN = [
        'cash' => '1100000',
        'receivable' => '1200000',
        'revenue' => '4010000',
        'tax_payable' => '2110000',
        // El PASIVO: lo que la tienda debe. Es UN rol para las dos cosas (el
        // credito a favor del cliente y las deudas a proveedores), porque las
        // cuentas concretas son DATOS.
        'liability' => '2100000',
        // El CAPITAL: la contrapartida del saldo de partida de la caja.
        'equity' => '3100000',
        // El INVENTARIO: donde se asienta el stock de la tienda.
        'inventory' => '1300000',
        // El PASIVO DE LAS TARJETAS DE REGALO: el dinero que la tienda tiene
        // en la gaveta y que no es suyo hasta que la tarjeta se gaste.
        'gift_card_liability' => '2120000',
        // La MERCADERIA EN TRANSITO: el stock que viaja y que no esta en
        // ninguna capa.
        'inventory_in_transit' => '1310000',
    ];

    public function __construct(private Connection $connection) {}

    /**
     * El CATALOGO de cuentas del negocio.
     *
     * @return list<array{code: string, name: string, type: string}>
     */
    public static function catalogue(): array
    {
        return self::CUENTAS;
    }

    /**
     * El PLAN por defecto: que rol cumple cada cuenta.
     *
     * @return array<string, string>
     */
    public static function plan(): array
    {
        return self::PLAN;
    }

    /**
     * LE DA a una tienda el plan por defecto.
     *
     * EL CATALOGO se escribe POR SU CODIGO (su clave natural): el nombre y el
     * tipo se actualizan, y la fila no se duplica.
     *
     * Y LOS VINCULOS DE LOS ROLES DEL PLAN SE RECHAZEN: el rol es UNO por
     * tienda, y su cuenta puede cambiar entre dos altas. Los roles que no
     * son de este plan no se tocan.
     */
    public function assignTo(int $storeId): void
    {
        $ahora = now();

        $this->escribeElCatalogo($ahora);
        $this->escribeElPlan($storeId, $ahora);
    }

    /**
     * El CATALOGO de cuentas, escrito por su codigo.
     *
     * @param  Carbon  $ahora
     */
    private function escribeElCatalogo($ahora): void
    {
        $filas = [];

        foreach (self::CUENTAS as $cuenta) {
            $filas[] = $cuenta + [
                'is_active' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        $this->connection->table('accounts')->upsert(
            $filas,
            ['code'],
            ['name', 'type', 'is_active', 'updated_at']
        );
    }

    /**
     * El PLAN de una tienda: cada rol con su cuenta.
     *
     * @param  Carbon  $ahora
     */
    private function escribeElPlan(int $storeId, $ahora): void
    {
        $this->connection->table('store_accounts')
            ->where('store_id', $storeId)
            ->whereIn('role', array_keys(self::PLAN))
            ->delete();

        foreach (self::PLAN as $rol => $codigo) {
            $cuenta = (int) $this->connection->table('accounts')->where('code', $codigo)->value('id');

            $this->connection->table('store_accounts')->insert([
                'account_id' => $cuenta,
                'store_id' => $storeId,
                'role' => $rol,
                'status' => 'active',
                'sort_order' => 0,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }
}
