<?php

namespace App\Domain\Cutover;

use Illuminate\Database\Connection;

/**
 * La EXTRACCION de las cifras del legacy: las CUATRO familias de saldos de
 * apertura, tal y como las tiene el legacy.
 *
 * EL PROBLEMA que esta clase cierra: la guia del corte dice DE DONDE sale cada
 * cifra (guia §4.4), pero no hay con que sacarlas. Cada quien las sacaba a
 * mano, de una pantalla del legacy o de un `tinker`, y el dia del corte las
 * teclea. Una cifra copiada a mano es una cifra que nadie ha contrastado, y un
 * dia que depende de teclear cifras no es un dia MECANICO.
 *
 * LAS CUATRO FAMILIAS y DE DONDE SALE CADA UNA:
 *
 *  - `stock`: `product_to_store.quantity_in_stock`, con el codigo del producto
 *    (`products.p_code`);
 *  - `customer_balance`: `customer_to_store.balance` y `customer_to_store.due`,
 *    con el identificativo del cliente (`customers.customer_id`);
 *  - `supplier_balance`: `supplier_to_store.balance`, con el identificativo del
 *    proveedor (`suppliers.sup_id`);
 *  - `cash`: los cuatro contadores de `bank_account_to_store`, con el nombre de
 *    la cuenta (`bank_accounts.account_name`).
 *
 * Y LA ARITMETICA NO ESTA EN EL SQL, Y ESTO ES LO IMPORTANTE: las columnas
 * `balance` y `due` del cliente son `DECIMAL(25,4) UNSIGNED` en el legacy, y
 * en MySQL/MariaDB la resta de dos decimales SIN SIGNO que sale negativa se
 * recorta a CERO. Es decir: `due - balance` escrito en el SQL devuelve `0.0000`
 * para un cliente con 697 de credito (COMPROBADO contra el legacy de
 * demostracion, que corre MariaDB 10.4). Por eso aqui se traen las columnas
 * CRUDAS y la aritmetica la hace el DOMINIO, con `BigDecimal`: el signo del
 * v2 no puede depender de como el motor del legacy trate un `UNSIGNED`.
 *
 * Y LOS FILTROS son los del NEGOCIO, no los del legacy: un producto con stock
 * cero no tiene saldo que certificar, un cliente sin saldo ni deuda tampoco,
 * un proveedor sin saldo tampoco, y una cuenta bancaria SIEMPRE tiene saldo
 * (aunque valga cero: la cuenta existe, y su saldo se certifica).
 *
 * Y EL CODIGO QUE VIAJA es el de la ENTIDAD, no el id de la FILA: el cliente
 * `customer_id` 1 esta en la fila `c2s_id` 901 de `customer_to_store`, y lo
 * que viaja es el 1. Los ids de fila (`c2s_id`, `s2s_id`, `ba2s`, el `id` de
 * `product_to_store`) son del legacy y el v2 no los entiende.
 */
final class LegacyBalanceExtractor
{
    /**
     * Las CUATRO familias, con su consulta y las columnas que se traen.
     *
     * Y LAS CONSULTAS NO TIENEN ARITMETICA: por lo que dice el docblock de la
     * clase (el `UNSIGNED` del legacy recorta la resta a cero).
     *
     * Y `entity_code` es el ALIAS de la columna que trae el codigo de la
     * entidad: el codigo del producto (`p_code`), el identificativo del cliente
     * (`customer_id`), el del proveedor (`sup_id`) y el nombre de la cuenta
     * (`account_name`).
     *
     * @var array<string, array{sql: string, columna: string, columnas: list<string>}>
     */
    private const FAMILIAS = [
        'stock' => [
            'sql' => 'SELECT p.p_code AS entity_code, pts.quantity_in_stock AS quantity
                FROM product_to_store pts
                JOIN products p ON p.p_id = pts.product_id
                WHERE pts.store_id = ? AND pts.quantity_in_stock <> 0
                ORDER BY p.p_code',
            'columna' => 'p_code',
            'columnas' => ['quantity'],
        ],
        'customer_balance' => [
            'sql' => 'SELECT c.customer_id AS entity_code, c2s.balance, c2s.due
                FROM customer_to_store c2s
                JOIN customers c ON c.customer_id = c2s.customer_id
                WHERE c2s.store_id = ? AND (c2s.balance <> 0 OR c2s.due <> 0)
                ORDER BY c.customer_id',
            'columna' => 'customer_id',
            'columnas' => ['balance', 'due'],
        ],
        'supplier_balance' => [
            'sql' => 'SELECT s.sup_id AS entity_code, s2s.balance
                FROM supplier_to_store s2s
                JOIN suppliers s ON s.sup_id = s2s.sup_id
                WHERE s2s.store_id = ? AND s2s.balance <> 0
                ORDER BY s.sup_id',
            'columna' => 'sup_id',
            'columnas' => ['balance'],
        ],
        'cash' => [
            'sql' => 'SELECT b.account_name AS entity_code, b2s.deposit, b2s.withdraw,
                    b2s.transfer_from_other, b2s.transfer_to_other
                FROM bank_account_to_store b2s
                JOIN bank_accounts b ON b.id = b2s.account_id
                WHERE b2s.store_id = ?
                ORDER BY b.account_name',
            'columna' => 'account_name',
            'columnas' => ['deposit', 'withdraw', 'transfer_from_other', 'transfer_to_other'],
        ],
    ];

    public function __construct(private readonly Connection $connection) {}

    /**
     * Las CIFRAS de una tienda del legacy, por familia.
     *
     * @return array<string, list<array<string, string>>>
     */
    public function figures(int $storeId): array
    {
        $cifras = [];

        foreach (self::FAMILIAS as $familia => $consulta) {
            $filas = $this->connection->select($consulta['sql'], [$storeId]);

            $cifras[$familia] = array_map(
                fn (object $fila): array => $this->filaDe($familia, $fila),
                $filas,
            );
        }

        return $cifras;
    }

    /**
     * Una FILA de una familia: su codigo de entidad y sus columnas crudas.
     *
     * @return array<string, string>
     */
    private function filaDe(string $familia, object $fila): array
    {
        $consulta = self::FAMILIAS[$familia];

        $linea = ['entity_code' => (string) ($fila->entity_code ?? '')];

        foreach ($consulta['columnas'] as $columna) {
            $linea[$columna] = (string) ($fila->{$columna} ?? '0');
        }

        return $linea;
    }
}
