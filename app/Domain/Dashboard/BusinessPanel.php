<?php

namespace App\Domain\Dashboard;

use App\Domain\Accounting\CashDay;
use App\Domain\Accounting\CashRegisterService;
use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Inventory\LowStock;
use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\SalesReport;
use App\Domain\Sales\SaleVoidRequests;
use App\Models\CashRegister;
use App\Support\Pos\PosAmount;
use DateTimeImmutable;

/**
 * El PANEL del negocio: como va la tienda donde se esta operando.
 *
 * REGLA que fija esta clase: *el panel es de UNA tienda y de UN dia*. Las
 * cifras son de la TIENDA ACTIVA (la donde se cobra, F3-11) y del dia de
 * NEGOCIO de esa tienda: un panel que cambia de cifra a medianoche no
 * sirve para cerrar el dia, y un panel que suma dos tiendas no dice de que
 * tienda habla.
 *
 * Y EL DIA DE NEGOCIO ES UN DATO del llamante, nunca un `DAY()/MONTH()/YEAR()`
 * calculado: el reloj es el de la tienda, no el del servidor.
 *
 * Y EL PANEL ES DE SOLO LECTURA: esta clase LEE y no escribe. No hay una
 * escritura en este fichero, y las cifras que enseña son las que el DOMINIO
 * ya sabe: el saldo en curso sale de los asientos (`CashDay`), las ventas
 * salen de las ventas (`SalesReport`), el stock bajo sale de los lotes
 * (`LowStock`) y la cola de anulaciones sale de las peticiones
 * (`SaleVoidRequests`). El panel no reinventa ninguna de esas reglas.
 *
 * Y LAS CIFRAS DEL DIA SALEN DE UNA FILA, no de un agregado: la fila de la
 * tienda del reporte de ventas ya lleva su conteo, su base, su descuento, su
 * impuesto y su total, y el panel la usa tal cual. Un dia SIN VENTAS es un
 * dia en cero, no un dia sin datos.
 *
 * Los importes viajan como TEXTO decimal (`numeric(25,4)`), nunca como
 * `float`: un `float` no es un dinero.
 */
