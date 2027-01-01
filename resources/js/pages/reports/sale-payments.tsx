import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount } from '@/lib/pos';

/**
 * A row of the SALE PAYMENTS report, as the backend hands it over.
 */
interface SalePaymentsRow {
    store_id: number;
    store_name: string;
    method_name: string;
    payments_count: number;
    total: string;
}

interface SalePaymentsTotals {
    payments_count: number;
    total: string;
}

interface SalePaymentsProps extends ReportSharedProps {
    rows: SalePaymentsRow[];
    totals: SalePaymentsTotals;
}

/**
 * The SALE PAYMENTS report: how much was collected, by store and by method.
 *
 * And it is a SUM, not a list: the ledger brings EACH payment, and this brings
 * how much came in.
 */
export default function SalePaymentsReport({ rows, totals, ...shared }: SalePaymentsProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'store_name', label: t('common.store') },
        { key: 'method_name', label: t('common.payment_method') },
        { key: 'payments_count', label: t('common.payments'), align: 'right' },
        { key: 'total', label: t('common.total'), align: 'right' },
    ];

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('common.sale_payments'), href: '/reportes/ventas/pagos' },
    ];

    return (
        <ReportShell
            title={t('common.sale_payments')}
            path="/reportes/ventas/pagos"
            exportKey="pagos-venta"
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
                empty={t('reports.sale_payments.empty')}
            />
        </ReportShell>
    );
}
