<?php

namespace App\Domain\Loan;

use App\Domain\Accounting\CashRegisterService;
use App\Domain\Accounting\LedgerWriter;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Credit\CustomerPaymentService;
use App\Domain\Credit\QuotaSchedule;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Pos\PosAmount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * El DOMINIO del prestamo: el credito que la tienda concede a un cliente.
 *
 * REGLA que fija esta clase: *un prestamo NO es una venta y NO es un plan de
 * cuotas de una venta*. El prestamo es un CREDITO PROPIO: el dinero SALE de la
 * caja (al activarlo) y VUELVE (al cobrarlo), y su deuda vive en el LIBRO DEL
 * CLIENTE (ADR-0008).
 *
 * Y POR QUE ESTA CLASE ESTA EN EL DOMINIO, Y NO EN EL BORDE: las reglas de un
 * prestamo son REGLAS DE NEGOCIO, y las reglas de negocio viven aqui:
 *
 *  - EL INTERES ES SIMPLE y se calcula en el SERVIDOR: `total = principal +
 *    principal x porcentaje / 100`. Y la aritmetica la reparte `QuotaSchedule`,
 *    la MISMA clase que reparte las cuotas del plan de una venta a credito.
 *  - EL TOTAL NO ES UNA COLUMNA: se calcula, porque guardar un importe
 *    derivado es duplicar un dato que se desincroniza del que lo produce.
 *  - EL PRESTAMO NACE EN BORRADOR: el dinero todavia no ha salido de la caja,
 *    y el papel se puede cerrar sin que pase nada (el estado dice lo que se
 *    puede hacer: `LoanStatus`).
 *  - LA TIENDA ES PARTE DE LA IDENTIDAD: un prestamo es de una tienda, y el
 *    cajero de otra no lo ve ni lo puede cobrar.
 *
 * Y LO QUE NO HACE, Y POR QUE:
 *
 *  - NO COBRA EN EL ALTA: el alta es el PACTO. El dinero sale de la caja
 *    cuando el prestamo se ACTIVA (un acto aparte, con su permiso y su
 *    asiento), y hasta entonces no hay caja que mover.
 *  - NO ESCRIBE ASIENTOS AL CONCEDER: un acuerdo no es un hecho contable.
 *  - NO BORRA: un prestamo se cancela, con su motivo.
 *
 * Los importes viajan como TEXTO decimal (`'120.0000'`), nunca como float.
 *
 * Y SUS FRASES SON COPY DE PANTALLA: las ve la persona en la pantalla del
 * prestamo (el cliente que no es de la tienda, el principal que no es
 * positivo, el numero de cuotas que no vale).
 *
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico (y vive en el `detail` del codigo).
 *
 * @frases copy, diagnostico
 */
