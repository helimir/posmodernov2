<?php

namespace App\Domain\Accounting;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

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
 * EL REQUISITO ES LA UNION DE DOS COSAS, y son dos porque son dos hechos:
 *
 *  1. lo que el NEGOCIO tiene (stock, una deuda, una cuenta de caja): sale
 *     del estado operativo de la tienda;
 *  2. lo que esta CARGADO en `opening_balances`: un saldo cargado que no
 *     este firmado es un saldo que HAY que firmar.
 *
 * POR QUE LA UNION: sin el segundo punto, un v2 recien desplegado (que no
 * tiene ni stock ni deudas porque arranca en cero) no tendria NINGUN
 * requisito de stock ni de cliente, y el corte pasaria sin que nadie
 * hubiera mirado un solo saldo. Y sin el primer punto, un cliente que no
 * carga nada pasaria el corte con la caja sin firmar.
 *
 * Y LA METADATA DE LAS FAMILIAS (la tabla del catalogo, la columna del
 * codigo de negocio y la tabla puente de la tienda) vive AQUI, y no en cada
 * comando: el codigo con el que se identifica una entidad depende de la
 * familia, y dos copias de esa regla son un bug esperando a ocurrir.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: la familia se DECLARA en el
 * codigo y se comprueba desde la consola: un `kind` desconocido no lo ve
 * ninguna pantalla.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases diagnostico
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
     * @var array<string, array{columna: string, tabla: string, codigo: string, puente: string, clave: string, entity_type: string, entidad: string, etiqueta: string}>
     */
    private const FAMILIAS = [
        'stock' => [
            'columna' => 'product_id',
            'tabla' => 'products',
            'codigo' => 'code',
            'puente' => 'product_stores',
            'clave' => 'product_id',
            'entity_type' => 'product',
            'entidad' => 'Producto',
            'etiqueta' => 'saldo de stock',
        ],
        'customer_balance' => [
            'columna' => 'customer_id',
            'tabla' => 'customers',
            'codigo' => 'tax_id',
            'puente' => 'customer_stores',
            'clave' => 'customer_id',
            'entity_type' => 'customer',
            'entidad' => 'Cliente',
            'etiqueta' => 'saldo de cliente',
        ],
        'supplier_balance' => [
            'columna' => 'supplier_id',
            'tabla' => 'suppliers',
            'codigo' => 'tax_id',
            'puente' => 'supplier_stores',
            'clave' => 'supplier_id',
            'entity_type' => 'supplier',
            'entidad' => 'Proveedor',
            'etiqueta' => 'saldo de proveedor',
        ],
        'cash' => [
            'columna' => 'bank_account_id',
            'tabla' => 'bank_accounts',
            'codigo' => 'name',
            'puente' => 'bank_account_stores',
            'clave' => 'bank_account_id',
            'entity_type' => 'bank_account',
            'entidad' => 'Cuenta bancaria',
            'etiqueta' => 'saldo de caja',
        ],
    ];

    public function __construct(private readonly Connection $connection) {}

    /**
     * Las familias de saldo, con su metadata, en su orden.
     *
     * @return array<string, array{columna: string, tabla: string, codigo: string, puente: string, clave: string, entity_type: string, entidad: string, etiqueta: string}>
     */
    public static function familias(): array
    {
        return self::FAMILIAS;
    }

    /**
     * La columna que identifica la entidad de una familia.
     *
     * @throws DomainException Cuando la familia no es una de las
     *                         cuatro: un `kind` desconocido seria un
     *                         saldo que nadie sabe donde esta.
     */
    public static function columnaDe(string $kind): string
    {
        if (! isset(self::FAMILIAS[$kind])) {
            throw new DomainException(DomainErrorCode::ACCOUNTING_DIAGNOSTICO_FAMILIA_DE_APERTURA_DESCONOCIDA, [
                'detail' => "The opening balance kind '{$kind}' is not one of the four families.",
            ]);
        }

        return self::FAMILIAS[$kind]['columna'];
    }

    /**
     * Los requisitos de una tienda: los de las CUATRO familias.
     *
     * @return array<int, array{kind: string, columna: string, entity_type: string, entidad: string, etiqueta: string, id: int, nombre: string}>
     */
    public function forStore(int $storeId): array
    {
        $requisitos = [];

        foreach (self::FAMILIAS as $kind => $familia) {
            $deEsta = [];

            foreach (array_merge(
                $this->requisitosDe($kind, $this->consultaOperativa($kind, $storeId)),
                $this->requisitosDe($kind, $this->consultaCargada($kind, $storeId)),
            ) as $requisito) {
                // La UNION sin duplicar: una entidad puede estar en las dos
                // listas (el negocio la tiene Y su saldo ya esta cargado).
                $deEsta[$requisito['id']] = $requisito;
            }

            ksort($deEsta);

            foreach ($deEsta as $requisito) {
                $requisitos[] = $requisito;
            }
        }

        return $requisitos;
    }

    /**
     * Lo que el NEGOCIO tiene: el stock, las deudas y las cuentas de caja de
     * la tienda.
     *
     * El stock se mira en `product_stores.quantity_in_stock` (el cache que ve
     * la caja), el saldo y la deuda del cliente en `customer_stores`, los del
     * proveedor en `supplier_stores`, y la caja en las filas de
     * `bank_account_stores`: una cuenta bancaria en una tienda es un saldo de
     * caja por cuenta y tienda, aunque valga cero.
     */
    private function consultaOperativa(string $kind, int $storeId): Builder
    {
        $familia = self::FAMILIAS[$kind];

        return match ($kind) {
            'stock' => $this->connection->table('product_stores')
                ->join('products', 'products.id', '=', 'product_stores.product_id')
                ->where('product_stores.store_id', $storeId)
                ->where('product_stores.quantity_in_stock', '<>', 0)
                ->orderBy('product_stores.product_id')
                ->select(['product_stores.product_id as entity_id', 'products.name as entity_name']),
            'customer_balance' => $this->connection->table('customer_stores')
                ->join('customers', 'customers.id', '=', 'customer_stores.customer_id')
                ->where('customer_stores.store_id', $storeId)
                ->where(function (Builder $consulta): void {
                    $consulta->where('customer_stores.balance', '<>', 0)
                        ->orWhere('customer_stores.due', '<>', 0);
                })
                ->orderBy('customer_stores.customer_id')
                ->select(['customer_stores.customer_id as entity_id', 'customers.name as entity_name']),
            'supplier_balance' => $this->connection->table('supplier_stores')
                ->join('suppliers', 'suppliers.id', '=', 'supplier_stores.supplier_id')
                ->where('supplier_stores.store_id', $storeId)
                ->where(function (Builder $consulta): void {
                    $consulta->where('supplier_stores.balance', '<>', 0)
                        ->orWhere('supplier_stores.due', '<>', 0);
                })
                ->orderBy('supplier_stores.supplier_id')
                ->select(['supplier_stores.supplier_id as entity_id', 'suppliers.name as entity_name']),
            'cash' => $this->connection->table('bank_account_stores')
                ->join('bank_accounts', 'bank_accounts.id', '=', 'bank_account_stores.bank_account_id')
                ->where('bank_account_stores.store_id', $storeId)
                ->orderBy('bank_account_stores.bank_account_id')
                ->select(['bank_account_stores.bank_account_id as entity_id', 'bank_accounts.name as entity_name']),
        };
    }

    /**
     * Lo que esta CARGADO en `opening_balances`: un saldo cargado y sin
     * firmar es un saldo que HAY que firmar, aunque el estado operativo de la
     * tienda todavia no lo pida.
     */
    private function consultaCargada(string $kind, int $storeId): Builder
    {
        $familia = self::FAMILIAS[$kind];
        $columna = 'opening_balances.'.$familia['columna'];

        return $this->connection->table('opening_balances')
            ->join($familia['tabla'], $familia['tabla'].'.id', '=', $columna)
            ->where('opening_balances.store_id', $storeId)
            ->where('opening_balances.kind', $kind)
            ->orderBy($columna)
            ->select([$columna.' as entity_id', $familia['tabla'].'.name as entity_name']);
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
