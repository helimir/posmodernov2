<?php

namespace App\Domain\Reports;

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Inventory\StockInvariant;
use App\Domain\Inventory\TransferNumber;
use App\Domain\Inventory\TransferService;
use App\Domain\Inventory\TransferTransit;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * La CUENTA EN TRANSITO: el saldo por tienda y el neto de la cadena.
 *
 * REGLA que fija esta clase: *el libro ya dice lo que viaja, y este informe lo
 * ENSENA*. La mercaderia en transito tiene cuenta y rol (`inventory_in_transit`)
 * desde la F3-47, y se asienta en DOS asientos, uno por tienda: al CONFIRMAR el
 * origen la CARGA (+30) y al RECIBIR el destino la ABONA (-30). Con la cadena
 * completa la suma de los dos es cero y la cuenta se VACIA.
 *
 * Y MIENTRAS LA MERCADERIA VIAJA la cuenta esta ABIERTA a proposito: su saldo es
 * el valor de lo que esta en el camino. Por eso el informe no dice solo "no
 * netea": DICE POR QUE, y cada motivo sale de un DATO, no de una suposicion:
 *
 *  - `stock_on_the_road`: el dominio dice que hay mercaderia en camino, y la
 *    cuenta esta abierta por eso (es la cuenta haciendo su trabajo);
 *  - `different_accounts`: las tiendas del ambito declaran MAS DE UNA cuenta
 *    de transito. Cada libro local esta bien, pero el "en camino" de la cadena
 *    queda PARTIDO entre dos cuentas y ninguna de las dos cierra;
 *  - `store_without_account`: a una tienda del ambito le falta la cuenta, y su
 *    parte del traslado no se asento (el criterio de la F3-07: el hecho no se
 *    bloquea, la contabilidad se avisa);
 *  - `partial_scope`: el ambito no llega a todas las tiendas, asi que el otro
 *    lado de la cadena puede quedar fuera. El informe enseña SOLO el lado que
 *    se puede leer, y lo DICE.
 *
 * Y LA CIFRA DE LO QUE VIAJA ES LA DEL DOMINIO (`TransferService::transitOf()`):
 * la misma que lee la ficha del traslado y el inventario valorado.
 *
 * Y EL ALCANCE ES EL QUE YA EXISTE (`ReportScope`, el del rol): el neto cruza
 * tiendas con el mismo criterio que el resto de los reportes. No se inventa una
 * lectura entre tiendas ni un permiso nuevo.
 *
 * Y UNA CADENA QUE NO NETEA SIN CAUSA PROBADA se dice tal cual: el informe no
 * inventa una explicacion que no puede sostener.
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 */
final readonly class TransitAccountReport
{
    public function __construct(private Connection $connection) {}

    /**
     * El SALDO de la cuenta en transito, por tienda, y el neto de la cadena.
     *
     * @return array{
     *     rows: list<array{store_id: int, store_name: string, account_code: string, account_name: string, debit: string, credit: string, balance: string}>,
     *     chain: array{
     *         net: string,
     *         transit_value: string,
     *         netted: bool,
     *         accounts: list<array{code: string, name: string, balance: string, balanced: bool}>,
     *         reasons: list<array{code: string, value?: string, accounts?: list<string>, stores?: list<string>}>
     *     }
     * }
     */
    public function build(ReportScope $scope): array
    {
        $rows = [];
        $cuentas = [];
        $sinCuenta = [];
        $neto = '0.0000';

        foreach ($this->tiendas($scope) as $tienda) {
            $storeId = (int) $tienda->id;
            $cuenta = $this->cuentaDeTransito($storeId);

            if ($cuenta === null) {
                $sinCuenta[] = (string) $tienda->name;

                continue;
            }

            // El DEBE y el HABER de la cuenta en el libro de la tienda, en UNA
            // sola consulta: son la misma lectura.
            $movimiento = $this->connection->table('ledger_lines')
                ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
                ->where('ledger_entries.store_id', $storeId)
                ->where('ledger_lines.account_code', (string) $cuenta->code)
                ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) as debit, COALESCE(SUM(ledger_lines.credit), 0) as credit')
                ->first();

            $debe = $this->suma('0.0000', (string) ($movimiento->debit ?? '0'));
            $haber = $this->suma('0.0000', (string) ($movimiento->credit ?? '0'));

            $saldo = $this->resta($debe, $haber);

            $rows[] = [
                'store_id' => $storeId,
                'store_name' => (string) $tienda->name,
                'account_code' => (string) $cuenta->code,
                'account_name' => (string) $cuenta->name,
                'debit' => $debe,
                'credit' => $haber,
                'balance' => $saldo,
            ];

            $codigo = (string) $cuenta->code;

            $cuentas[$codigo] ??= [
                'code' => $codigo,
                'name' => (string) $cuenta->name,
                'balance' => '0.0000',
                'balanced' => true,
            ];

            $cuentas[$codigo]['balance'] = $this->suma($cuentas[$codigo]['balance'], $saldo);
            $cuentas[$codigo]['balanced'] = BigDecimal::of($cuentas[$codigo]['balance'])->isZero();

            $neto = $this->suma($neto, $saldo);
        }

        ksort($cuentas);

        $cuentas = array_values($cuentas);

        // LO QUE EL DOMINIO DICE QUE VIAJA: la misma cifra que el inventario
        // valorado y que la ficha del traslado.
        $enCamino = $this->transfers()->transitOf($scope->storeIds());

        // LA CADENA NETEA cuando la suma es cero Y cada cuenta de transito
        // cierra por dentro: con dos cuentas distintas, ninguna cierra.
        $netea = BigDecimal::of($neto)->isZero();

        foreach ($cuentas as $cuenta) {
            $netea = $netea && $cuenta['balanced'];
        }

        return [
            'rows' => $rows,
            'chain' => [
                'net' => $neto,
                'transit_value' => $enCamino->value,
                'netted' => $netea,
                'accounts' => $cuentas,
                'reasons' => $netea ? [] : $this->motivos($cuentas, $sinCuenta, $scope, $enCamino),
            ],
        ];
    }

    /**
     * Los MOTIVOS que el informe puede PROBAR de una cadena que no netea.
     *
     * @param  list<array{code: string, name: string, balance: string, balanced: bool}>  $cuentas
     * @param  list<string>  $sinCuenta
     * @return list<array{code: string, value?: string, accounts?: list<string>, stores?: list<string>}>
     */
    private function motivos(array $cuentas, array $sinCuenta, ReportScope $scope, TransferTransit $enCamino): array
    {
        $motivos = [];

        if ($enCamino->inTransit) {
            $motivos[] = ['code' => 'stock_on_the_road', 'value' => $enCamino->value];
        }

        if (count($cuentas) > 1) {
            $motivos[] = [
                'code' => 'different_accounts',
                'accounts' => array_map(static fn (array $cuenta): string => $cuenta['code'], $cuentas),
            ];
        }

        if ($sinCuenta !== []) {
            $motivos[] = ['code' => 'store_without_account', 'stores' => $sinCuenta];
        }

        if (! $scope->isUnlimited()) {
            $motivos[] = ['code' => 'partial_scope'];
        }

        return $motivos;
    }

    /**
     * El SERVICIO de las transferencias: el informe LEE el valor en camino, no
     * lo deduce.
     */
    private function transfers(): TransferService
    {
        return new TransferService(
            $this->connection,
            new StockInvariant($this->connection),
            new TransferNumber($this->connection),
            new ChartOfAccounts($this->connection),
        );
    }

    /**
     * Las TIENDAS del ambito.
     *
     * @return list<object>
     */
    private function tiendas(ReportScope $scope): array
    {
        $consulta = $this->connection->table('stores');

        $scope->restrict($consulta, 'stores.id');

        return $consulta->orderBy('stores.id')->get(['stores.id as id', 'stores.name as name'])->all();
    }

    /**
     * La CUENTA con la que la tienda asienta la mercaderia en transito, o
     * `null` si su plan no la declara.
     */
    private function cuentaDeTransito(int $storeId): ?object
    {
        return $this->connection->table('store_accounts')
            ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
            ->where('store_accounts.store_id', $storeId)
            ->where('store_accounts.role', AccountRole::InventoryInTransit->value)
            ->where('store_accounts.status', 'active')
            ->where('accounts.is_active', true)
            ->orderBy('store_accounts.id')
            ->first(['accounts.code as code', 'accounts.name as name']);
    }

    /**
     * La SUMA de dos importes, a la escala de la columna.
     */
    private function suma(string $a, string $b): string
    {
        return (string) BigDecimal::of(PosAmount::text($a))
            ->plus(BigDecimal::of(PosAmount::text($b)))
            ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
    }

    /**
     * La RESTA de dos importes, a la escala de la columna.
     */
    private function resta(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)
            ->minus(BigDecimal::of($b))
            ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
    }
}
