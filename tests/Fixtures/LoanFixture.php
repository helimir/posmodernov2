<?php

namespace Tests\Fixtures;

use App\Domain\Accounting\LedgerWriter;
use App\Domain\Credit\CustomerBalanceService;
use App\Domain\Credit\CustomerPaymentService;
use App\Domain\Loan\LoanService;
use Illuminate\Support\Facades\DB;

/**
 * El SERVICIO del prestamo, con sus colaboradores.
 *
 * Y POR QUE EXISTE: el prestamo tiene cuatro colaboradores (la conexion, el
 * libro del cliente, el camino del cobro y el escritor de asientos), y las
 * tres pruebas del prestamo los montan igual. Un ayudante que usan dos
 * pruebas vive en `tests/Support/`: en el propio fichero seria un accidente
 * (dependeria del orden en que se cargaran los ficheros).
 */
final class LoanFixture
{
    /**
     * El servicio del prestamo, listo para trabajar.
     */
    public static function servicio(): LoanService
    {
        $balances = new CustomerBalanceService(DB::connection());

        return new LoanService(
            DB::connection(),
            $balances,
            new CustomerPaymentService(DB::connection(), $balances, new LedgerWriter(DB::connection())),
            new LedgerWriter(DB::connection()),
        );
    }
}
