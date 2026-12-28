<?php

namespace App\Domain\Loan;

/**
 * Lo que el prestamo deja escrito: lo que la pantalla necesita para
 * enseñarlo y para cobrarlo.
 *
 * Y LOS IMPORTES son TEXTO decimal: las columnas son `numeric(25,4)` y un
 * `float` no es un dinero.
 */
final readonly class LoanOutcome
{
    public function __construct(
        public int $loanId,
        public string $status,
        public int $customerId,
        public string $businessDate,
        public string $principal,
        public string $interest,
        public string $total,
        public int $installmentCount,
        /** La cuota nominal: el total repartido en partes iguales. */
        public string $quota,
        public ?string $referenceNo = null,
    ) {}
}
