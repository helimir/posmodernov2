<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\SupplierPaymentsReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La PANTALLA del informe de los pagos a proveedor.
 *
 * REGLA que fija esta clase: *la pantalla no decide nada*. Los periodos, los
 * importes y las filas son los del dominio (`SupplierPaymentsReport`), y aqui
 * solo se traducen a los props que el React espera.
 */
class PurchaseReportController extends ReportController
{
    /**
     * Los PAGOS A PROVEEDOR por periodo: una fila por tienda y medio de pago.
     *
     * Y NO ES LA BITACORA: la bitacora (`/pagos-proveedor`) trae cada pago ✗,
     * y este informe trae **cuanto** se pago ✗ ✗.
     */
    public function payments(Request $request): Response
    {
        $periodo = $this->periodo($request);

        $reporte = (new SupplierPaymentsReport($this->connection))->byPeriod($periodo);

        return Inertia::render('reports/supplier-payments', array_merge(
            $this->props($request, $periodo),
            [
                'rows' => $reporte['rows'],
                'totals' => $reporte['totals'],
            ]
        ));
    }
}
