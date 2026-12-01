import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount } from '@/lib/pos';

/**
 * An open debt of a customer: the charge that is not covered yet, with the
 * days it has been open.
 */
interface AgingItem {
    date: string;
    amount: string;
    age_days: number;
}

/**
 * A row of the CUSTOMER AGING report, as the backend hands it over.
 *
 * `balance` carries its SIGN: a negative balance is a credit in favour, and
 * `due` is then zero.
 */
interface AgingRow {
    customer_id: number;
    name: string | null;
    store_id: number;
    store_name: string;
    balance: string;
    due: string;
    credit: string;
    oldest_date: string | null;
    age_days: number | null;
    items: AgingItem[];
}

interface AgingTotals {
    due: string;
    credit: string;
}

interface CustomerAgingProps extends ReportSharedProps {
    rows: AgingRow[];
    totals: AgingTotals;
}

/**
 * The CUSTOMER AGING report: the debt and how long it has been open.
 *
 * The age is in DAYS and the open charges are one by one: the report does
 * not invent ageing bands, because a band is a business rule and this
 * repository has none written down.
 */
export default function CustomerAgingReport({ rows, totals, ...shared }: CustomerAgingProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'name', label: t('common.customer') },
        { key: 'store_name', label: t('common.store') },
        { key: 'balance', label: t('common.balance'), align: 'right' },
        { key: 'due', label: t('common.due'), align: 'right' },
        { key: 'credit', label: t('common.credit'), align: 'right' },
        { key: 'oldest_date', label: t('reports.customer_aging.oldest_charge') },
        { key: 'age_days', label: t('reports.customer_aging.age_days_label'), align: 'right' },
        { key: 'open_charges', label: t('reports.customer_aging.open_charges') },
    ];

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('common.customer_aging'), href: '/reportes/clientes' }];

    return (
        <ReportShell title={t('common.customer_aging')} path="/reportes/clientes" exportKey="clientes" breadcrumbs={breadcrumbs} {...shared}>
            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    name: row.name ?? t('reports.customer_aging.without_name'),
                    store_name: row.store_name,
                    balance: formatAmount(row.balance, shared.currency),
                    due: formatAmount(row.due, shared.currency),
                    credit: formatAmount(row.credit, shared.currency),
                    oldest_date: row.oldest_date ?? '-',
                    age_days: row.age_days ?? '-',
                    open_charges: row.items.map((item) => `${item.date} (${formatAmount(item.amount, shared.currency)}, ${t('reports.customer_aging.age_days', { days: item.age_days })})`).join('; '),
                }))}
                footer={{
                    name: t('common.total'),
                    due: formatAmount(totals.due, shared.currency),
                    credit: formatAmount(totals.credit, shared.currency),
                }}
                empty={t('reports.customer_aging.empty')}
            />
        </ReportShell>
    );
}
