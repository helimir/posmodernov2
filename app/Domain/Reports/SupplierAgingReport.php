<?php

namespace App\Domain\Reports;

use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * El AGING DE PROVEEDORES: la deuda y su antiguedad.
 *
 * REGLA que fija esta clase: *el aging se arma con los MISMOS movimientos que
 * arman el saldo* (`SupplierService::balance()` ✗): las compras ✗, las
 * devoluciones ✗, los pagos ✗ y el libro de apertura ✗. Y el informe y el saldo
 * **no pueden discrepar** ✗: si el informe leyera solo el libro ✗, y el
 * libro **solo tiene las aperturas** ✗ ✗, el informe diria que no se debe nada
 * mientras el saldo dice otra cosa ✗ ✗.
 *
 * Y POR QUE EL LIBRO DEL PROVEEDOR NO ESTA COMPLETO ✗ (el del cliente si ✗):
 * el libro del proveedor solo recoge el saldo de APERTURA ✗, y las compras y
 * los pagos viven en sus tablas ✗ ✗. Completar el libro es otro trabajo ✗
 * (y es una deuda con nombre ✗) ✗; este informe lee las tres fuentes ✗ ✗.
 *
 * Y EL SIGNO va en el importe: POSITIVO es lo que la tienda DEBE al proveedor
 * ✗ y NEGATIVO es lo que ya se le pago ✗. Un saldo NEGATIVO es un ANTICIPO:
 * no se debe nada ✗, y la deuda es cero ✗, no un numero negativo ✗ ✗.
 *
 * Y LA ANTIGUEDAD se DERIVA, no se inventa: un movimiento positivo abre una
 * CARGA (una deuda con su fecha) y un movimiento negativo la CUBRE, de la mas
 * ANTIGUA a la mas reciente. Las cargas que quedan SIN CUBRIR son la deuda que
 * existe hoy, y la antiguedad de cada una son los dias desde su fecha hasta
 * el FIN DEL PERIODO ✗ ✗.
 *
 * Y NO SE INVENTAN TRAMOS: el reporte dice la antiguedad en DIAS y ensena las
 * cargas abiertas una a una ✗. Un tramo de "0 a 30 dias" es una regla del
 * negocio, y este repositorio no la tiene escrita en ningun sitio ✗ ✗.
 *
 * Y EL PERIODO: el aging es una FOTO, y la foto se toma el dia que TERMINA el
 * periodo. El principio no cuenta, porque un saldo no empieza a contar desde el
 * primero: los movimientos de antes tambien son deuda ✗ ✗.
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 */
final readonly class SupplierAgingReport
{
    public function __construct(private Connection $connection) {}

    /**
     * El AGING del periodo.
     *
     * @return array{
     *     rows: list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, balance: string, due: string, credit: string, oldest_date: string|null, age_days: int|null, items: list<array{date: string, amount: string, age_days: int}>}>,
     *     totals: array{due: string, credit: string}
     * }
     */
    public function build(ReportScope $scope, ReportPeriod $period): array
    {
        $movimientos = $this->movimientos($scope, $period);

        // Los MOVIMIENTOS se agrupan por proveedor y tienda: el credito del
        // proveedor es de la tienda donde se le compro.
        $grupos = [];

        foreach ($movimientos as $movimiento) {
            $clave = (int) $movimiento['supplier_id'].'|'.(int) $movimiento['store_id'];

            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'supplier_id' => (int) $movimiento['supplier_id'],
                    'name' => $movimiento['name'] === null ? null : (string) $movimiento['name'],
                    'store_id' => (int) $movimiento['store_id'],
                    'store_name' => (string) $movimiento['store_name'],
                    'movimientos' => [],
                ];
            }

            $grupos[$clave]['movimientos'][] = [
                'date' => (string) $movimiento['date'],
                'amount' => PosAmount::text($movimiento['amount']),
            ];
        }

        $rows = [];

        $totales = ['due' => '0.0000', 'credit' => '0.0000'];

        foreach ($grupos as $grupo) {
            $saldo = $this->saldo($grupo['movimientos']);

            if (BigDecimal::of($saldo)->isZero()) {
                continue;
            }

            $abiertas = $this->cargasAbiertas($grupo['movimientos']);

            $items = [];
            $masAntigua = null;

            foreach ($abiertas as $carga) {
                $items[] = [
                    'date' => $carga['date'],
                    'amount' => $carga['remaining'],
                    'age_days' => $this->dias($carga['date'], $period->to->format('Y-m-d')),
                ];

                if ($masAntigua === null || $carga['date'] < $masAntigua) {
                    $masAntigua = $carga['date'];
                }
            }

            $deuda = $this->deuda($saldo);
            $credito = $this->credito($saldo);

            $totales['due'] = $this->suma($totales['due'], $deuda);
            $totales['credit'] = $this->suma($totales['credit'], $credito);

            $rows[] = [
                'supplier_id' => $grupo['supplier_id'],
                'name' => $grupo['name'],
                'store_id' => $grupo['store_id'],
                'store_name' => $grupo['store_name'],
                'balance' => $saldo,
                'due' => $deuda,
                'credit' => $credito,
                'oldest_date' => $masAntigua,
                'age_days' => $masAntigua === null
                    ? null
                    : $this->dias($masAntigua, $period->to->format('Y-m-d')),
                'items' => $items,
            ];
        }

        // EL ORDEN es por antiguedad: la deuda mas VIEJA primero, que es la
        // que hay que perseguir.
        usort($rows, static function (array $a, array $b): int {
            $edadA = $a['age_days'] ?? -1;
            $edadB = $b['age_days'] ?? -1;

            if ($edadA !== $edadB) {
                return $edadB <=> $edadA;
            }

            return $b['due'] <=> $a['due'];
        });

        return ['rows' => $rows, 'totals' => $totales];
    }

    /**
     * LOS MOVIMIENTOS del proveedor: las compras, las devoluciones, los pagos y
     * el libro de apertura, todos con su signo y su fecha.
     *
     * Y SON LAS MISMAS TRES FUENTES (mas el libro ✗) que arman el saldo
     * (`SupplierService::balance()` ✗): el informe y el saldo no pueden
     * discrepar ✗ ✗.
     *
     * @return list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, date: string, amount: string}>
     */
    private function movimientos(ReportScope $scope, ReportPeriod $period): array
    {
        $movimientos = [];

        foreach ($this->compras($scope, $period) as $fila) {
            $movimientos[] = $fila;
        }

        foreach ($this->devoluciones($scope, $period) as $fila) {
            $movimientos[] = $fila;
        }

        foreach ($this->pagos($scope, $period) as $fila) {
            $movimientos[] = $fila;
        }

        foreach ($this->aperturas($scope, $period) as $fila) {
            $movimientos[] = $fila;
        }

        // Y EL ORDEN es por fecha: el FIFO necesita las cargas en su orden ✗.
        usort($movimientos, static function (array $a, array $b): int {
            return $a['date'] <=> $b['date'];
        });

        return $movimientos;
    }

    /**
     * Las COMPRAS: una carga (lo que la tienda pasa a deber).
     *
     * @return list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, date: string, amount: string}>
     */
    private function compras(ReportScope $scope, ReportPeriod $period): array
    {
        $consulta = $this->connection->table('purchases')
            ->join('purchase_totals', 'purchase_totals.purchase_id', '=', 'purchases.id')
            ->join('stores', 'stores.id', '=', 'purchases.store_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('purchases.purchase_date', '<=', $period->to->format('Y-m-d'))
            ->selectRaw(
                'purchases.supplier_id as supplier_id, '
                .'suppliers.name as name, '
                .'purchases.store_id as store_id, '
                .'stores.name as store_name, '
                .'purchases.purchase_date as date, '
                .'purchase_totals.grand_total as amount'
            );

        $scope->restrict($consulta, 'purchases.store_id');

        return $this->filasDe($consulta);
    }

    /**
     * Las DEVOLUCIONES: una devolucion al proveedor CUBRE deuda ✗.
     *
     * @return list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, date: string, amount: string}>
     */
    private function devoluciones(ReportScope $scope, ReportPeriod $period): array
    {
        $consulta = $this->connection->table('purchase_returns')
            ->join('purchases', 'purchases.id', '=', 'purchase_returns.purchase_id')
            ->join('stores', 'stores.id', '=', 'purchase_returns.store_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('purchase_returns.return_date', '<=', $period->to->format('Y-m-d'))
            ->selectRaw(
                'purchases.supplier_id as supplier_id, '
                .'suppliers.name as name, '
                .'purchase_returns.store_id as store_id, '
                .'stores.name as store_name, '
                .'purchase_returns.return_date as date, '
                .'(-1 * purchase_returns.total) as amount'
            );

        $scope->restrict($consulta, 'purchase_returns.store_id');

        return $this->filasDe($consulta);
    }

    /**
     * Los PAGOS: un pago CUBRE deuda ✗.
     *
     * @return list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, date: string, amount: string}>
     */
    private function pagos(ReportScope $scope, ReportPeriod $period): array
    {
        $consulta = $this->connection->table('purchase_payments')
            ->join('purchases', 'purchases.id', '=', 'purchase_payments.purchase_id')
            ->join('stores', 'stores.id', '=', 'purchases.store_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('purchase_payments.created_at', '<=', $period->to->format('Y-m-d 23:59:59'))
            ->selectRaw(
                'purchases.supplier_id as supplier_id, '
                .'suppliers.name as name, '
                .'purchases.store_id as store_id, '
                .'stores.name as store_name, '
                .'purchase_payments.created_at::date as date, '
                .'(-1 * purchase_payments.amount) as amount'
            );

        $scope->restrict($consulta, 'purchases.store_id');

        return $this->filasDe($consulta);
    }

    /**
     * El LIBRO DE APERTURA: el saldo certificado del corte con el legacy ✗.
     *
     * @return list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, date: string, amount: string}>
     */
    private function aperturas(ReportScope $scope, ReportPeriod $period): array
    {
        $consulta = $this->connection->table('supplier_ledger_entries')
            ->join('stores', 'stores.id', '=', 'supplier_ledger_entries.store_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'supplier_ledger_entries.supplier_id')
            ->where('supplier_ledger_entries.entry_date', '<=', $period->to->format('Y-m-d'))
            ->selectRaw(
                'supplier_ledger_entries.supplier_id as supplier_id, '
                .'suppliers.name as name, '
                .'supplier_ledger_entries.store_id as store_id, '
                .'stores.name as store_name, '
                .'supplier_ledger_entries.entry_date as date, '
                .'supplier_ledger_entries.amount as amount'
            );

        $scope->restrict($consulta, 'supplier_ledger_entries.store_id');

        return $this->filasDe($consulta);
    }

    /**
     * LAS FILAS de una consulta, con los importes como texto decimal.
     *
     * @return list<array{supplier_id: int, name: string|null, store_id: int, store_name: string, date: string, amount: string}>
     */
    private function filasDe(Builder $consulta): array
    {
        return $consulta->get()->map(fn (object $fila): array => [
            'supplier_id' => (int) $fila->supplier_id,
            'name' => $fila->name === null ? null : (string) $fila->name,
            'store_id' => (int) $fila->store_id,
            'store_name' => (string) $fila->store_name,
            'date' => (string) $fila->date,
            'amount' => PosAmount::text($fila->amount),
        ])->all();
    }

    /**
     * El SALDO del proveedor: la suma de sus movimientos, CON SU SIGNO.
     *
     * @param  list<array{date: string, amount: string}>  $movimientos
     */
    private function saldo(array $movimientos): string
    {
        $saldo = BigDecimal::zero()->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);

        foreach ($movimientos as $movimiento) {
            $saldo = $saldo->plus(BigDecimal::of($movimiento['amount']));
        }

        return (string) $saldo->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
    }

    /**
     * Las CARGAS que quedan SIN CUBRIR, con la parte que les queda.
     *
     * REGLA que fija este metodo: *un pago cubre la deuda MAS ANTIGUA
     * primero*. Es la regla del FIFO, y es la que explica que una deuda
     * reciente este pagada mientras una vieja sigue abierta.
     *
     * @param  list<array{date: string, amount: string}>  $movimientos
     * @return list<array{date: string, remaining: string}>
     */
    private function cargasAbiertas(array $movimientos): array
    {
        $cargas = [];

        foreach ($movimientos as $movimiento) {
            $importe = BigDecimal::of($movimiento['amount']);

            if ($importe->isPositive()) {
                $cargas[] = [
                    'date' => $movimiento['date'],
                    'remaining' => $importe,
                ];

                continue;
            }

            if (! $importe->isNegative()) {
                continue;
            }

            $pendiente = $importe->abs();

            foreach ($cargas as $indice => $carga) {
                if ($pendiente->isZero()) {
                    break;
                }

                $cubierto = $carga['remaining']->isLessThanOrEqualTo($pendiente)
                    ? $carga['remaining']
                    : $pendiente;

                $cargas[$indice]['remaining'] = $carga['remaining']->minus($cubierto);
                $pendiente = $pendiente->minus($cubierto);
            }
        }

        $abiertas = [];

        foreach ($cargas as $carga) {
            if ($carga['remaining']->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            $abiertas[] = [
                'date' => $carga['date'],
                'remaining' => (string) $carga['remaining']->toScale(
                    PosAmount::SCALE,
                    RoundingMode::HALF_UP
                ),
            ];
        }

        return $abiertas;
    }

    /**
     * La DEUDA que corresponde a un saldo: el max(0, saldo).
     */
    private function deuda(string $saldo): string
    {
        $balance = BigDecimal::of($saldo);

        return $balance->isNegative()
            ? '0.0000'
            : (string) $balance->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
    }

    /**
     * El ANTICIPO que corresponde a un saldo negativo.
     */
    private function credito(string $saldo): string
    {
        $balance = BigDecimal::of($saldo);

        return $balance->isNegative()
            ? (string) $balance->abs()->toScale(PosAmount::SCALE, RoundingMode::HALF_UP)
            : '0.0000';
    }

    /**
     * Los DIAS entre dos fechas.
     */
    private function dias(string $desde, string $hasta): int
    {
        $inicio = new DateTimeImmutable($desde);
        $fin = new DateTimeImmutable($hasta);

        return (int) $inicio->diff($fin)->days;
    }

    /**
     * La SUMA de dos importes, a la escala de la columna.
     */
    private function suma(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)
            ->plus(BigDecimal::of($b))
            ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
    }
}
