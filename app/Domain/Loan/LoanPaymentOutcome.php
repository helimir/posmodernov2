<?php

namespace App\Domain\Loan;

/**
 * Lo que el cobro del prestamo deja escrito.
 *
 * Y LOS IMPORTES son TEXTO decimal: las columnas son `numeric(25,4)` y un
 * `float` no es un dinero.
 */
final readonly class LoanPaymentOutcome
{
    public function __construct(
        public int $loanId,
        public int $paymentId,
        public string $amount,
        /** El estado del prestamo DESPUES del cobro: `active` o `paid`. */
        public string $status,
        /** El saldo del cliente en la tienda, DESPUES del cobro. */
        public string $balance,
        /** Lo que el cliente debe DESPUES del cobro. */
        public string $due,
    ) {}
}
