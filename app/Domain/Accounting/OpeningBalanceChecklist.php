<?php

namespace App\Domain\Accounting;

use App\Models\OpeningBalance;
use Illuminate\Database\Connection;

/**
 * El CHECKLIST de los saldos de apertura: lo que hay que CERTIFICAR, por
 * tienda y por familia, con su ESTADO.
 *
 * EL ESTADO DE UN SALDO tiene TRES valores, y son tres porque son tres
 * hechos distintos:
 *
 *  - `certified`: hay saldo, y tiene `certified_at` Y `certified_by`;
 *  - `pending`: hay saldo, pero sin certificar;
 *  - `missing`: NO hay saldo: el saldo todavia no se ha CARGADO en el v2.
 *
 * EL TERCERO ES EL IMPORTANTE, y es el que hace que este checklist sirva.
 * Un checklist que solo mirara las filas de `opening_balances` diria "no hay
 * nada" el dia del corte, y el corte pasaria sin que nadie hubiera mirado un
 * solo saldo. Por eso el checklist se apoya en los REQUISITOS, que son la
 * UNION de lo que el negocio tiene y de lo que esta cargado: el saldo que
 * falta sale NOMBRADO, con su entidad, y no desaparece del papel.
 *
 * Y NO HAY UNA TABLA NUEVA: la certificacion ya tiene sitio
 * (`certified_at` y `certified_by` en `opening_balances`), y este checklist
 * solo la LEE.
 */
final class OpeningBalanceChecklist
{
    /**
     * El CODIGO NATURAL de la tienda de DEMOSTRACION (la que siembra
     * `DemoStoreSeeder`): no es una tienda del negocio.
     */
    private const TIENDA_DE_DEMOSTRACION = 'DEMO';

    public function __construct(
        private readonly Connection $connection,
        private readonly OpeningBalanceRequirements $requirements,
    ) {}

    /**
     * El checklist COMPLETO: por tienda y por familia.
     *
     * @return array{stores: list<array<string, mixed>>, summary: array<string, int>, certified: bool}
     */
    public function checklist(): array
    {
        $tiendas = $this->connection->table('stores')
            ->where('status', true)
            ->orderBy('id')
            ->get(['id', 'name', 'code_name']);

        $stores = [];
        $totales = ['balances' => 0, 'certified' => 0, 'pending' => 0, 'missing' => 0];
        $demostracion = 0;

        foreach ($tiendas as $tienda) {
            // LA TIENDA DE DEMOSTRACION NO ES UNA TIENDA DEL NEGOCIO: sus saldos
            // no se certifican nunca, y si bloquearan el veredicto el
            // mecanismo estaria mintiendo ("no se puede hacer" por una tienda de
            // mentira). No se ESCONDE: el resumen dice cuantas se han dejado
            // fuera.
            if ((string) $tienda->code_name === self::TIENDA_DE_DEMOSTRACION) {
                $demostracion++;

                continue;
            }

            $familias = $this->familias((int) $tienda->id);

            foreach ($familias as $familia) {
                $totales['balances'] += $familia['count'];
                $totales['certified'] += $familia['certified'];
                $totales['pending'] += $familia['pending'];
                $totales['missing'] += $familia['missing'];
            }

            $stores[] = [
                'id' => (int) $tienda->id,
                'name' => (string) $tienda->name,
                'families' => $familias,
            ];
        }

        return [
            'stores' => $stores,
            'summary' => ['stores' => count($stores), 'demo_excluded' => $demostracion] + $totales,
            'certified' => $totales['pending'] === 0 && $totales['missing'] === 0,
        ];
    }

    /**
     * El checklist de UNA tienda.
     *
     * Es el mismo checklist que el de todas, para una sola: el comando que
     * certifica los saldos de una tienda lee AQUI, y no en otro sitio, para
     * que el papel que se firma y el papel que se firma sean el mismo.
     *
     * @return array{id: int, name: string, families: array<int, array<string, mixed>>}|null
     */
    public function store(int $storeId): ?array
    {
        $tienda = $this->connection->table('stores')
            ->where('id', $storeId)
            ->first(['id', 'name']);

        if ($tienda === null) {
            return null;
        }

        return [
            'id' => (int) $tienda->id,
            'name' => (string) $tienda->name,
            'families' => $this->familias($storeId),
        ];
    }