final readonly class LoanService
{
    /** La escala de las columnas: `numeric(25,4)`. */
    private const SCALE = 4;

    public function __construct(
        private Connection $connection,
        private CustomerBalanceService $balances,
        private CustomerPaymentService $payments,
        private LedgerWriter $ledger,
    ) {}

    /**
     * CONCEDE el prestamo: el pacto, con su numero de cuotas y su calendario.
     *
     * REGLAS que fija este metodo:
     *
     *  1. El CLIENTE tiene que ser cliente de ESTA TIENDA: el credito del
     *     cliente es por tienda, y un prestamo a un cliente de otra tienda no
     *     se puede cobrar.
     *  2. El PRINCIPAL tiene que ser POSITIVO: un prestamo de cero no es un
     *     prestamo.
     *  3. El INTERES tiene que ser un numero decimal, y no puede ser NEGATIVO:
     *     un recargo negativo es un descuento, y eso es otra cosa.
     *  4. Las CUOTAS tienen que ser al menos UNA: sin cuotas no hay calendario
     *     que repartir.
     *  5. El PRESTAMO y su CALENDARIO se escriben en UNA transaccion: un
     *     prestamo sin sus cuotas no es un prestamo.
     *  6. El prestamo NACE EN BORRADOR: el dinero sale de la caja cuando se
     *     ACTIVA, y no antes.
     *
     * @throws DomainException Cuando el prestamo no se puede conceder.
     */
    public function grant(LoanInput $input): LoanOutcome
    {
        if ($input->customerId <= 0) {
            throw new DomainException(DomainErrorCode::LOAN_SIN_CLIENTE, []);
        }

        $this->exigeElClienteDeLaTienda($input->storeId, $input->customerId);

        $principal = $this->decimal($input->principal);

        if ($principal === null) {
            throw new DomainException(DomainErrorCode::LOAN_IMPORTE_NO_NUMERO, [
                'amount' => $input->principal,
            ]);
        }

        if ($principal->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw new DomainException(DomainErrorCode::LOAN_PRINCIPAL_NO_POSITIVO, [
                'principal' => $input->principal,
            ]);
        }

        $interes = $this->decimal($input->interestPercentage);

        if ($interes === null) {
            throw new DomainException(DomainErrorCode::LOAN_INTERES_NO_NUMERO, [
                'interest' => $input->interestPercentage,
            ]);
        }

        if ($interes->isNegative()) {
            throw new DomainException(DomainErrorCode::LOAN_INTERES_NEGATIVO, [
                'interest' => $input->interestPercentage,
            ]);
        }

        if ($input->installmentCount < 1) {
            throw new DomainException(DomainErrorCode::LOAN_SIN_CUOTAS, [
                'count' => $input->installmentCount,
            ]);
        }

        // LA ARITMETICA no se reimplementa: la reparte `QuotaSchedule`.
        $calculo = QuotaSchedule::of(
            (string) $principal,
            (string) $interes,
            $input->installmentCount,
        );

        return $this->connection->transaction(function () use ($input, $calculo): LoanOutcome {
            $loanId = (int) $this->connection->table('loans')->insertGetId([
                'store_id' => $input->storeId,
                'customer_id' => $input->customerId,
                // QUIEN CONCEDE el prestamo: una persona, no el texto libre
                // del legacy.
                'loan_from' => $input->loanFrom,
                'reference_no' => $input->referenceNo,
                'principal' => $calculo->principal(),
                'interest_percentage' => $calculo->interestPercentage(),
                'installment_count' => $calculo->count(),
                // El dia del PACTO: el dia de negocio de la tienda.
                'date' => $input->businessDate,
                // El prestamo NACE en borrador: el dinero sale de la caja al
                // activarlo, y no antes.
                'status' => LoanStatus::Draft->value,
                'notes' => $input->notes,
                // QUIEN REGISTRA el prestamo: la traza de la escritura.
                'created_by' => $input->actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // EL CALENDARIO: las cuotas del prestamo, con su vencimiento.
            $filas = [];

            foreach ($calculo->quotas() as $indice => $importe) {
                $numero = $indice + 1;

                $filas[] = [
                    'loan_id' => $loanId,
                    'number' => $numero,
                    'due_date' => $this->vencimiento($input->businessDate, $numero),
                    'amount' => $importe,
                    'paid_amount' => '0.0000',
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $this->connection->table('loan_schedules')->insert($filas);

            // LA REFERENCIA: la que se le da, o una que la tienda puede
            // CITAR. Un prestamo sin referencia no se puede nombrar en una
            // traza, y una traza sin nombre no se puede defender.
            $referencia = $input->referenceNo === null || trim($input->referenceNo) === ''
                ? 'PREST-'.$loanId
                : trim($input->referenceNo);

            if ($referencia !== ($input->referenceNo ?? '')) {
                $this->connection->table('loans')->where('id', $loanId)->update([
                    'reference_no' => $referencia,
                    'updated_at' => now(),
                ]);
            }

            return new LoanOutcome(
                loanId: $loanId,
                status: LoanStatus::Draft->value,
                customerId: $input->customerId,
                businessDate: $input->businessDate,
                principal: $calculo->principal(),
                interest: $calculo->interest(),
                total: $calculo->total(),
                installmentCount: $calculo->count(),
                quota: $calculo->quota(),
                referenceNo: $referencia,
            );
        });
    }

    /**
     * ACTIVA el prestamo: el dinero SALE de la caja.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Solo se ACTIVA un prestamo en BORRADOR: el activo ya tiene el
     *     dinero fuera, el pagado ya esta saldado y el cancelado ya esta
     *     cerrado. El estado dice lo que se puede hacer (`LoanStatus`).
     *  2. LA CAJA DEL DIA tiene que estar ABIERTA: el dinero sale de ella, y
     *     un movimiento de una caja que no existe mueve un saldo que no hay.
     *  3. LA DEUDA DEL CLIENTE SUBE el total: el prestamo es una deuda que
     *     nace, y el libro del cliente lo registra con su propio tipo (`loan`).
     *  4. EL ASIENTO es de tipo `loan`: la cartera debita el total (la deuda
     *     es real), la caja acredita el principal (el dinero sale) y los
     *     ingresos acreditan el interes (lo que la tienda gana). Los tres
     *     importes van en POSITIVO: el signo lo lleva la cuenta.
     *  5. El prestamo, el movimiento del cliente y el asiento se escriben en
     *     la MISMA transaccion: un prestamo sin su deuda, o una deuda sin su
     *     prestamo, son dos hechos a medias.
     *
     * @param  int  $loanId  El prestamo que se activa.
     * @param  int  $storeId  La TIENDA del prestamo.
     * @param  DateTimeImmutable  $businessDate  La FECHA DE NEGOCIO del movimiento.
     * @param  DateTimeImmutable  $occurredAt  El instante del movimiento.
     * @param  array<string, string>  $accounts  El plan de cuentas: rol => codigo.
     * @param  int|null  $actorId  Quien da el dinero.
     *
     * @throws DomainException Cuando el prestamo no se puede activar.
     */
    public function activate(
        int $loanId,
        int $storeId,
        DateTimeImmutable $businessDate,
        DateTimeImmutable $occurredAt,
        array $accounts,
        ?int $actorId = null,
    ): LoanOutcome {
        $prestamo = $this->prestamoDeLaTienda($loanId, $storeId);

        $estado = LoanStatus::tryFrom((string) $prestamo->status);

        if ($estado === LoanStatus::Active) {
            throw new DomainException(DomainErrorCode::LOAN_YA_ACTIVO, [
                'loan' => $loanId,
            ]);
        }

        if ($estado === null || ! $estado->esActivable()) {
            throw new DomainException(DomainErrorCode::LOAN_NO_ACTIVABLE, [
                'loan' => $loanId,
                'status' => (string) $prestamo->status,
            ]);
        }

        $caja = $this->cuenta($storeId, $accounts, 'cash');
        $cartera = $this->cuenta($storeId, $accounts, 'receivable');

        $calculo = QuotaSchedule::of(
            (string) $prestamo->principal,
            (string) $prestamo->interest_percentage,
            (int) $prestamo->installment_count,
        );

        // EL INTERES es ingreso SOLO si lo hay: una linea a cero no es una
        // linea contable, y el libro no admite lineas a cero. Asi que la
        // cuenta de ingresos solo se pide cuando hay interes que reconocer.
        $lineas = [
            ['account' => $cartera, 'debit' => $calculo->total(), 'credit' => '0'],
            ['account' => $caja, 'debit' => '0', 'credit' => $calculo->principal()],
        ];

        if ($calculo->interest() !== '0.0000') {
            $lineas[] = [
                'account' => $this->cuenta($storeId, $accounts, 'revenue'),
                'debit' => '0',
                'credit' => $calculo->interest(),
            ];
        }

        // EL DINERO SALE DE LA CAJA: la caja del dia tiene que estar ABIERTA.
        (new CashRegisterService($this->connection))->registerFor($storeId, $businessDate);

        return $this->connection->transaction(function () use (
            $prestamo,
            $loanId,
            $storeId,
            $calculo,
            $businessDate,
            $occurredAt,
            $lineas,
            $actorId
        ): LoanOutcome {
            // 1. EL PRESTAMO pasa a ACTIVO. Y LA ESCRITURA ES CONDICIONAL: la
            //    UPDATE solo afecta a un prestamo que sigue en borrador. Dos
            //    personas que activen el mismo prestamo NO pueden dar el
            //    dinero dos veces: la segunda espera al bloqueo de la primera,
            //    ve que ya esta activo y falla.
            $afectadas = $this->connection->table('loans')
                ->where('id', $loanId)
                ->where('store_id', $storeId)
                ->where('status', LoanStatus::Draft->value)
                ->update([
                    'status' => LoanStatus::Active->value,
                    'activated_at' => $occurredAt,
                    'activated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($afectadas === 0) {
                throw new DomainException(DomainErrorCode::LOAN_YA_ACTIVO, [
                    'loan' => $loanId,
                ]);
            }

            // 2. LA DEUDA DEL CLIENTE: el prestamo sube lo que el cliente debe,
            //    y el libro del cliente lo registra con su propio tipo.
            $this->balances->registerLoan(
                customerId: (int) $prestamo->customer_id,
                storeId: $storeId,
                amount: $calculo->total(),
                referenceNo: (string) $prestamo->reference_no,
                entryDate: $businessDate,
            );

            // 3. EL ASIENTO: la cartera debita el total (la deuda es real), la
            //    caja acredita el principal (el dinero sale) y los ingresos
            //    acreditan el interes (lo que la tienda gana).
            $this->ledger->write(
                entryType: 'loan',
                storeId: $storeId,
                occurredAt: $occurredAt,
                businessDate: $businessDate,
                lines: $lineas,
                referenceType: 'loan',
                referenceId: $loanId,
                actorId: $actorId,
                description: 'Prestamo '.(string) $prestamo->reference_no,
            );

            return new LoanOutcome(
                loanId: $loanId,
                status: LoanStatus::Active->value,
                customerId: (int) $prestamo->customer_id,
                businessDate: $businessDate->format('Y-m-d'),
                principal: $calculo->principal(),
                interest: $calculo->interest(),
                total: $calculo->total(),
                installmentCount: $calculo->count(),
                quota: $calculo->quota(),
                referenceNo: (string) $prestamo->reference_no,
            );
        });
    }

    /**
     * COBRA el prestamo: el dinero ENTRA en la caja.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Solo se COBRA un prestamo ACTIVO: un borrador no ha dado el dinero
     *     (cobrarlo seria inventarse una deuda), un pagado ya esta saldado y
     *     un cancelado se cerro antes de que el dinero saliera.
     *  2. EL PAGO NO PUEDE SER MAS que lo que el prestamo debe: el legacy lo
     *     cobraba de mas porque comparaba contra un saldo leido antes y sin
     *     transaccion (su P0 #19). Aqui el prestamo se BLOQUEA y el pendiente
     *     se lee DENTRO de la transaccion del cobro.
     *  3. EL DINERO ENTRA A LA CAJA: el cobro exige la caja del dia ABIERTA,
     *     con el mismo criterio que el gasto en efectivo.
     *  4. EL COBRO es el camino de siempre (`CustomerPaymentService`): el
     *     movimiento del libro del cliente y el asiento `sale_payment`, en la
     *     MISMA transaccion que el cobro del prestamo.
     *  5. EL PAGO SE APLICA A LAS CUOTAS MAS ANTIGUAS PRIMERO, y el prestamo
     *     queda SALDADO cuando no queda nada pendiente.
     *
     * @param  int  $loanId  El prestamo que se cobra.
     * @param  int  $storeId  La TIENDA del prestamo.
     * @param  string  $amount  El importe cobrado, como texto decimal.
     * @param  DateTimeImmutable  $businessDate  La FECHA DE NEGOCIO del cobro.
     * @param  DateTimeImmutable  $occurredAt  El instante del cobro.
     * @param  array<string, string>  $accounts  El plan de cuentas: rol => codigo.
     * @param  int|null  $actorId  Quien cobra.
     *
     * @throws DomainException Cuando el prestamo no se puede cobrar.
     */
    public function collect(
        int $loanId,
        int $storeId,
        string $amount,
        DateTimeImmutable $businessDate,
        DateTimeImmutable $occurredAt,
        array $accounts,
        ?int $actorId = null,
    ): LoanPaymentOutcome {
        $prestamo = $this->prestamoDeLaTienda($loanId, $storeId);

        $estado = LoanStatus::tryFrom((string) $prestamo->status);

        if ($estado === LoanStatus::Paid) {
            throw new DomainException(DomainErrorCode::LOAN_YA_PAGADO, [
                'loan' => $loanId,
            ]);
        }

        if ($estado === LoanStatus::Cancelled) {
            throw new DomainException(DomainErrorCode::LOAN_CANCELADO, [
                'loan' => $loanId,
            ]);
        }

        if ($estado === null || ! $estado->esCobrable()) {
            throw new DomainException(DomainErrorCode::LOAN_NO_COBRABLE, [
                'loan' => $loanId,
                'status' => (string) $prestamo->status,
            ]);
        }

        $importe = $this->decimal($amount);

        if ($importe === null) {
            throw new DomainException(DomainErrorCode::LOAN_IMPORTE_NO_NUMERO, [
                'amount' => $amount,
            ]);
        }

        if ($importe->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw new DomainException(DomainErrorCode::LOAN_PAGO_NO_POSITIVO, [
                'amount' => $amount,
            ]);
        }

        // EL DINERO ENTRA A LA CAJA: la caja del dia tiene que estar ABIERTA.
        // Se comprueba ANTES de escribir nada, como el gasto en efectivo.
        (new CashRegisterService($this->connection))->registerFor($storeId, $businessDate);

        return $this->connection->transaction(function () use (
            $prestamo,
            $loanId,
            $storeId,
            $importe,
            $businessDate,
            $occurredAt,
            $accounts,
            $actorId
        ): LoanPaymentOutcome {
            // 1. EL PRESTAMO, BLOQUEADO: dos cajas que cobren el mismo
            //    prestamo tienen que serializarse, o las dos leen el mismo
            //    pendiente y las dos lo cobran.
            $this->prestamoBloqueado($loanId, $storeId);

            // 2. EL PAGO NO PUEDE SER MAS que lo que el prestamo debe.
            $pendiente = $this->pendienteDelPrestamo($loanId);

            if ($importe->isGreaterThan($pendiente)) {
                throw new DomainException(DomainErrorCode::LOAN_PAGO_EXCEDE_EL_SALDO, [
                    'amount' => (string) $importe,
                    'due' => (string) $pendiente,
                    'loan' => $loanId,
                ]);
            }

            // 3. EL COBRO: el camino de siempre (el libro del cliente y el
            //    asiento `sale_payment`), en la MISMA transaccion.
            $entryId = $this->payments->collect(
                customerId: (int) $prestamo->customer_id,
                storeId: $storeId,
                amount: (string) $importe,
                referenceNo: (string) $prestamo->reference_no,
                entryDate: $businessDate,
                accounts: $accounts,
                actorId: $actorId,
                occurredAt: $occurredAt,
            );

            // 4. EL COBRO DEL PRESTAMO: la fila del pago, con quien lo recogio.
            $paymentId = (int) $this->connection->table('loan_payments')->insertGetId([
                'loan_id' => $loanId,
                'store_id' => $storeId,
                'amount' => (string) $importe,
                'date' => $businessDate->format('Y-m-d'),
                'reference_no' => (string) $prestamo->reference_no,
                'created_by' => $actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 5. LAS CUOTAS: el pago se aplica a las MAS ANTIGUAS primero.
            $this->aplicaElPagoALasCuotas($loanId, $importe);

            // 6. EL ESTADO: si no queda pendiente, el prestamo esta SALDADO.
            $saldado = $this->pendienteDelPrestamo($loanId)->isLessThanOrEqualTo(BigDecimal::zero());

            $this->connection->table('loans')
                ->where('id', $loanId)
                ->where('store_id', $storeId)
                ->update([
                    'status' => $saldado ? LoanStatus::Paid->value : LoanStatus::Active->value,
                    'paid_at' => $saldado ? $occurredAt : null,
                    'updated_at' => now(),
                ]);

            return new LoanPaymentOutcome(
                loanId: $loanId,
                paymentId: $paymentId,
                amount: (string) $importe,
                status: $saldado ? LoanStatus::Paid->value : LoanStatus::Active->value,
                balance: $this->balances->balance((int) $prestamo->customer_id, $storeId),
                due: $this->balances->due((int) $prestamo->customer_id, $storeId),
            );
        });
    }

    /**
     * LEE el prestamo: su calendario, sus cobros y lo que debe.
     *
     * REGLA que fija este metodo: *el prestamo se lee con SU CALENDARIO*. Las
     * cuotas que devuelve son las que se van a cobrar, y lo pendiente se
     * DERIVA de ellas: no hay un contador guardado.
     *
     * @return array<string, mixed>
     *
     * @throws DomainException Cuando el prestamo no existe (o es de otra
     *                         tienda).
     */
    public function read(int $loanId, int $storeId): array
    {
        $prestamo = $this->prestamoDeLaTienda($loanId, $storeId);

        $cuotas = $this->cuotas($loanId);

        $total = '0.0000';
        $cobrado = '0.0000';

        foreach ($cuotas as $cuota) {
            $total = (string) PosAmount::decimal($total)
                ->plus(PosAmount::decimal($cuota['amount']))
                ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);

            $cobrado = (string) PosAmount::decimal($cobrado)
                ->plus(PosAmount::decimal($cuota['paid_amount']))
                ->toScale(PosAmount::SCALE, RoundingMode::HALF_UP);
        }

        return array_merge($this->resumen($prestamo), [
            'quotas' => $cuotas,
            'payments' => $this->pagos($loanId),
            'total' => $total,
            'paid' => $cobrado,
            // LO QUE DEBE: solo el prestamo ACTIVO debe, y debe lo que le
            // queda de su total (un borrador todavia no ha dado el dinero).
            'due' => (string) $prestamo->status === LoanStatus::Active->value
                ? PosAmount::text(PosAmount::decimal($total)->minus(PosAmount::decimal($cobrado)))
                : '0.0000',
        ]);
    }

    /**
     * LOS PRESTAMOS de la tienda: los que se ven en el backoffice.
     *
     * REGLA que fija este metodo: *los prestamos cancelados tambien se ven*.
     * Un prestamo cancelado es un hecho, y un hecho que no se puede consultar
     * no se puede defender. La lista trae TODOS, y el filtro por estado es lo
     * que acota.
     *
     * @return list<array<string, mixed>>
     */
    public function loans(int $storeId, ?string $status = null): array
    {
        // Los TOTALES van en la MISMA consulta (una subconsulta agrupada): la
        // pantalla no puede pagar N+1 consultas para enseñar una lista.
        $totales = $this->connection->table('loan_schedules')
            ->selectRaw('loan_id, COALESCE(SUM(amount), 0) AS total, COALESCE(SUM(paid_amount), 0) AS paid')
            ->groupBy('loan_id');

        $consulta = $this->connection->table('loans')
            ->join('customers', 'customers.id', '=', 'loans.customer_id')
            ->leftJoinSub($totales, 'cuotas', function ($join) {
                $join->on('cuotas.loan_id', '=', 'loans.id');
            })
            ->where('loans.store_id', $storeId)
            ->orderByDesc('loans.id');

        if ($status !== null) {
            $consulta->where('loans.status', $status);
        }

        $filas = $consulta->get([
            'loans.id as id',
            'loans.reference_no as reference_no',
            'loans.status as status',
            'loans.customer_id as customer_id',
            'customers.name as customer_name',
            'loans.principal as principal',
            'loans.interest_percentage as interest_percentage',
            'loans.installment_count as installment_count',
            'loans.date as date',
            'loans.notes as notes',
            'loans.created_at as created_at',
            'cuotas.total as total',
            'cuotas.paid as paid',
        ]);

        $prestamos = [];

        foreach ($filas as $fila) {
            $prestamos[] = $this->resumen($fila);
        }

        return $prestamos;
    }

    /**
     * CANCELA el prestamo: el papel se cierra, con su motivo.
     *
     * REGLAS que fija este metodo:
     *
     *  1. Solo se CANCELA un prestamo en BORRADOR: un prestamo ACTIVO ya tiene
     *     el dinero fuera de la caja, y ese hecho no se cierra, se COBRA (si el
     *     cliente devuelve el dinero, eso es un pago).
     *  2. EL MOTIVO ES OBLIGATORIO: un prestamo cerrado sin motivo es un
     *     prestamo que nadie sabe por que se cerro.
     *  3. NO SE BORRA: el prestamo se MARCA, con su motivo y con quien lo
     *     cancelo.
     *
     * @param  int  $loanId  El prestamo que se cancela.
     * @param  int  $storeId  La TIENDA del prestamo.
     * @param  string  $reason  El motivo de la cancelacion.
     * @param  int|null  $actorId  Quien cancela.
     *
     * @throws DomainException Cuando el prestamo no se puede cancelar.
     */
    public function cancel(int $loanId, int $storeId, string $reason, ?int $actorId = null): void
    {
        $motivo = trim($reason);

        if ($motivo === '') {
            throw new DomainException(DomainErrorCode::LOAN_CANCELACION_SIN_MOTIVO, [
                'loan' => $loanId,
            ]);
        }

        $prestamo = $this->prestamoDeLaTienda($loanId, $storeId);

        $estado = LoanStatus::tryFrom((string) $prestamo->status);

        if ($estado === null || ! $estado->esCancelable()) {
            throw new DomainException(DomainErrorCode::LOAN_NO_CANCELABLE, [
                'loan' => $loanId,
                'status' => (string) $prestamo->status,
            ]);
        }

        // LA ESCRITURA ES CONDICIONAL: la UPDATE solo afecta a un prestamo que
        // sigue en borrador. Dos personas que cancelen el mismo prestamo NO
        // pueden escribir dos cancelaciones.
        $afectadas = $this->connection->table('loans')
            ->where('id', $loanId)
            ->where('store_id', $storeId)
            ->where('status', LoanStatus::Draft->value)
            ->update([
                'status' => LoanStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancelled_by' => $actorId,
                'cancel_reason' => mb_substr($motivo, 0, 2000),
                'updated_at' => now(),
            ]);

        if ($afectadas === 0) {
            throw new DomainException(DomainErrorCode::LOAN_NO_CANCELABLE, [
                'loan' => $loanId,
                'status' => (string) $prestamo->status,
            ]);
        }
    }

    /**
     * LAS CUOTAS del prestamo, con su vencimiento y lo cobrado de cada una.
     *
     * @return list<array<string, mixed>>
     */
    private function cuotas(int $loanId): array
    {
        $filas = $this->connection->table('loan_schedules')
            ->where('loan_id', $loanId)
            ->orderBy('number')
            ->get();

        $cuotas = [];

        foreach ($filas as $fila) {
            $cuotas[] = [
                'id' => (int) $fila->id,
                'number' => (int) $fila->number,
                'due_date' => (string) $fila->due_date,
                'amount' => PosAmount::text($fila->amount),
                'paid_amount' => PosAmount::text($fila->paid_amount),
                'status' => (string) $fila->status,
            ];
        }

        return $cuotas;
    }

    /**
     * LOS COBROS del prestamo: el dinero que ha entrado, y quien lo recogio.
     *
     * @return list<array<string, mixed>>
     */
    private function pagos(int $loanId): array
    {
        $filas = $this->connection->table('loan_payments')
            ->where('loan_id', $loanId)
            ->orderByDesc('id')
            ->get();

        $pagos = [];

        foreach ($filas as $fila) {
            $pagos[] = [
                'id' => (int) $fila->id,
                'amount' => PosAmount::text($fila->amount),
                'date' => (string) $fila->date,
                'reference_no' => $fila->reference_no === null ? null : (string) $fila->reference_no,
                'created_by' => $fila->created_by === null ? null : (int) $fila->created_by,
                'created_at' => (string) $fila->created_at,
            ];
        }

        return $pagos;
    }

    /**
     * EL RESUMEN del prestamo: lo que la pantalla necesita.
     *
     * @return array<string, mixed>
     */
    private function resumen(object $fila): array
    {
        $total = isset($fila->total) && $fila->total !== null ? PosAmount::text($fila->total) : '0.0000';
        $cobrado = isset($fila->paid) && $fila->paid !== null ? PosAmount::text($fila->paid) : '0.0000';

        // LO QUE DEBE: un prestamo en BORRADOR todavia no ha dado el dinero
        // (nadie debe nada), y uno pagado o cancelado ya no debe nada. Solo el
        // ACTIVO debe, y debe lo que le queda de su total.
        $estado = (string) $fila->status;
        $debe = $estado === LoanStatus::Active->value
            ? PosAmount::text(PosAmount::decimal($total)->minus(PosAmount::decimal($cobrado)))
            : '0.0000';

        return [
            'id' => (int) $fila->id,
            'reference_no' => $fila->reference_no === null ? null : (string) $fila->reference_no,
            'status' => $estado,
            'customer_id' => (int) $fila->customer_id,
            'customer_name' => isset($fila->customer_name) ? (string) $fila->customer_name : null,
            'principal' => PosAmount::text($fila->principal),
            'interest_percentage' => PosAmount::text($fila->interest_percentage),
            'installment_count' => (int) $fila->installment_count,
            'date' => (string) $fila->date,
            'notes' => $fila->notes === null ? null : (string) $fila->notes,
            'created_at' => (string) $fila->created_at,
            'total' => $total,
            'paid' => $cobrado,
            'due' => $debe,
        ];
    }

    /**
     * EL PRESTAMO, BLOQUEADO para escribir.
     *
     * Y POR SE BLOQUEA: el pendiente del prestamo se gasta a la vez, y dos cajas
     * que cobren el mismo prestamo tienen que serializarse. Sin el bloqueo,
     * las dos leen el mismo pendiente y las dos lo cobran (el P0 #19 del
     * legacy).
     *
     * @throws DomainException Cuando el prestamo no existe.
     */
    private function prestamoBloqueado(int $loanId, int $storeId): object
    {
        $prestamo = $this->connection->table('loans')
            ->where('id', $loanId)
            ->where('store_id', $storeId)
            ->lockForUpdate()
            ->first();

        if ($prestamo === null) {
            throw new DomainException(DomainErrorCode::LOAN_INEXISTENTE, [
                'loan' => $loanId,
                'store' => $storeId,
            ]);
        }

        return $prestamo;
    }

    /**
     * LO QUE EL PRESTAMO DEBE: el total de sus cuotas menos lo cobrado.
     *
     * Y SE DERIVA: no hay un contador guardado, y el pendiente sale de las
     * cuotas (las mismas que se repartieron al conceder el prestamo).
     */
    private function pendienteDelPrestamo(int $loanId): BigDecimal
    {
        $total = BigDecimal::zero();
        $cobrado = BigDecimal::zero();

        foreach ($this->connection->table('loan_schedules')->where('loan_id', $loanId)->get() as $cuota) {
            $total = $total->plus(BigDecimal::of((string) $cuota->amount));
            $cobrado = $cobrado->plus(BigDecimal::of((string) $cuota->paid_amount));
        }

        return $total->minus($cobrado)->toScale(self::SCALE, RoundingMode::HALF_UP);
    }

    /**
     * APLICA el pago a las CUOTAS mas antiguas primero.
     *
     * Y UNA CUOTA PARCIALmente cobrada sigue pendiente: la cuota esta cobrada
     * cuando lo cobrado de ella es todo lo que debia.
     */
    private function aplicaElPagoALasCuotas(int $loanId, BigDecimal $importe): void
    {
        $restante = $importe;

        $cuotas = $this->connection->table('loan_schedules')
            ->where('loan_id', $loanId)
            ->where('status', '!=', 'paid')
            ->orderBy('number')
            ->get();

        foreach ($cuotas as $cuota) {
            if ($restante->isLessThanOrEqualTo(BigDecimal::zero())) {
                return;
            }

            $debe = BigDecimal::of((string) $cuota->amount);
            $cobrado = BigDecimal::of((string) $cuota->paid_amount);

            $pendiente = $debe->minus($cobrado);

            if ($pendiente->isLessThan($restante)) {
                $aplicado = $pendiente;
            } else {
                $aplicado = $restante;
            }

            $nuevo = $cobrado->plus($aplicado);

            $this->connection->table('loan_schedules')
                ->where('id', $cuota->id)
                ->where('loan_id', $loanId)
                ->update([
                    'paid_amount' => (string) $nuevo->toScale(self::SCALE, RoundingMode::HALF_UP),
                    'status' => $nuevo->compareTo($debe) === 0 ? 'paid' : 'pending',
                    'updated_at' => now(),
                ]);

            $restante = $restante->minus($aplicado);
        }
    }

    /**
     * El PRESTAMO de la TIENDA: el que se busca es el de la tienda ACTIVA.
     *
     * Y POR QUE LA TIENDA ENTRA EN LA BUSQUEDA: un prestamo es de una tienda,
     * y el cajero de otra no lo ve ni lo puede cobrar. Para el que pregunta,
     * un prestamo de otra tienda NO EXISTE.
     *
     * @throws DomainException Cuando el prestamo no existe.
     */
    private function prestamoDeLaTienda(int $loanId, int $storeId): object
    {
        $prestamo = $this->connection->table('loans')
            ->leftJoin('customers', 'customers.id', '=', 'loans.customer_id')
            ->where('loans.id', $loanId)
            ->where('loans.store_id', $storeId)
            ->first([
                'loans.id as id',
                'loans.store_id as store_id',
                'loans.customer_id as customer_id',
                'customers.name as customer_name',
                'loans.reference_no as reference_no',
                'loans.principal as principal',
                'loans.interest_percentage as interest_percentage',
                'loans.installment_count as installment_count',
                'loans.date as date',
                'loans.status as status',
                'loans.notes as notes',
                'loans.created_at as created_at',
            ]);

        if ($prestamo === null) {
            throw new DomainException(DomainErrorCode::LOAN_INEXISTENTE, [
                'loan' => $loanId,
                'store' => $storeId,
            ]);
        }

        return $prestamo;
    }

    /**
     * La cuenta contable de un rol del plan de cuentas.
     *
     * Sin ella el prestamo NO se activa: un prestamo sin su asiento deja al
     * cliente con una deuda que el libro de la tienda no conoce, y eso es
     * PEOR que un prestamo que no se puede activar.
     *
     * @param  array<string, string>  $accounts
     *
     * @throws DomainException Cuando el plan de cuentas no declara la cuenta.
     */
    private function cuenta(int $storeId, array $accounts, string $role): string
    {
        $codigo = $accounts[$role] ?? null;

        if ($codigo === null || trim($codigo) === '') {
            throw new DomainException(DomainErrorCode::LOAN_SIN_CUENTA_ROL, [
                'store' => $storeId,
                'role' => $role,
            ]);
        }

        return trim($codigo);
    }

    /**
     * El VENCIMIENTO de la cuota `n`: un mes despues del prestamo, y un mes
     * despues de la anterior.
     *
     * Y LA CADENCIA es MENSUAL, la misma que declara el plan de cuotas de una
     * venta a credito, y no se desborda: una cuota que vence el 31 de enero
     * vence el 28 (o 29) de febrero, y no el 3 de marzo.
     */
    private function vencimiento(string $businessDate, int $numero): string
    {
        return CarbonImmutable::parse($businessDate)
            ->addMonthsNoOverflow($numero)
            ->format('Y-m-d');
    }

    /**
     * El CLIENTE del prestamo tiene que ser cliente de ESTA TIENDA.
     *
     * Y POR QUE: el credito del cliente es por tienda, y un prestamo a un
     * cliente que no tiene ficha en la tienda no se puede cobrar.
     *
     * @throws DomainException Cuando el cliente no existe o no es de la
     *                         tienda.
     */
    private function exigeElClienteDeLaTienda(int $storeId, int $customerId): void
    {
        $existe = $this->connection->table('customers')
            ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
            ->where('customers.id', $customerId)
            ->where('customers.is_active', true)
            ->where('customer_stores.store_id', $storeId)
            ->where('customer_stores.status', 'active')
            ->exists();

        if (! $existe) {
            throw new DomainException(DomainErrorCode::LOAN_CLIENTE_INEXISTENTE, [
                'customer' => $customerId,
                'store' => $storeId,
            ]);
        }
    }

    /**
     * Normaliza un importe a la escala de la columna.
     *
     * El importe llega como TEXTO decimal y sale como TEXTO decimal con 4
     * decimales. Un `float` se RECHAZA: un flotante no es dinero.
     *
     * Y DEVUELVE `null` cuando el texto NO es un numero decimal: el fallo lo
     * lanza quien llama, porque cada uno tiene su codigo (el principal es un
     * importe y el interes es un porcentaje, y no son el mismo fallo).
     *
     * @throws DomainException Cuando el importe llega como `float`.
     */
    private function decimal(mixed $value): ?BigDecimal
    {
        if (is_float($value)) {
            throw new DomainException(DomainErrorCode::LOAN_DIAGNOSTICO_IMPORTE_NO_TEXTO, [
                'detail' => 'El importe del prestamo debe ser un texto decimal, nunca un float.',
            ]);
        }

        $amount = is_string($value) ? trim($value) : (string) $value;

        if (preg_match('/^-?\d+(\.\d+)?$/', $amount) !== 1) {
            return null;
        }

        return BigDecimal::of($amount)->toScale(self::SCALE, RoundingMode::HALF_UP);
    }
}
