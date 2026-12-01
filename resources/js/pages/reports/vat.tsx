import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount, formatPlainAmount } from '@/lib/pos';

/**
 * A row of the VAT report, as the backend hands it over.
 *
 * `tax_type` says WHICH tax it is: `transfer` is the one the buyer pays and
 * `withholding` is the buyer's credit, and they are never mixed.
 */
interface VatRow {
    tax_type: string;
    tax_rate: string | null;
    base_amount: string;
    tax_amount: string;
    documents_count: number;
}

interface VatTotals {
    base_amount: string;
    tax_amount: string;
    documents_count: number;
}

interface VatProps extends ReportSharedProps {
    rows: VatRow[];
    totals: VatTotals;
    /** The sales of the period with NO issued document: the hole of the fiscal report. */
    without_document: { sales_count: number; amount: string };
}

/**
 * The VAT BY RATE report: the fiscal report.
 *
 * It comes from the RECEIPTS, not from the sales: a sale without a receipt
 * has no tax node, and the report SAYS how many sales are in that hole
 * instead of hiding them.
 */
export default function VatReport({ rows, totals, without_document, ...shared }: VatProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'tax_type', label: t('common.tax') },
        { key: 'tax_rate', label: t('common.rate'), align: 'right' },
        { key: 'base_amount', label: t('common.base'), align: 'right' },
        { key: 'tax_amount', label: t('common.tax_amount'), align: 'right' },
        { key: 'documents_count', label: t('common.documents'), align: 'right' },
    ];

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('common.vat_by_rate'), href: '/reportes/iva' }];

    return (
        <ReportShell title={t('common.vat_by_rate')} path="/reportes/iva" exportKey="iva" breadcrumbs={breadcrumbs} {...shared}>
            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    tax_type: row.tax_type === 'withholding' ? t('reports.vat.withholding') : t('reports.vat.transfer'),
                    tax_rate: row.tax_rate === null ? '-' : formatPlainAmount(row.tax_rate, shared.currency),
                    base_amount: formatAmount(row.base_amount, shared.currency),
                    tax_amount: formatAmount(row.tax_amount, shared.currency),
                    documents_count: row.documents_count,
                }))}
                footer={{
                    tax_type: t('common.total'),
                    base_amount: formatAmount(totals.base_amount, shared.currency),
                    tax_amount: formatAmount(totals.tax_amount, shared.currency),
                    documents_count: totals.documents_count,
                }}
                empty={t('reports.vat.empty')}
            />

            <p className="text-muted-foreground mt-4 text-sm">
                {without_document.sales_count === 1
                    ? t('reports.vat.without_document_one', { amount: formatAmount(without_document.amount, shared.currency) })
                    : t('reports.vat.without_document_many', {
                          count: without_document.sales_count,
                          amount: formatAmount(without_document.amount, shared.currency),
                      })}
            </p>
        </ReportShell>
    );
}