    /**
     * Las CUATRO familias de una tienda, con el estado de cada saldo.
     *
     * @return array<int, array<string, mixed>>
     */
    private function familias(int $storeId): array
    {
        $saldos = $this->saldosDeLaTienda($storeId);
        $requisitos = $this->requirements->forStore($storeId);

        $familias = [];

        foreach (OpeningBalanceRequirements::familias() as $kind => $familia) {
            $familias[] = $this->familia($kind, $familia, $requisitos, $saldos);
        }

        return $familias;
    }

    /**
     * Una familia de saldos: sus requisitos, con el estado de cada uno.
     *
     * @param  array<string, mixed>  $familia  La familia (de `familias()`).
     * @param  array<int, array<string, mixed>>  $requisitos  Los requisitos de la tienda.
     * @param  array<string, array<int, OpeningBalance>>  $saldos  Los saldos cargados, por familia y entidad.
     * @return array<string, mixed>
     */
    private function familia(string $kind, array $familia, array $requisitos, array $saldos): array
    {
        $balances = [];
        $certificados = 0;
        $pendientes = 0;
        $sinCargar = 0;

        foreach ($requisitos as $requisito) {
            if ($requisito['kind'] !== $kind) {
                continue;
            }

            $saldo = $saldos[$kind][$requisito['id']] ?? null;

            // EL ESTADO: certificado es `certified_at` Y `certified_by`. Con
            // uno de los dos a NULL, el saldo sigue SIN certificar.
            $estado = match (true) {
                $saldo === null => 'missing',
                $saldo->certified_at !== null && $saldo->certified_by !== null => 'certified',
                default => 'pending',
            };

            $certificados += $estado === 'certified' ? 1 : 0;
            $pendientes += $estado === 'pending' ? 1 : 0;
            $sinCargar += $estado === 'missing' ? 1 : 0;

            $balances[] = [
                'entity_type' => $familia['entity_type'],
                'entity_id' => $requisito['id'],
                'entity_name' => $requisito['nombre'],
                'amount' => $saldo?->amount,
                // La CANTIDAD es del STOCK: la cifra certificada del stock
                // son dos numeros (la cantidad del contador y el valor
                // certificado). En las otras familias es `null`.
                'quantity' => $saldo?->quantity,
                'as_of' => $saldo?->as_of?->format('Y-m-d'),
                'certified_at' => $saldo?->certified_at?->toIso8601String(),
                'certified_by' => $saldo?->certifiedBy?->name,
                'certified_by_id' => $saldo?->certified_by,
                'status' => $estado,
            ];
        }

        return [
            'kind' => $kind,
            'label' => $familia['etiqueta'],
            'entity_type' => $familia['entity_type'],
            'entity_label' => $familia['entidad'],
            'count' => count($balances),
            'certified' => $certificados,
            'pending' => $pendientes,
            'missing' => $sinCargar,
            'balances' => $balances,
        ];
    }

    /**
     * Los saldos CARGADOS de una tienda, indexados por familia y por entidad.
     *
     * La persona que certifica se trae EAGER: el checklist nombra a quien
     * certifico, y pedirla por cada saldo seria una consulta por saldo.
     *
     * @return array<string, array<int, OpeningBalance>>
     */
    private function saldosDeLaTienda(int $storeId): array
    {
        $saldos = OpeningBalance::query()
            ->where('store_id', $storeId)
            ->with('certifiedBy')
            ->get();

        $porFamilia = [];

        foreach ($saldos as $saldo) {
            $kind = (string) $saldo->kind;
            $columna = OpeningBalanceRequirements::columnaDe($kind);

            $porFamilia[$kind][(int) $saldo->{$columna}] = $saldo;
        }

        return $porFamilia;
    }
}
