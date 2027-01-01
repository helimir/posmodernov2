<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Reports\PurchasesByProductReport;
use App\Domain\Reports\SupplierAgingReport;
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
     * La DEUDA con los PROVEEDORES: quien debe, cuanto y desde cuando.
     *
     * Y ES LA HERMANA del aging de clientes ✗: el mismo algoritmo ✗, sobre el
     * libro del otro lado de la caja ✗ ✗.
     */
    public function aging(Request $request): Response
    {
        $periodo = $this->periodo($request);

        $reporte = (new SupplierAgingReport($this->connection))->build(
            $this->ambito($request),
            $periodo
        );

        return Inertia::render('reports/supplier-aging', array_merge(
            $this->props($request, $periodo),
            [
                'rows' => $reporte['rows'],
                'totals' => $reporte['totals'],
            ]
        ));
    }

    /**
     * LAS COMPRAS POR PRODUCTO: cuanto se compro de cada cosa.
     *
     * Y EL ALCANCE es el del ROL: una compra de una tienda fuera del ambito no
     * existe para quien pregunta.
     */
    public function byProduct(Request $request): Response
    {
        $periodo = $this->periodo($request);

        $reporte = (new PurchasesByProductReport($this->connection))->byProduct(
            $this->ambito($request),
            $periodo
        );

        return Inertia::render('reports/purchases-by-product', array_merge(
            $this->props($request, $periodo),
            [
                'rows' => $reporte['rows'],
                'totals' => $reporte['totals'],
            ]
        ));
    }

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