final readonly class BusinessPanel
{
    /**
     * Cuantos elementos ensea el panel de cada lista.
     *
     * Y EL TOPE esta aqui y no en la pantalla: un cliente que pide el panel
     * no decide cuanto se le da.
     */
    private const TOPE = 5;

    public function __construct(
        private ChartOfAccounts $accounts,
        private CashRegisterService $registers,
        private CashDay $day,
        private SalesReport $sales,
        private SaleVoidRequests $voids,
        private LowStock $stock,
    ) {}

    /**
     * El PANEL de una tienda, para un dia de negocio.
     *
     * @return array{
     *     day: array{state: string, opened_at: string|null, closed_at: string|null},
     *     cash: array<string, mixed>|null,
     *     sales: array{count: int, subtotal: string, discount: string, tax_total: string, grand_total: string},
     *     low_stock: array{threshold: int, total: int, products: list<array<string, mixed>>}
     * }
     */
    public function for(int $storeId, DateTimeImmutable $businessDate): array
    {
        $registro = $this->registro($storeId, $businessDate);

        return [
            'day' => [
                // EL ESTADO lo dice el DOMINIO (`CashDayState`), no esta clase:
                // el panel y la pantalla de la caja del dia tienen que decir lo
                // MISMO, y si cada uno lo calculara por su cuenta, divergen.
                'state' => $this->registers->stateFor($storeId, $businessDate)->value,
                'opened_at' => $registro?->opened_at?->toIso8601String(),
                'closed_at' => $registro?->closed_at?->toIso8601String(),
            ],
            'cash' => $this->caja($storeId, $businessDate, $registro),
            'sales' => $this->ventas($storeId, $businessDate),
            'low_stock' => $this->stockBajo($storeId),
        ];
    }

    /**
     * LAS PETICIONES DE ANULACION que esperan, de una tienda.
     *
     * Y SON UN DATO SENSIBLE de quien puede ejecutarlas, asi que la pantalla
     * solo las pide cuando quien mira puede deshacer la venta (`sales.void`).
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function voidRequests(int $storeId): array
    {
        $items = [];

        foreach (array_slice($this->voids->queue($storeId), 0, self::TOPE) as $peticion) {
            $items[] = [
                'sale_id' => (int) $peticion['sale_id'],
                'invoice_no' => $peticion['invoice_no'],
                'customer' => $peticion['customer'],
                'grand_total' => $peticion['grand_total'],
                'reason' => $peticion['reason'],
                'requested_at' => $peticion['requested_at'],
            ];
        }

        return [
            // El numero se CUENTA aparte: la cola esta topada, y el numero de
            // filas de una cola topada no es el numero de peticiones que
            // esperan.
            'total' => $this->voids->pendingCount($storeId),
            'items' => $items,
        ];
    }

    /**
     * La CAJA del dia: el saldo en curso, el esperado, el contado y el
     * efectivo que entro.
     *
     * Y ES `null` cuando el plan de la tienda NO declara la cuenta de
     * efectivo: sin ella no hay saldo en curso posible, y un saldo en curso
     * INVENTADO es peor que un hueco que se ve.
     *
     * @param  CashRegister|null  $registro  La caja de esa fecha de negocio.
     * @return array<string, mixed>|null
     */
    private function caja(int $storeId, DateTimeImmutable $businessDate, ?CashRegister $registro): ?array
    {
        $cuenta = $this->cuentaDeEfectivo($storeId);

        if ($cuenta === null) {
            return null;
        }

        // EL SALDO EN CURSO: un DERIVADO de los asientos de esa fecha de
        // negocio, no un contador.
        $enCurso = $this->day->runningBalance($storeId, $businessDate, $cuenta);

        // LO QUE ENTRO EN LA CAJA por medio de pago: lo que el pago APLICO a
        // la venta, y no lo que el credito ni la tarjeta de regalo (que no son
        // dinero de la gaveta).
        $pagos = $this->day->receivedByPaymentMethod($storeId, $businessDate);

        // EL Z SELLADO: si el dia esta cerrado, el cierre es un HECHO y se
        // LEE, no se recalcula.
        $z = $this->day->zSellado($storeId, $businessDate);

        return [
            'opening_balance' => $registro === null ? null : PosAmount::text($registro->opening_balance),
            'running_balance' => $enCurso,
            'expected_balance' => $z === null ? $this->day->expected($enCurso) : PosAmount::text($z->expected_balance),
            'counted_balance' => $z === null ? null : PosAmount::text($z->counted_balance),
            'difference' => $z === null ? null : PosAmount::text($z->difference),
            'total' => $this->day->cashTotal($pagos),
            'payments' => $pagos,
        ];
    }

    /**
     * Las VENTAS del dia de la tienda.
     *
     * Y LA FILA SALE DEL REPORTE, y la fila se ELIGE por tienda: el reporte
     * de ventas tiene el AMBITO DEL ROL (el mismo criterio de las listas), y
     * el panel acota el RESULTADO, no la consulta. Asi el panel y el reporte
     * cuentan las mismas ventas, y el panel habla de una sola tienda.
     *
     * @return array{count: int, subtotal: string, discount: string, tax_total: string, grand_total: string}
     */
    private function ventas(int $storeId, DateTimeImmutable $businessDate): array
    {
        $dia = $businessDate->format('Y-m-d');

        $reporte = $this->sales->byPeriod(ReportPeriod::between($dia, $dia));

        foreach ($reporte['rows'] as $fila) {
            if ((int) $fila['store_id'] !== $storeId) {
                continue;
            }

            return [
                'count' => (int) $fila['sales_count'],
                'subtotal' => (string) $fila['subtotal'],
                'discount' => (string) $fila['discount'],
                'tax_total' => (string) $fila['tax_total'],
                'grand_total' => (string) $fila['grand_total'],
            ];
        }

        // Un dia SIN VENTAS es un dia en cero: no es un dia sin datos.
        return [
            'count' => 0,
            'subtotal' => '0.0000',
            'discount' => '0.0000',
            'tax_total' => '0.0000',
            'grand_total' => '0.0000',
        ];
    }

    /**
     * El STOCK que se esta acabando en la tienda.
     *
     * @return array{threshold: int, total: int, products: list<array<string, mixed>>}
     */
    private function stockBajo(int $storeId): array
    {
        $umbral = max(0, (int) config('pos.low_stock_threshold', 5));

        return [
            'threshold' => $umbral,
            'total' => $this->stock->count($storeId, $umbral),
            'products' => $this->stock->rows($storeId, $umbral, self::TOPE),
        ];
    }

    /**
     * La CAJA de esa fecha de negocio, si la hay.
     */
    private function registro(int $storeId, DateTimeImmutable $businessDate): ?CashRegister
    {
        return CashRegister::query()
            ->where('store_id', $storeId)
            ->where('business_date', $businessDate->format('Y-m-d'))
            ->first();
    }

    /**
     * La CUENTA DE EFECTIVO de la tienda: la que dice su plan de cuentas.
     *
     * Y ES `null` si el plan no la declara: una tienda sin cuenta donde
     * asentar el efectivo es una tienda a la que no se le puede derivar un
     * saldo, y el panel lo dice en vez de inventarlo.
     */
    private function cuentaDeEfectivo(int $storeId): ?string
    {
        $cuenta = trim((string) ($this->accounts->roles($storeId)['cash'] ?? ''));

        return $cuenta === '' ? null : $cuenta;
    }
}
