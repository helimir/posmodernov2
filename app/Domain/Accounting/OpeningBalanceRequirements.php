<?php

namespace App\Domain\Accounting;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

/**
 * Los REQUISITOS de los saldos de apertura: que pares (tienda, entidad)
 * exigen un saldo de apertura CERTIFICADO, y de que familia.
 *
 * ESTA ES LA VERDAD UNICA del requisito, y la comparten los dos comandos que
 * la usan: el que BLOQUEA el arranque operativo (`ops:check-opening-balances`)
 * y el CHECKLIST del corte con el legacy (`ops:opening-balances-checklist`).
 *
 * POR QUE UNA VERDAD UNICA: los dos comandos tienen que DECIR LO MISMO. Si el
 * checklist dijera una cosa y el arranque otra, el dia del corte seria una
 * discusion —uno de los dos diria que falta algo que el otro dio por bueno— y
 * la unica manera de que el corte sea MECANICO es que las dos preguntas
 * tengan la misma respuesta.
 *
 * Y POR QUE NO ES "LA TABLA": los requisitos son lo que el NEGOCIO tiene
 * (stock, una deuda, una cuenta de caja), y eso NO se deduce de las filas de
 * `opening_balances`: un saldo que todavia no se ha cargado no aparece en
 * ninguna parte. La tabla guarda el saldo que se certifica; esta clase guarda
 * lo que HAY que certificar.
 */
final class OpeningBalanceRequirements
{
    /**
     * Las CUATRO familias de saldo de apertura, en el orden en que se
     * presentan.
     *
     * `kind` es el valor del enum de `opening_balances.kind`: no se inventa
     * ninguno nuevo, porque la tabla ya los tiene.
     *
     * @var array<string, array{columna: string, entity_type: string, entidad: string, etiqueta: string}>
     */
    private const FAMILIAS = [
        'stock' => [
            'columna' => 'product_id',
            'entity_type' => 'product',
            'entidad' => 'Producto',
            'etiqueta' => 'saldo de stock',
        ],
        'customer_balance' => [
            'columna' => 'customer_id',
            'entity_type' => 'customer',
            'entidad' => 'Cliente',
            'etiqueta' => 'saldo de cliente',
        ],
        'supplier_balance' => [
            'columna' => 'supplier_id',
            'entity_type' => 'supplier',
            'entidad' => 'Proveedor',
            'etiqueta' => 'saldo de proveedor',
        ],
        'cash' => [
            'columna' => 'bank_account_id',
            'entity_type' => 'bank_account',
            'entidad' => 'Cuenta bancaria',
            'etiqueta' => 'saldo de caja',
        ],
    ];

    public function __construct(private readonly Connection $connection) {}

    /**
     * Las familias de saldo, en su orden.
     *
     * @return array<string, array{columna: string, entity_type: string, entidad: string, etiqueta: string}>
     */
    public static function familias(): array
    {
        return self::FAMILIAS;
    }

    /**
     * La columna que identifica la entidad de una familia.
     *
     * @throws InvalidArgumentException Cuando la familia no es una de las
     *                                  cuatro: un `kind` desconocido seria un
     *                                  saldo que nadie sabe donde esta.
     */
    public static function columnaDe(string $kind): string
    {
        if (! isset(self::FAMILIAS[$kind])) {
            throw new InvalidArgumentException(
                "The opening balance kind '{$kind}' is not one of the four families."
            );
        }

        return self::FAMILIAS[$kind]['columna'];
    }

    /**
     * Los requisitos de una tienda: los de las CUATRO familias.
     *
     * El stock se mira en `product_stores.quantity_in_stock` (el cache que ve
     * la caja), el saldo y la deuda del cliente en `customer_stores`, los del
     * proveedor en `supplier_stores`, y la caja en las filas de
     * `bank_account_stores`: una cuenta bancaria en una tienda es un saldo de
     * caja por cuenta y tienda, aunque valga cero.
     *
     * @return array<int, array{kind: string, columna: string, entity_type: string, entidad: string, etiqueta: string, id: int, nombre: string}>
     */
    public function forStore(int $storeId): array
    {
        return array_merge(
            $this->requisitosDe(
                'stock',
                $this->connection->table('product_stores')
                    ->join('products', 'products.id', '=', 'product_stores.product_id')
                    ->where('product_stores.store_id', $storeId)
                    ->where('product_stores.quantity_in_stock', '<>', 0)
                    ->orderBy('product_stores.product_id')
                    ->select(['product_stores.product_id as entity_id', 'products.name as entity_name'])
            ),
            $this->requisitosDe(
                'customer_balance',
                $this->connection->table('customer_stores')
                    ->join('customers', 'customers.id', '=', 'customer_stores.customer_id')
                    ->where('customer_stores.store_id', $storeId)
                    ->where(function (Builder $consulta): void {
                        $consulta->where('customer_stores.balance', '<>', 0)
                            ->orWhere('customer_stores.due', '<>', 0);
                    })
                    ->orderBy('customer_stores.customer_id')
                    ->select(['customer_stores.customer_id as entity_id', 'customers.name as entity_name'])
            ),
            $this->requisitosDe(
                'supplier_balance',
                $this->connection->table('supplier_stores')
                    ->join('suppliers', 'suppliers.id', '=', 'supplier_stores.supplier_id')
                    ->where('supplier_stores.store_id', $storeId)
                    ->where(function (Builder $consulta): void {
                        $consulta->where('supplier_stores.balance', '<>', 0)
                            ->orWhere('supplier_stores.due', '<>', 0);
                    })
                    ->orderBy('supplier_stores.supplier_id')
                    ->select(['supplier_stores.supplier_id as entity_id', 'suppliers.name as entity_name'])
            ),
            $this->requisitosDe(
                'cash',
                $this->connection->table('bank_account_stores')
                    ->join('bank_accounts', 'bank_accounts.id', '=', 'bank_account_stores.bank_account_id')
                    ->where('bank_account_stores.store_id', $storeId)
                    ->orderBy('bank_account_stores.bank_account_id')
                    ->select(['bank_account_stores.bank_account_id as entity_id', 'bank_accounts.name as entity_name'])
            ),
        );
    }

    /**
     * Los requisitos de una familia, con la entidad que los nombra.
     *
     * @param  Builder  $consulta  Los pares que exigen certificacion.
     * @return array<int, array{kind: string, columna: string, entity_type: string, entidad: string, etiqueta: string, id: int, nombre: string}>
     */
    private function requisitosDe(string $kind, Builder $consulta): array
    {
        $familia = self::FAMILIAS[$kind];
        $requisitos = [];

        foreach ($consulta->get() as $fila) {
            $requisitos[] = [
                'kind' => $kind,
                'columna' => $familia['columna'],
                'entity_type' => $familia['entity_type'],
                'entidad' => $familia['entidad'],
                'etiqueta' => $familia['etiqueta'],
                'id' => (int) $fila->entity_id,
                'nombre' => (string) $fila->entity_name,
            ];
        }

        return $requisitos;
    }
}
