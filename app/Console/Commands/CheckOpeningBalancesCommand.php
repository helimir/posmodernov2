<?php

namespace App\Console\Commands;

use App\Domain\Accounting\OpeningBalanceRequirements;
use App\Domain\Stores\BusinessStores;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;

/**
 * El comando que BLOQUEA el arranque operativo.
 *
 * REGLA que fija: sin saldos de apertura firmados no hay cifras defendibles.
 * Los saldos de apertura (stock por tienda y producto, saldo y deuda de
 * cliente y proveedor, saldo de caja por cuenta y tienda) tienen que estar
 * CONGELADOS y CERTIFICADOS —con fecha (`certified_at`) y responsable nominal
 * (`certified_by`)— ANTES de la primera operacion.
 *
 * Este comando NO certifica: la certificacion es un ACTO HUMANO, de la
 * direccion financiera, porque un saldo contable no lo aprueba un script. El
 * comando es el mecanismo que hace OPERATIVA esa dependencia, no su
 * sustituto.
 *
 * Es de SOLO LECTURA: no escribe NADA.
 *
 * El stock se comprueba con `product_stores.quantity_in_stock`, el CACHE que
 * la caja ve y con el que la direccion financiera reconcilia, y no con la
 * suma de los lotes: el comando mira la MISMA cifra que la operacion.
 *
 * Y LOS REQUISITOS SON LOS MISMOS que lee el CHECKLIST del corte con el
 * legacy (`ops:opening-balances-checklist`): los dos comandos comparten la
 * `OpeningBalanceRequirements`, y no dos copias de ella. Si el checklist
 * dijera una cosa y este comando otra, el dia del corte seria una discusion.
 *
 * Y LAS TIENDAS SON LAS MISMAS: las dos leen la lista de `BusinessStores`, la
 * que excluye la tienda de DEMOSTRACION (no es una tienda del negocio, y sus
 * saldos no se certifican nunca). La puerta no cuenta las tiendas por su
 * cuenta: dos listas de tiendas son dos verdades, y la segunda se queda
 * atras. Y no se ESCONDE: la puerta dice cuantas tiendas ha dejado fuera, y
 * por que, igual que el checklist.
 */
class CheckOpeningBalancesCommand extends Command
{
    protected $signature = 'ops:check-opening-balances';

    protected $description = 'Bloquea el arranque operativo mientras falten saldos de apertura certificados.';

    public function __construct(
        private readonly Connection $connection,
        private readonly OpeningBalanceRequirements $requirements,
        private readonly BusinessStores $businessStores,
    ) {
        parent::__construct();
    }

