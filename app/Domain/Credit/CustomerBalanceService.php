<?php

namespace App\Domain\Credit;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * El credito del cliente: su saldo, derivado de sus movimientos.
 *
 * REGLA que fija este servicio: *el saldo del cliente se deriva de sus
 * movimientos*. El saldo NO es un contador: es la SUMA de los movimientos del
 * cliente en esa tienda (`customer_ledger_entries`). El legacy lo guardaba
 * en el cliente Y en su ficha de tienda: dos copias del mismo dato que se
 * desincronizaban.
 *
 * EL SIGNO va en el importe, nunca en el tipo: en
 * `customer_ledger_entries.amount` POSITIVO es lo que el cliente DEBE y
 * NEGATIVO es lo que ha pagado o devuelto. El `type` (`sale`, `payment`,
 * `return`, `adjustment`) dice QUE paso, no en que sentido.
 *
 * EL LIBRO DEL CLIENTE ES UN MINI-LIBRO: la VENTA SUMA, el COBRO RESTA y el
 * REINTEGRO (la nota de credito de una venta anulada) TAMBIEN RESTA. Por eso
 * una venta genera un movimiento de tipo `sale` con el importe POSITIVO (el
 * TOTAL de lo que el cliente debe), un cobro genera uno de tipo `payment` con
 * el importe NEGATIVO (lo que el cliente paga) y un reintegro genera uno de
 * tipo `return`, tambien NEGATIVO. Un cliente que compra por 100 y paga 100
 * en efectivo queda en CERO: ni deudor ni acreedor.
 *
 * `customer_stores.balance` y `customer_stores.due` son un CACHE con
 * invariante, como `product_stores.quantity_in_stock` con los lotes: se
 * actualizan DESPUES de cada movimiento, en la MISMA transaccion, a partir
 * del saldo derivado. El cache se puede desfasar; la verdad no se desfasa.
 *
 * EL LIMITE DE CREDITO es la tercera cifra del credito, y vive en el MAESTRO
 * (`customers.credit_limit`): es un limite del cliente, no un saldo de una
 * tienda. La regla que lo hace cumplir es de ESTA clase, porque es la que
 * sabe cuanto debe el cliente: `assertCreditLimit()`.
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 *
 * Y SUS FRASES SON DE LOS DOS TIPOS: la REGLA (el limite del cliente y su
 * ficha) la ve la persona en la pantalla, y el INVARIANTE del codigo (el
 * importe que llega como float) solo lo ve el operador en la consola o en el
 * log.
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases copy, diagnostico
 */
