<?php

namespace App\Domain\Accounting;

use Illuminate\Database\Connection;

/**
 * La ENTIDAD de un saldo de apertura: como se busca por su codigo de negocio.
 *
 * EL CODIGO DE LA ENTIDAD DEPENDE DE LA FAMILIA, porque cada familia tiene su
 * identificador de negocio:
 *
 *  - `stock`: el codigo del producto (`products.code`);
 *  - `customer_balance`: el identificativo fiscal del cliente
 *    (`customers.tax_id`);
 *  - `supplier_balance`: el identificativo fiscal del proveedor
 *    (`suppliers.tax_id`);
 *  - `cash`: el NOMBRE de la cuenta bancaria (`bank_accounts.name`), que es
 *    como se nombra en el legacy (`bank_accounts.account_name`) y la unica
 *    columna que esta siempre: el numero de cuenta suele estar vacio.
 *
 * Y LA ENTIDAD TIENE QUE TENER FICHA EN LA TIENDA: el saldo de apertura es
 * por (tienda, entidad), y una entidad que no esta en la tienda no tiene un
 * saldo en esa tienda.
 *
 * EL RESULTADO NO ES UN EXCEPCION: es un array con el motivo, porque el
 * comando (que es la presentacion) es quien dice el motivo EN CASTELLANO, y
 * el dominio solo dice QUE paso.
 */
final class OpeningBalanceEntityResolver
{
    /**
     * Los MOTIVOS por los que una entidad no se resuelve.
     */
    public const UNKNOWN_KIND = 'unknown_kind';

    public const NOT_FOUND = 'not_found';

    public const AMBIGUOUS = 'ambiguous';

    public const NOT_IN_STORE = 'not_in_store';

    public function __construct(private readonly Connection $connection) {}

    /**
     * Resuelve la entidad de un saldo por su codigo de negocio.
     *
     * @param  string  $kind  La familia del saldo.
     * @param  string  $code  El codigo de la entidad.
     * @param  int  $storeId  La tienda.
     * @return array{id: int|null, name: string|null, reason: string|null}
     */
    public function resolve(string $kind, string $code, int $storeId): array
    {
        $familias = OpeningBalanceRequirements::familias();

        if (! isset($familias[$kind])) {
            return ['id' => null, 'name' => null, 'reason' => self::UNKNOWN_KIND];
        }

        $familia = $familias[$kind];

        $entidades = $this->connection->table($familia['tabla'])
            ->where($familia['codigo'], $code)
            ->get(['id', 'name']);

        if ($entidades->isEmpty()) {
            return ['id' => null, 'name' => null, 'reason' => self::NOT_FOUND];
        }

        // DOS ENTIDADES CON EL MISMO CODIGO: el fichero no dice cual es, y
        // adivinar seria cargar el saldo de la entidad equivocada.
        if ($entidades->count() > 1) {
            return ['id' => null, 'name' => null, 'reason' => self::AMBIGUOUS];
        }

        $entidad = $entidades->first();

        $tieneFicha = $this->connection->table($familia['puente'])
            ->where($familia['clave'], (int) $entidad->id)
            ->where('store_id', $storeId)
            ->exists();

        if (! $tieneFicha) {
            return ['id' => null, 'name' => null, 'reason' => self::NOT_IN_STORE];
        }

        return ['id' => (int) $entidad->id, 'name' => (string) $entidad->name, 'reason' => null];
    }
}