    /**
     * Comprueba los saldos de apertura de cada tienda activa.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Cada par (tienda, producto) con stock exige un saldo de apertura de
     *     tipo `stock` CERTIFICADO; cada par (tienda, cliente) con saldo o
     *     deuda, uno de tipo `customer_balance`; cada par (tienda,
     *     proveedor) con saldo o deuda, uno de tipo `supplier_balance`; y cada
     *     par (tienda, cuenta bancaria), uno de tipo `cash`.
     *  2. CERTIFICADO es `certified_at` Y `certified_by`: una fila sin los dos
     *     no vale.
     *  3. Si falta una certificacion, el comando DICE cual falta (el tipo de
     *     saldo, la tienda y la entidad) y sale con codigo distinto de cero.
     *     Si no falta ninguna, sale con codigo cero.
     *  4. Sin tiendas activas, o sin nada que comprobar, no hay nada que
     *     bloquear: el comando sale con codigo cero.
     *  5. LA TIENDA DE DEMOSTRACION NO CUENTA: no es una tienda del negocio
     *     (sus saldos no se certifican nunca), asi que no bloquea el
     *     arranque. Pero NO SE ESCONDE: el comando dice cuantas tiendas ha
     *     dejado fuera, y por que.
     */
    public function handle(): int
    {
        // Las tiendas DEL NEGOCIO: las activas que no son la tienda de
        // demostracion. La lista la dice `BusinessStores`, la MISMA que lee
        // el checklist del corte.
        $negocio = $this->businessStores->ofTheBusiness();

        // Y NO SE ESCONDE: cuantas tiendas han quedado fuera, y por que.
        $this->line(BusinessStores::lineaDeExclusion($negocio['demo_excluded']));

        if ($negocio['stores'] === []) {
            $this->info('No hay tiendas del negocio activas: no hay nada que bloquear.');

            return self::SUCCESS;
        }

        $faltantes = [];
        $comprobados = 0;

        foreach ($negocio['stores'] as $tienda) {
            $storeId = $tienda['id'];
            $nombreTienda = $tienda['name'];

            $certificados = $this->certificadosPorTipo($storeId);

            foreach ($this->requisitos($storeId) as $requisito) {
                $comprobados++;

                if (in_array($requisito['id'], $certificados[$requisito['kind']], true)) {
                    continue;
                }

                $faltantes[] = "[{$requisito['etiqueta']}] Tienda: {$nombreTienda} | {$requisito['entidad']}: {$requisito['nombre']}";
            }
        }

        if ($faltantes !== []) {
            $this->error('El arranque operativo queda BLOQUEADO: faltan saldos de apertura certificados.');

            foreach ($faltantes as $faltante) {
                $this->line($faltante);
            }

            $this->line('Saldos de apertura comprobados: '.$comprobados.'. Certificaciones que faltan: '.count($faltantes).'.');

            return self::FAILURE;
        }

        if ($comprobados === 0) {
            $this->info('No hay saldos de apertura que comprobar: no hay nada que bloquear.');

            return self::SUCCESS;
        }

        $this->info('Saldos de apertura comprobados: '.$comprobados.'. Todos estan certificados.');

        return self::SUCCESS;
    }

    /**
     * Los saldos que esta tienda tiene que tener CERTIFICADOS.
     *
     * Los REQUISITOS son los de `OpeningBalanceRequirements`, la misma verdad
     * que lee el checklist del corte: el stock se mira en
     * `product_stores.quantity_in_stock` (el cache que ve la caja), el saldo y
     * la deuda del cliente en `customer_stores`, los del proveedor en
     * `supplier_stores`, y la caja en las filas de `bank_account_stores`: una
     * cuenta bancaria en una tienda es un saldo de caja por cuenta y tienda,
     * aunque valga cero.
     *
     * @return array<int, array{kind: string, columna: string, entity_type: string, entidad: string, etiqueta: string, id: int, nombre: string}>
     */
    private function requisitos(int $storeId): array
    {
        return $this->requirements->forStore($storeId);
    }

    /**
     * Los ids de las entidades con saldo CERTIFICADO de cada tipo, en una
     * tienda.
     *
     * CERTIFICADO es `certified_at` Y `certified_by`: una fila con uno de los
     * dos a NULL no vale, y el saldo sigue sin certificar.
     *
     * @return array<string, array<int, int>>
     */
    private function certificadosPorTipo(int $storeId): array
    {
        return [
            'stock' => $this->certificados('stock', $storeId, 'product_id'),
            'customer_balance' => $this->certificados('customer_balance', $storeId, 'customer_id'),
            'supplier_balance' => $this->certificados('supplier_balance', $storeId, 'supplier_id'),
            'cash' => $this->certificados('cash', $storeId, 'bank_account_id'),
        ];
    }

    /**
     * Los ids CERTIFICADOS de un tipo de saldo en una tienda.
     *
     * @return array<int, int>
     */
    private function certificados(string $kind, int $storeId, string $columna): array
    {
        return $this->connection->table('opening_balances')
            ->where('store_id', $storeId)
            ->where('kind', $kind)
            ->whereNotNull('certified_at')
            ->whereNotNull('certified_by')
            ->pluck($columna)
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