final readonly class CustomerBalanceService
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    public function __construct(private Connection $connection) {}

    /**
     * El saldo del cliente en una tienda: la SUMA de sus movimientos.
     *
     * Es la VERDAD: sale de los movimientos, nunca de un contador.
     */
    public function balance(int $customerId, int $storeId): string
    {
        $suma = $this->connection->table('customer_ledger_entries')
            ->where('customer_id', $customerId)
            ->where('store_id', $storeId)
            ->sum('amount');

        return $this->decimal($suma ?? '0');
    }

    /**
     * Lo que el cliente DEBE: el max(0, saldo).
     *
     * Un saldo NEGATIVO es credito a favor del cliente: no se debe nada, y la
     * deuda es cero, no un numero negativo.
     */
    public function due(int $customerId, int $storeId): string
    {
        return $this->deudaDe($this->balance($customerId, $storeId));
    }

    /**
     * Los saldos DERIVADOS de VARIOS clientes de una tienda, de una sola vez.
     *
     * La lista de clientes y el selector de la caja muestran el saldo de
     * cada uno, y derivarlos uno a uno es un N+1: una consulta por cliente
     * en cada pagina. Aqui sale de UNA consulta agrupada.
     *
     * @param  list<int>  $customerIds
     * @return array<int, array{balance: string, due: string}> Cliente => saldo y deuda.
     */
    public function balances(int $storeId, array $customerIds): array
    {
        $saldos = [];

        foreach ($customerIds as $customerId) {
            $saldos[$customerId] = ['balance' => '0.0000', 'due' => '0.0000'];
        }

        if ($saldos === []) {
            return $saldos;
        }

        $rows = $this->connection->table('customer_ledger_entries')
            ->selectRaw('customer_id, SUM(amount) as balance')
            ->where('store_id', $storeId)
            ->whereIn('customer_id', array_keys($saldos))
            ->groupBy('customer_id')
            ->get();

        foreach ($rows as $row) {
            $saldo = $this->decimal($row->balance ?? '0');

            $saldos[(int) $row->customer_id] = [
                'balance' => $saldo,
                'due' => $this->deudaDe($saldo),
            ];
        }

        return $saldos;
    }

    /**
     * El LIMITE DE CREDITO del cliente: el del MAESTRO, o `null` si no lo
     * tiene.
     *
     * El limite vive en `customers.credit_limit` y NO en la ficha de tienda:
     * es un limite del cliente, no un saldo de una tienda. Y `null` NO es un
     * limite de cero: es la AUSENCIA de limite, y un cliente sin limite no se
     * bloquea nunca.
     */
    public function creditLimit(int $customerId): ?string
    {
        $limite = $this->connection->table('customers')
            ->where('id', $customerId)
            ->value('credit_limit');

        if ($limite === null) {
            return null;
        }

        return $this->decimal($limite);
    }

    /**
     * EXIGE que la deuda que AUMENTA la venta quepa en el limite de credito.
     *
     * REGLA que fija este metodo: *el limite de credito BLOQUEA lo que
     * AUMENTA la deuda*.
     *
     *  - SIN LIMITE (`credit_limit` en `null`): no bloquea nunca;
     *  - lo que NO aumenta la deuda no bloquea nunca: una venta cobrada
     *    completa (deuda nueva = deuda actual) se cobra siempre, y un cliente
     *    que ya esta por encima de su limite puede PAGAR en efectivo, porque
     *    el pago le BAJA la deuda y bloquearlo seria una tonteria;
     *  - la deuda que se compara es la NUEVA: la deuda DERIVADA de esa tienda
     *    (no el cache) MAS lo que la venta deja sin cobrar.
     *
     * @param  string  $deuda  Lo que la venta deja SIN cobrar, como texto
     *                         decimal. Cero significa que la venta esta
     *                         cobrada entera, y no aumenta la deuda.
     *
     * @throws DomainException Cuando la deuda nueva pasa del limite.
     */
    public function assertCreditLimit(int $customerId, int $storeId, string $deuda): void
    {
        $limite = $this->creditLimit($customerId);

        if ($limite === null) {
            return;
        }

        $aumento = BigDecimal::of($this->decimal($deuda))->toScale(self::SCALE, RoundingMode::HALF_UP);

        // Lo que NO aumenta la deuda no se bloquea: una venta cobrada entera
        // deja la deuda como estaba, la tenga el cliente por encima de su
        // limite o no.
        if (! $aumento->isGreaterThan(BigDecimal::zero())) {
            return;
        }

        $actual = BigDecimal::of($this->due($customerId, $storeId))->toScale(self::SCALE, RoundingMode::HALF_UP);
        $nuevo = $actual->plus($aumento)->toScale(self::SCALE, RoundingMode::HALF_UP);
        $tope = BigDecimal::of($limite)->toScale(self::SCALE, RoundingMode::HALF_UP);

        if ($nuevo->isLessThanOrEqualTo($tope)) {
            return;
        }

        throw new DomainException(DomainErrorCode::CREDITO_LIMITE_SUPERADO, ['current' => (string) $actual, 'limit' => (string) $tope, 'balance' => (string) $nuevo]);
    }

    /**
     * Registra una VENTA del cliente y devuelve el id del movimiento.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Una venta AUMENTA lo que el cliente debe: su importe es SIEMPRE
     *     POSITIVO. El signo del llamante no decide el signo del movimiento:
     *     una venta no es un reintegro, y un reintegro se registra con su
     *     propio tipo.
     *  2. El importe es el TOTAL de la venta, no solo la parte que el
     *     cliente no pago: el libro del cliente es un MINI-LIBRO, y la venta
     *     es un hecho entero. Lo que el cliente paga se registra aparte,
     *     como cobro, y lo que queda a credito se queda como deuda.
     *  3. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El total de la venta, como texto decimal.
     * @param  string  $referenceNo  El comprobante de la venta.
     * @param  DateTimeImmutable  $entryDate  La fecha del movimiento.
     * @param  int|null  $saleId  La venta a la que se imputa el movimiento.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerSale(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        ?int $saleId = null,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->abs()
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'sale',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: $saleId,
        );
    }

    /**
     * Registra un COBRO del cliente y devuelve el id del movimiento.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Un cobro REDUCE la deuda: su importe es SIEMPRE NEGATIVO. El signo
     *     del llamante no decide el signo del movimiento: un cobro no es un
     *     reintegro, y un reintegro se registra con su propio tipo.
     *  2. El `balance_after` es el saldo DERIVADO tras el movimiento: el
     *     servicio lo RECALCULA desde los movimientos, no lo arrastra de un
     *     contador. Es la SUMA de todos los movimientos, este incluido.
     *  3. El movimiento y el refreshing del CACHE van en la MISMA
     *     transaccion: si el cobro se revierte, el cache tambien.
     *
     * @param  string  $amount  El importe cobrado, como texto decimal.
     * @param  string  $referenceNo  El comprobante del cobro.
     * @param  DateTimeImmutable  $entryDate  La fecha del movimiento.
     * @param  int|null  $saleId  La venta a la que se imputa el cobro.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerPayment(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        ?int $saleId = null,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->abs()
            ->multipliedBy('-1')
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'payment',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: $saleId,
        );
    }

    /**
     * Registra un REINTEGRO del cliente y devuelve el id del movimiento.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Un reintegro REDUCE la deuda: su importe es SIEMPRE NEGATIVO. El
     *     signo del llamante no decide el signo del movimiento: un reintegro
     *     es una devolucion, y una devolucion no es un cobro.
     *  2. El TIPO es `return`, el PROPIO: un reintegro no es un cobro, y
     *     registrarlo como `payment` seria una traza que miente sobre lo que
     *     paso. El tipo dice QUE paso; el signo, en que sentido.
     *  3. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * Y EL SALDO A FAVOR: un reintegro puede dejar al cliente con un saldo
     * NEGATIVO, y ese saldo es un CREDITO A FAVOR: no se debe nada y la
     * deuda es cero. El saldo lo soporta con su signo, y el cache tambien.
     *
     * @param  string  $amount  El importe devuelto, como texto decimal.
     * @param  string  $referenceNo  El comprobante del reintegro (la nota
     *                               de credito).
     * @param  DateTimeImmutable  $entryDate  La fecha del movimiento.
     * @param  int|null  $saleId  La venta a la que se imputa el movimiento.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerReturn(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        ?int $saleId = null,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->abs()
            ->multipliedBy('-1')
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'return',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: $saleId,
        );
    }

    /**
     * Registra un AJUSTE del credito del cliente y devuelve el id del
     * movimiento.
     *
     * REGLA que fija este metodo: *un ajuste AUMENTA lo que el cliente debe*.
     *
     *  1. El importe es POSITIVO: un ajuste lo que hace es SUMAR a la deuda
     *     (el interes de un plan de cuotas, por ejemplo). Lo que REDUCE la
     *     deuda es un cobro (`registerPayment`) o un reintegro
     *     (`registerReturn`), y cada uno con su tipo. Un ajuste con signo
     *     negativo seria una segunda forma de Cobrar, y el libro tiene una
     *     sola forma de cobrar.
     *  2. El TIPO es `adjustment`, el PROPIO: un ajuste no es una venta ni un
     *     cobro, y registrarlo con el tipo de otro seria una traza que
     *     miente sobre lo que paso.
     *  3. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El importe que se suma a la deuda, como texto
     *                          decimal.
     * @param  string  $referenceNo  El comprobante del ajuste.
     * @param  DateTimeImmutable  $entryDate  La fecha del movimiento.
     * @param  int|null  $saleId  La venta a la que se imputa el movimiento.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerAdjustment(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        ?int $saleId = null,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->abs()
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'adjustment',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: $saleId,
        );
    }

    /**
     * Registra el SALDO DE APERTURA del cliente y devuelve el id del
     * movimiento.
     *
     * REGLAS que fija este metodo:
     *
     *  1. El importe CON SU SIGNO: POSITIVO es lo que el cliente DEBE, y
     *     NEGATIVO es lo que la TIENDA le debe (el credito a favor del
     *     cliente). El signo NO se invierte: el llamante dice en que sentido
     *     esta el saldo, y el `amount` de esta tabla ya es con signo.
     *  2. El TIPO es `opening`, el PROPIO: un saldo de partida no es una
     *     venta, ni un cobro (`payment`), ni un reintegro (`return`), ni un
     *     ajuste (`adjustment`, que suma el valor ABSOLUTO y por eso no puede
     *     representar un credito a favor).
     *  3. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El saldo certificado, como texto decimal, CON su signo.
     * @param  string  $referenceNo  La traza del movimiento (el saldo que lo origina).
     * @param  DateTimeImmutable  $entryDate  La fecha del saldo.
     * @param  int  $openingBalanceId  La CERTIFICACION que origina el
     *                                 movimiento: el hecho dice de que
     *                                 certificacion viene.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerOpening(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        int $openingBalanceId,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'opening',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: null,
            openingBalanceId: $openingBalanceId,
        );
    }

    /**
     * Registra el PRESTAMO del cliente y devuelve el id del movimiento.
     *
     * REGLAS que fija este metodo:
     *
     *  1. El importe es POSITIVO: un prestamo AUMENTA lo que el cliente debe.
     *     El signo NO se invierte: el prestamo es una deuda que nace, y una
     *     deuda que nace con signo negativo seria un credito a favor del
     *     cliente (que es otra cosa, y tiene su propio tipo).
     *  2. El TIPO es `loan`, el PROPIO: un prestamo no es una venta, ni un
     *     cobro, ni un reintegro, ni un ajuste, y registrarlo con el tipo de
     *     otro seria una traza que miente sobre lo que paso.
     *  3. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El total del prestamo, como texto decimal.
     * @param  string  $referenceNo  El comprobante del prestamo.
     * @param  DateTimeImmutable  $entryDate  La fecha de negocio del prestamo.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerLoan(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->abs()
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'loan',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: null,
        );
    }

    /**
     * Registra el AJUSTE DE APERTURA del cliente y devuelve el id del
     * movimiento.
     *
     * REGLA que fija este metodo: *el ajuste es un HECHO CON SU SIGNO*.
     *
     *  1. El importe CON SU SIGNO: es el DELTA entre lo que dice la
     *     certificacion y lo que el mini-libro tiene de esa certificacion. Un
     *     delta NEGATIVO (la carga se corrigio a la baja) RESTA: el saldo del
     *     cliente es la SUMA CON SIGNO de sus movimientos, y un movimiento que
     *     guardara su magnitud (el `abs()`) dejaria al cliente debiendo mas
     *     de lo que dice el acta.
     *  2. El TIPO es `opening_adjustment`, el PROPIO: un ajuste de apertura no
     *     es una venta, ni un cobro, ni un reintegro, ni un `adjustment` (que
     *     suma el valor ABSOLUTO y por eso no puede representar una correccion
     *     a la baja), ni una `opening` (la apertura es UNA por par (tienda,
     *     entidad), y el ajuste es OTRO hecho).
     *  3. La CERTIFICACION que lo origina: el hecho dice de que certificacion
     *     viene, y sin esa referencia el corrector no sabe que ya ajusto (y la
     *     correccion no seria idempotente).
     *  4. La FECHA del movimiento es la de la CERTIFICACION (`as_of`): el
     *     ajuste corrige la cifra de ESE instante, y por eso el saldo del
     *     cliente en esa fecha es el que dice el acta.
     *  5. El `balance_after` es el saldo DERIVADO tras el movimiento, y el
     *     cache se refresca en la MISMA transaccion del movimiento.
     *
     * @param  string  $amount  El delta del ajuste, como texto decimal, CON su signo.
     * @param  string  $referenceNo  La traza del movimiento (la certificacion que lo origina).
     * @param  DateTimeImmutable  $entryDate  La fecha de la certificacion que se ajusta.
     * @param  int  $openingBalanceId  La CERTIFICACION que origina el ajuste.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    public function registerOpeningAdjustment(
        int $customerId,
        int $storeId,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        int $openingBalanceId,
    ): int {
        $importe = BigDecimal::of($this->decimal($amount))
            ->toScale(self::SCALE, RoundingMode::HALF_UP);

        return $this->registraMovimiento(
            customerId: $customerId,
            storeId: $storeId,
            type: 'opening_adjustment',
            amount: (string) $importe,
            referenceNo: $referenceNo,
            entryDate: $entryDate,
            saleId: null,
            openingBalanceId: $openingBalanceId,
        );
    }

    /**
     * La invariante del cache: coincide con el saldo DERIVADO.
     *
     * El cache puede desfasarse (un movimiento escrito fuera del servicio no
     * lo refresca); la verdad no. Por eso se COMPARA, no se supone.
     */
    public function holds(int $customerId, int $storeId): bool
    {
        $cache = $this->connection->table('customer_stores')
            ->where('customer_id', $customerId)
            ->where('store_id', $storeId)
            ->first();

        if ($cache === null) {
            return false;
        }

        $derivado = $this->balance($customerId, $storeId);

        return bccomp((string) $cache->balance, $derivado, self::SCALE) === 0
            && bccomp((string) $cache->due, $this->due($customerId, $storeId), self::SCALE) === 0;
    }

    /**
     * REGISTRA un movimiento en el libro del cliente.
     *
     * La parte COMUN de `registerSale()` y `registerPayment()`: escribir el
     * movimiento, recalcular su `balance_after` desde los movimientos y
     * refrescar el cache, todo en la MISMA transaccion. Vive aqui y no
     * duplicada en los dos metodos publicos porque el codigo que se duplica
     * DIVERGE: dos copias del cache y del `balance_after` son dos verdades.
     *
     * @throws DomainException Cuando el cliente no tiene ficha en la tienda.
     */
    private function registraMovimiento(
        int $customerId,
        int $storeId,
        string $type,
        string $amount,
        string $referenceNo,
        DateTimeImmutable $entryDate,
        ?int $saleId,
        ?int $openingBalanceId = null,
    ): int {
        return $this->connection->transaction(function () use (
            $customerId,
            $storeId,
            $type,
            $amount,
            $referenceNo,
            $entryDate,
            $saleId,
            $openingBalanceId
        ): int {
            // El credito del cliente vive en su ficha de tienda: sin ella no
            // hay donde dejar el cache del saldo.
            $this->assertFicha($customerId, $storeId);

            $entryId = (int) $this->connection->table('customer_ledger_entries')->insertGetId([
                'customer_id' => $customerId,
                'store_id' => $storeId,
                'type' => $type,
                'reference_no' => $referenceNo,
                'ref_invoice_id' => $saleId,
                'amount' => $amount,
                'entry_date' => $entryDate->format('Y-m-d'),
                // LA CERTIFICACION que lo origino: solo el movimiento de
                // apertura la tiene, y sin ella no se sabe que se aplico.
                'opening_balance_id' => $openingBalanceId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // El `balance_after` es el saldo DERIVADO tras el movimiento: se
            // recalcula DESDE los movimientos, con este ya dentro.
            $saldo = $this->balance($customerId, $storeId);

            $this->connection->table('customer_ledger_entries')
                ->where('id', $entryId)
                ->update([
                    'balance_after' => $saldo,
                    'updated_at' => now(),
                ]);

            // El cache se actualiza en la MISMA transaccion del movimiento.
            $this->refreshCache($customerId, $storeId);

            return $entryId;
        });
    }

    /**
     * Refresca el cache desde el saldo derivado.
     */
    private function refreshCache(int $customerId, int $storeId): void
    {
        $this->connection->table('customer_stores')
            ->where('customer_id', $customerId)
            ->where('store_id', $storeId)
            ->update([
                'balance' => $this->balance($customerId, $storeId),
                'due' => $this->due($customerId, $storeId),
                'updated_at' => now(),
            ]);
    }

    /**
     * La DEUDA que corresponde a un saldo: el max(0, saldo).
     *
     * Un saldo NEGATIVO es credito a favor del cliente: no se debe nada, y la
     * deuda es cero, no un numero negativo.
     */
    private function deudaDe(string $saldo): string
    {
        $balance = BigDecimal::of($saldo);

        return $balance->isNegative()
            ? (string) BigDecimal::zero()->toScale(self::SCALE, RoundingMode::HALF_UP)
            : (string) $balance;
    }

    /**
     * El cliente tiene ficha en la tienda.
     *
     * @throws DomainException Cuando no la tiene.
     */
    private function assertFicha(int $customerId, int $storeId): void
    {
        $existe = $this->connection->table('customer_stores')
            ->where('customer_id', $customerId)
            ->where('store_id', $storeId)
            ->exists();

        if (! $existe) {
            throw new DomainException(DomainErrorCode::CREDITO_SIN_FICHA, ['customer' => (int) $customerId, 'store' => (int) $storeId]);
        }
    }

    /**
     * Normaliza un importe a la escala de la columna.
     *
     * El importe llega como TEXTO decimal y sale como TEXTO decimal con 4
     * decimales. Un `float` se RECHAZA: un flotante no es dinero.
     *
     * @throws DomainException Cuando el importe no es un numero decimal.
     */
    private function decimal(mixed $value): string
    {
        if (is_float($value)) {
            throw new DomainException(DomainErrorCode::CREDITO_DIAGNOSTICO_IMPORTE_NO_TEXTO, [
                'detail' => 'El importe del credito debe ser un texto decimal, nunca un float.',
            ]);
        }

        $amount = is_string($value) ? trim($value) : (string) $value;

        if (preg_match('/^-?\d+(\.\d+)?$/', $amount) !== 1) {
            throw new DomainException(DomainErrorCode::CREDITO_IMPORTE_NO_NUMERO, [
                'amount' => $amount,
            ]);
        }

        return (string) BigDecimal::of($amount)->toScale(self::SCALE, RoundingMode::HALF_UP);
    }
}
