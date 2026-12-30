<?php

namespace App\Domain\Loan;

use App\Domain\Credit\QuotaSchedule;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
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
 *  - NO MUEVE EL DINERO: el alta es el PACTO, y el dinero sale cuando el
 *    prestamo se ACTIVA (un acto aparte, con su permiso y su asiento).
 *  - NO ESCRIBE ASIENTOS: un acuerdo no es un hecho contable.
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

    public function __construct(private Connection $connection) {}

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
                referenceNo: $input->referenceNo,
            );
        });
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
