<?php

namespace App\Domain\Stores;

use Illuminate\Database\Connection;

/**
 * Las TIENDAS DEL NEGOCIO: las que cuentan, y las que no.
 *
 * REGLA que fija: *la tienda de DEMOSTRACION no es una tienda del negocio*.
 *
 * La tienda de demostracion es la que siembran los sembradores
 * (`DemoStoreSeeder`): trae el catalogo de ejemplo y sus productos tienen
 * existencias. Sus saldos NO se certifican nunca, y si bloqueararan el
 * arranque o el veredicto del corte, el mecanismo estaria mintiendo ("no se
 * puede hacer" por una tienda de mentira).
 *
 * Y ESTA VERDAD ESTA EN UN SOLO SITIO: los que cuentan tiendas la leen de
 * aqui. La puerta del arranque (`ops:check-opening-balances`), el checklist del
 * corte (`ops:opening-balances-checklist`), el SELECTOR DE TIENDA del mostrador
 * y el despliegue (`ops:check-deployment`) tienen que DECIR LO MISMO, y dos
 * listas de tiendas son dos verdades.
 *
 * Y NO SE ESCONDE: la lista dice cuantas tiendas de demostracion ha dejado
 * fuera, para que el operador sepa que el numero de la puerta no es el numero
 * de tiendas que hay en la base.
 *
 * Y EL CODIGO NATURAL DE LA TIENDA DE DEMOSTRACION VIVE AQUI, Y NO EN LA
 * SEMBRADORA: la tienda que se crea y la regla que la excluye tienen que ser
 * el MISMO dato. Con dos copias del literal, un cambio de nombre deja la
 * puerta contando una tienda de mentira, y nadie se entera.
 */
final class BusinessStores
{
    /**
     * El CODIGO NATURAL de la tienda de DEMOSTRACION.
     *
     * Y ES EL UNICO SITIO donde se escribe: la sembradora que la crea, las
     * que la buscan y la regla que la excluyen lo apuntan aqui.
     */
    public const DEMO_CODE_NAME = 'DEMO';

    public function __construct(private readonly Connection $connection) {}

    /**
     * Las tiendas ACTIVAS DEL NEGOCIO, y cuantas tiendas de DEMOSTRACION han
     * quedado fuera.
     *
     * La tienda de demostracion se EXCLUYE, y no se esconde: el numero de las
     * excluidas sale con la lista, para que el operador sepa que el numero de
     * la puerta no es el numero de tiendas que hay en la base.
     *
     * @return array{stores: list<array{id: int, name: string, code_name: string|null}>, demo_excluded: int}
     */
    public function ofTheBusiness(): array
    {
        $tiendas = $this->connection->table('stores')
            ->where('status', true)
            ->orderBy('id')
            ->get(['id', 'name', 'code_name']);

        $stores = [];
        $demostracion = 0;

        foreach ($tiendas as $tienda) {
            // LA TIENDA DE DEMOSTRACION NO ES UNA TIENDA DEL NEGOCIO: sus saldos
            // no se certifican nunca, y si bloqueararan el veredicto el
            // mecanismo estaria mintiendo ("no se puede hacer" por una tienda de
            // mentira).
            if ((string) $tienda->code_name === self::DEMO_CODE_NAME) {
                $demostracion++;

                continue;
            }

            $stores[] = [
                'id' => (int) $tienda->id,
                'name' => (string) $tienda->name,
                'code_name' => $tienda->code_name,
            ];
        }

        return ['stores' => $stores, 'demo_excluded' => $demostracion];
    }

    /**
     * La LINEA que dice cuantas tiendas de demostracion han quedado fuera, y
     * POR QUE: la MISMA linea en los dos comandos que las cuentan.
     *
     * @param  int  $excluidas  Las tiendas de demostracion que no cuentan.
     */
    public static function lineaDeExclusion(int $excluidas): string
    {
        return 'Tiendas de demostracion excluidas: '.$excluidas.($excluidas > 0
            ? ' (no es una tienda del negocio: sus saldos no se certifican).'
            : '.');
    }

    /**
     * LAS TIENDAS DE DEMOSTRACION ACTIVAS.
     *
     * Y SON LAS ACTIVAS, y no todas: una tienda de demostracion desactivada es
     * una tienda de mentira que ya no esta en juego, y no hay nada que avisar
     * de ella.
     *
     * Y EL CODIGO NATURAL SALE DE AQUI: el codigo de la demostracion es un
     * DATO, y el que lo escribe (la sembradora) y el que lo lee (esta clase)
     * son el MISMO dato.
     *
     * @return list<array{id: int, name: string, code_name: string|null}>
     */
    public function demoStores(): array
    {
        $tiendas = $this->connection->table('stores')
            ->where('status', true)
            ->where('code_name', self::DEMO_CODE_NAME)
            ->orderBy('id')
            ->get(['id', 'name', 'code_name']);

        $stores = [];

        foreach ($tiendas as $tienda) {
            $stores[] = [
                'id' => (int) $tienda->id,
                'name' => (string) $tienda->name,
                'code_name' => $tienda->code_name,
            ];
        }

        return $stores;
    }

    /**
     * LAS TIENDAS DONDE LA CAJA PUEDE COBRAR, de entre una lista.
     *
     * REGLA que fija este metodo: *la caja cobra donde hay MONEDA*. La moneda
     * de una tienda sale de su perfil fiscal o de su pais, y una tienda sin
     * ninguno de los dos no tiene moneda: el motor de impuestos no puede
     * cobrar ahi, y ofrecerla en un selector es ofrecer un boton que va a
     * fallar.
     *
     * Y EL ORDEN ES EL DE LA LISTA: el selector ofrece las tiendas en el orden
     * del vinculo, y este metodo no lo cambia.
     *
     * @param  list<int>  $storeIds
     * @return list<int>
     */
    public function withCurrency(array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }

        $conMoneda = $this->connection->table('stores')
            ->leftJoin('fiscal_profiles', 'fiscal_profiles.id', '=', 'stores.fiscal_profile_id')
            ->leftJoin('countries', 'countries.id', '=', 'stores.country_id')
            ->whereIn('stores.id', $storeIds)
            ->where(function ($consulta): void {
                $consulta->whereNotNull('fiscal_profiles.default_currency_id')
                    ->orWhereNotNull('countries.default_currency_id');
            })
            ->pluck('stores.id')
            ->all();

        return array_values(array_intersect($storeIds, array_map('intval', $conMoneda)));
    }
}
