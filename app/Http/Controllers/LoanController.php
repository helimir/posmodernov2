<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Enums\Permission;
use App\Domain\Exceptions\DomainException;
use App\Domain\Loan\LoanInput;
use App\Domain\Loan\LoanService;
use App\Domain\Loan\LoanStatus;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * LA PUERTA del prestamo: se concede, se da el dinero, se cobra y se cancela.
 *
 * REGLA que fija esta clase: *esta clase NO decide nada de negocio*. Concede
 * el prestamo, da el dinero, cobra y cancela, y delega las reglas en
 * `LoanService`, que es quien sabe que el interes es simple, que el dinero
 * sale de la caja, que la deuda vive en el libro del cliente y que un hecho
 * no se borra.
 *
 * Y LOS PERMISOS van con la RUTA, y cada uno es un ACTO distinto:
 *
 *  - `loan.create`: CONCEDER el prestamo (quien lo acuerda con el cliente).
 *  - `loan.activate`: DAR EL DINERO (quien lo entrega de la caja).
 *  - `loan.collect`: COBRARLO (quien recoge el dinero del cliente).
 *  - `loan.cancel`: CERRAR EL PAPEL (quien no lo concedio).
 *
 * Y CADA ESCRITURA QUEDA ANOTADA: en la fila (quien lo hizo) y en la
 * auditoria de negocio (que paso, cuando y desde donde). Un prestamo sin
 * rastro es un prestamo que nadie puede defender despues.
 *
 * Y LA LISTA Y LA FICHA (las otras dos rutas) las sirve el mismo controlador:
 * el backoffice del prestamo es de GESTION, y por eso tiene su propio permiso
 * (`loan.read`) y no el de la caja.
 */
class LoanController extends StoreContextController
{
    public function __construct(
        Connection $connection,
        private readonly LoanService $loans,
    ) {
        parent::__construct($connection);
    }

    /**
     * LA LISTA de los prestamos: el credito que la tienda concede y lo que
     * queda de el.
     *
     * Y LA LISTA TRAE TODOS, tambien los cancelados: un prestamo cancelado
     * es un hecho, y un hecho que no se puede consultar no se puede defender.
     * Lo que acota es el filtro por estado.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/loans/index.tsx`:
     *
     *  - `loans`: lista de `{ id, reference_no, status, customer_id,
     *    customer_name, principal, interest_percentage, installment_count,
     *    date, total, paid, due }`. Los importes son TEXTO decimal.
     *  - `filters`: `{ status }`, tal y como se aplican.
     *  - `statuses`: los estados por los que se puede filtrar.
     *  - `currency`, `business_date` y `store`: como en el resto.
     */
    public function index(Request $request): Response
    {
        $contexto = $this->contexto($request);

        $filtro = $this->filtroDeEstado($request);

        $tienda = $contexto->store();

        return Inertia::render('loans/index', [
            'loans' => $this->loans->loans((int) $tienda->id, $filtro),
            'filters' => ['status' => $filtro],
            'statuses' => LoanStatus::filtros(),
            'currency' => $contexto->currency(),
            'business_date' => $contexto->businessDate()->format('Y-m-d'),
            'store' => $this->propsDeTienda($tienda),
        ]);
    }

    /**
     * LA FICHA de un prestamo: su calendario, sus cobros y lo que debe.
     *
     * Un prestamo que no existe (o que es de otra tienda) es un 404: no se le
     * dice a quien pregunta que existe.
     *
     * El CONTRATO de los props es el de
     * `resources/js/pages/loans/show.tsx`:
     *
     *  - `loan`: `{ id, reference_no, status, customer, principal,
     *    interest_percentage, installment_count, date, notes, total, paid,
     *    due, quotas, payments, can_activate, can_collect, can_cancel }`.
     */
    public function show(Request $request, int $loan): Response
    {
        $contexto = $this->contexto($request);

        $tienda = $contexto->store();

        $ficha = $this->loans->read($loan, (int) $tienda->id);

        $estado = LoanStatus::tryFrom((string) $ficha['status']);

        return Inertia::render('loans/show', [
            'loan' => [
                'id' => (int) $ficha['id'],
                'reference_no' => $ficha['reference_no'],
                'status' => (string) $ficha['status'],
                'customer' => [
                    'id' => (int) $ficha['customer_id'],
                    'name' => (string) ($ficha['customer_name'] ?? ''),
                ],
                'principal' => (string) $ficha['principal'],
                'interest_percentage' => (string) $ficha['interest_percentage'],
                'installment_count' => (int) $ficha['installment_count'],
                'date' => (string) $ficha['date'],
                'notes' => $ficha['notes'],
                'total' => (string) $ficha['total'],
                'paid' => (string) $ficha['paid'],
                'due' => (string) $ficha['due'],
                'quotas' => $ficha['quotas'],
                'payments' => $ficha['payments'],
                // LOS BOTONES: solo donde TIENEN SENTIDO, y solo si el
                // permiso lo permite. El permiso es la ley: el boton es una
                // cortesia.
                'can_activate' => $estado !== null
                    && $estado->esActivable()
                    && ($request->user()?->can(Permission::LoanActivate->value) ?? false),
                'can_collect' => $estado !== null
                    && $estado->esCobrable()
                    && ($request->user()?->can(Permission::LoanCollect->value) ?? false),
                'can_cancel' => $estado !== null
                    && $estado->esCancelable()
                    && ($request->user()?->can(Permission::LoanCancel->value) ?? false),
            ],
            'currency' => $contexto->currency(),
            'business_date' => $contexto->businessDate()->format('Y-m-d'),
        ]);
    }

