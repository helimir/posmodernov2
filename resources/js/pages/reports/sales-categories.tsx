import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount, formatPlainAmount } from '@/lib/pos';

/**
 * A row of the SALES BY CATEGORY report, as the backend hands it over.
 */
interface SalesByCategoryRow {
    category_id: number;
    code: string;
    name: string;
    store_id: number;
    store_name: string;
    quantity: string;
    net_amount: string;
    tax_amount: string;
    total_amount: string;
}

interface SalesByCategoryTotals {
    quantity: string;
    net_amount: string;
    tax_amount: string;
    total_amount: string;
}

interface SalesByCategoryProps extends ReportSharedProps {
    rows: SalesByCategoryRow[];
    totals: SalesByCategoryTotals;
}

/**
 * The SALES BY CATEGORY report: one row per category and store.
 */
export default function SalesByCategoryReport({ rows, totals, ...shared }: SalesByCategoryProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'code', label: t('common.code') },
        { key: 'name', label: t('common.name') },
        { key: 'store_name', label: t('common.store') },
        { key: 'quantity', label: t('common.quantity'), align: 'right' },
        { key: 'net_amount', label: t('common.net'), align: 'right' },
        { key: 'tax_amount', label: t('common.tax'), align: 'right' },
        { key: 'total_amount', label: t('common.total'), align: 'right' },
    ];

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('common.sales_by_category'), href: '/reportes/ventas/categorias' }];

    return (
        <ReportShell title={t('common.sales_by_category')} path="/reportes/ventas/categorias" exportKey="ventas-categorias" breadcrumbs={breadcrumbs} {...shared}>
            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    code: row.code,
                    name: row.name,
                    store_name: row.store_name,
                    quantity: formatPlainAmount(row.quantity, shared.currency),
                    net_amount: formatAmount(row.net_amount, shared.currency),
                    tax_amount: formatAmount(row.tax_amount, shared.currency),
                    total_amount: formatAmount(row.total_amount, shared.currency),
                }))}
                footer={{
                    name: t('common.total'),
                    quantity: formatPlainAmount(totals.quantity, shared.currency),
                    net_amount: formatAmount(totals.net_amount, shared.currency),
                    tax_amount: formatAmount(totals.tax_amount, shared.currency),
                    total_amount: formatAmount(totals.total_amount, shared.currency),
                }}
                empty={t('reports.sales_categories.empty')}
            />
        </ReportShell>
    );
}
