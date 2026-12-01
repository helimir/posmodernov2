import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount } from '@/lib/pos';

/**
 * A row of the CASH BOOK report, as the backend hands it over.
 */
interface CashBookRow {
    date: string;
    store_id: number;
    store_name: string;
    opening_balance: string;
    debit: string;
    credit: string;
    closing_balance: string;
}

interface CashBookTotals {
    debit: string;
    credit: string;
    closing_balance: string;
}

/**
 * A day of the period with NO movement in the cash, and whether the till was
 * open: a day that did not operate is not a day of zero sales.
 */
interface DayWithoutMovement {
    date: string;
    till_open: boolean;
}

interface CashBookProps extends ReportSharedProps {
    rows: CashBookRow[];
    totals: CashBookTotals;
    without_movement: { store_id: number; store_name: string; days: DayWithoutMovement[] }[];
}

/**
 * The CASH BOOK report: the money of the drawer, day by day.
 */
export default function CashBookReport({ rows, totals, without_movement, ...shared }: CashBookProps) {
    const t = useTranslator();
    const columns: ReportColumn[] = [
        { key: 'date', label: t('common.date') },
        { key: 'store_name', label: t('common.store') },
        { key: 'opening_balance', label: t('reports.cash_book.opening'), align: 'right' },
        { key: 'debit', label: t('common.debit'), align: 'right' },
        { key: 'credit', label: t('common.credit'), align: 'right' },
        { key: 'closing_balance', label: t('reports.cash_book.closing'), align: 'right' },
    ];

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('common.cash_book'), href: '/reportes/libro-caja' }];

    return (
        <ReportShell title={t('common.cash_book')} path="/reportes/libro-caja" exportKey="libro-caja" breadcrumbs={breadcrumbs} {...shared}>
            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    date: row.date,
                    store_name: row.store_name,
                    opening_balance: formatAmount(row.opening_balance, shared.currency),
                    debit: formatAmount(row.debit, shared.currency),
                    credit: formatAmount(row.credit, shared.currency),
                    closing_balance: formatAmount(row.closing_balance, shared.currency),
                }))}
                footer={{
                    date: t('common.total'),
                    debit: formatAmount(totals.debit, shared.currency),
                    credit: formatAmount(totals.credit, shared.currency),
                    closing_balance: formatAmount(totals.closing_balance, shared.currency),
                }}
                empty={t('reports.cash_book.empty')}
            />

            {without_movement.length > 0 && (
                <div className="mt-4">
                    <p className="text-muted-foreground text-sm">
                        {t('reports.cash_book.note')}
                    </p>

                    {without_movement.map((tienda) => (
                        <p key={tienda.store_id} className="mt-1 text-sm">
                            <span className="font-medium">{tienda.store_name}:</span>{' '}
                            {tienda.days.map((dia) => `${dia.date}${dia.till_open ? ` ${t('reports.cash_book.till_open')}` : ''}`).join(', ')}
                        </p>
                    ))}
                </div>
            )}
        </ReportShell>
    );
}
