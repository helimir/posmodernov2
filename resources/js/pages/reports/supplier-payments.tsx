import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount } from '@/lib/pos';

/**
 * A row of the SUPPLIER PAYMENTS report, as the backend hands it over.
 */
interface SupplierPaymentsRow {
    store_id: number;
    store_name: string;
    method_name: string;
    payments_count: number;
    total: string;
}

interface SupplierPaymentsTotals {
    payments_count: number;
    total: string;
}

interface SupplierPaymentsProps extends ReportSharedProps {
    rows: SupplierPaymentsRow[];
    totals: SupplierPaymentsTotals;
}

/**
 * The SUPPLIER PAYMENTS report: how much was paid, by store and by method.
 *
 * And it is the SISTER of the sale payments report: what comes in and what
 * goes out are added up the same way.
 */
export default function SupplierPaymentsReport({ rows, totals, ...shared }: SupplierPaymentsProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'store_name', label: t('common.store') },
        { key: 'method_name', label: t('common.payment_method') },
        { key: 'payments_count', label: t('common.payments'), align: 'right' },
        { key: 'total', label: t('common.total'), align: 'right' },
    ];

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('common.supplier_payments'), href: '/reportes/proveedores/pagos' },
    ];

    return (
        <ReportShell
            title={t('common.supplier_payments')}
            path="/reportes/proveedores/pagos"
            exportKey="pagos-proveedor"
            breadcrumbs={breadcrumbs}
            {...shared}
        >
            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    store_name: row.store_name,
                    method_name: row.method_name,
                    payments_count: row.payments_count,
                    total: formatAmount(row.total, shared.currency),
                }))}
                footer={{
                    store_name: t('common.total'),
                    method_name: '',
                    payments_count: totals.payments_count,
                    total: formatAmount(totals.total, shared.currency),
                }}
                empty={t('reports.supplier_payments.empty')}
            />
        </ReportShell>
    );
}