    /**
     * CONCEDE el prestamo: el pacto, con su numero de cuotas y su calendario.
     *
     * Y EL DINERO NO SE MUEVE aqui: el alta es el PACTO. El dinero sale de la
     * caja cuando el prestamo se ACTIVA, que es otro acto y otro permiso.
     *
     * Responde 201 con `{ id, reference_no, status, customer_id, principal,
     * interest, total, installment_count, quota, business_date }`.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->all();

        $error = $this->validar($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $tienda = $this->tienda($request);
            $contexto = $this->contexto($request);
            $negocio = $contexto->businessDate();

            $resultado = $this->loans->grant(new LoanInput(
                storeId: (int) $tienda->id,
                customerId: (int) $datos['customer_id'],
                principal: (string) $datos['principal'],
                interestPercentage: (string) $datos['interest_percentage'],
                installmentCount: (int) $datos['installment_count'],
                businessDate: $negocio->format('Y-m-d'),
                grantedAt: $contexto->issuedAt(),
                loanFrom: $this->entero($datos['loan_from'] ?? null),
                referenceNo: $this->texto($datos['reference_no'] ?? null),
                notes: $this->texto($datos['notes'] ?? null),
                actorId: $request->user()?->id,
            ));
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        // La AUDITORIA: quien concedio el prestamo, a quien, por cuanto y con
        // cuantas cuotas.
        $this->auditar(
            $request,
            'loan.created',
            'loan',
            (int) $resultado->loanId,
            [
                'reference_no' => (string) $resultado->referenceNo,
                'customer_id' => (int) $resultado->customerId,
                'principal' => (string) $resultado->principal,
                'interest' => (string) $resultado->interest,
                'total' => (string) $resultado->total,
                'installment_count' => (int) $resultado->installmentCount,
                'business_date' => (string) $resultado->businessDate,
            ],
            (int) $tienda->id,
        );

        return response()->json([
            'id' => (int) $resultado->loanId,
            'reference_no' => (string) $resultado->referenceNo,
            'status' => (string) $resultado->status,
            'customer_id' => (int) $resultado->customerId,
            'principal' => (string) $resultado->principal,
            'interest' => (string) $resultado->interest,
            'total' => (string) $resultado->total,
            'installment_count' => (int) $resultado->installmentCount,
            'quota' => (string) $resultado->quota,
            'business_date' => (string) $resultado->businessDate,
        ], 201);
    }

    /**
     * DA EL DINERO: el prestamo pasa de borrador a activo.
     *
     * Y EL DINERO SALE DE LA CAJA: el efectivo baja, la cartera sube con el
     * total y la deuda del cliente nace en su libro.
     *
     * Responde con `{ id, status, total }`.
     */
    public function activar(Request $request, int $loan): JsonResponse
    {
        try {
            $tienda = $this->tienda($request);
            $contexto = $this->contexto($request);
            $negocio = $contexto->businessDate();

            $resultado = $this->loans->activate(
                loanId: $loan,
                storeId: (int) $tienda->id,
                businessDate: $negocio,
                occurredAt: $contexto->issuedAt(),
                accounts: $contexto->accounts(),
                actorId: $request->user()?->id,
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'loan.activated',
            'loan',
            $loan,
            [
                'reference_no' => (string) $resultado->referenceNo,
                'total' => (string) $resultado->total,
                'business_date' => $negocio->format('Y-m-d'),
            ],
            (int) $tienda->id,
        );

        return response()->json([
            'id' => $loan,
            'status' => (string) $resultado->status,
            'total' => (string) $resultado->total,
        ]);
    }

    /**
     * COBRA el prestamo: el dinero entra en la caja.
     *
     * Y EL DINERO ENTRA A LA CAJA: el cobro exige la caja del dia ABIERTA, y si
     * no esta, el dominio lo dice y no se cobra nada.
     *
     * Responde 201 con `{ loan_id, payment_id, amount, status, balance, due }`.
     */
    public function cobro(Request $request, int $loan): JsonResponse
    {
        $datos = $request->all();

        $error = $this->validarElCobro($datos);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $tienda = $this->tienda($request);
            $contexto = $this->contexto($request);
            $negocio = $contexto->businessDate();

            $resultado = $this->loans->collect(
                loanId: $loan,
                storeId: (int) $tienda->id,
                amount: (string) $datos['amount'],
                businessDate: $negocio,
                occurredAt: $contexto->issuedAt(),
                accounts: $contexto->accounts(),
                actorId: $request->user()?->id,
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'loan.collected',
            'loan',
            $loan,
            [
                'payment_id' => (int) $resultado->paymentId,
                'amount' => (string) $resultado->amount,
                'status' => (string) $resultado->status,
                'balance' => (string) $resultado->balance,
                'due' => (string) $resultado->due,
                'business_date' => $negocio->format('Y-m-d'),
            ],
            (int) $tienda->id,
        );

        return response()->json([
            'loan_id' => (int) $resultado->loanId,
            'payment_id' => (int) $resultado->paymentId,
            'amount' => (string) $resultado->amount,
            'status' => (string) $resultado->status,
            'balance' => (string) $resultado->balance,
            'due' => (string) $resultado->due,
        ], 201);
    }

    /**
     * CANCELA el prestamo: el papel se cierra, con su motivo.
     *
     * Y EL MOTIVO ES OBLIGATORIO, y lo exige el DOMINIO: un prestamo cerrado
     * sin motivo es un prestamo que nadie sabe por que se cerro. Y NO SE BORRA:
     * se marca.
     */
    public function cancelar(Request $request, int $loan): JsonResponse
    {
        $motivo = trim((string) ($request->all()['reason'] ?? ''));

        try {
            $tienda = $this->tienda($request);

            $this->loans->cancel($loan, (int) $tienda->id, $motivo, $request->user()?->id);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            'loan.cancelled',
            'loan',
            $loan,
            ['reason' => $motivo],
            (int) $tienda->id,
        );

        return response()->json([
            'id' => $loan,
            'status' => LoanStatus::Cancelled->value,
            'cancel_reason' => $motivo,
        ]);
    }

    /**
     * El FILTRO de estado: uno que existe, o ninguno.
     */
    private function filtroDeEstado(Request $request): ?string
    {
        $estado = $request->query('status');

        if (! is_string($estado)) {
            return null;
        }

        return in_array($estado, LoanStatus::filtros(), true) ? $estado : null;
    }

    /**
     * VALIDA la FORMA de la entrada del alta.
     *
     * REGLA que fija este metodo: *la FORMA la comprueba la costura y el
     * CONTENIDO el dominio*. El principal tiene que ser un decimal, el interes
     * un porcentaje y las cuotas un numero de cuotas.
     *
     * @param  array<string, mixed>  $datos
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function validar(array $datos): ?string
    {
        $validador = Validator::make($datos, [
            'customer_id' => ['required', 'integer', 'min:1'],
            'principal' => ['required', 'string', 'decimal:0,4'],
            'interest_percentage' => ['required', 'string', 'decimal:0,4'],
            // El `installment_count` de la columna es un `unsignedSmallInteger`:
            // un numero de cuotas que no cabe es un error de la FORMA, no un
            // error de PostgreSQL.
            'installment_count' => ['required', 'integer', 'min:1', 'max:65535'],
            'loan_from' => ['nullable', 'integer', 'min:1'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }

    /**
     * VALIDA la FORMA de la entrada del cobro.
     *
     * @param  array<string, mixed>  $datos
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function validarElCobro(array $datos): ?string
    {
        $validador = Validator::make($datos, [
            'amount' => ['required', 'string', 'decimal:0,4'],
        ]);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }

    /**
     * Un TEXTO de la peticion, o `null` si no hay.
     */
    private function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * Un ENTERO de la peticion, o `null` si no hay.
     */
    private function entero(mixed $valor): ?int
    {
        if ($valor === null || ! is_numeric($valor)) {
            return null;
        }

        $numero = (int) $valor;

        return $numero > 0 ? $numero : null;
    }
}
