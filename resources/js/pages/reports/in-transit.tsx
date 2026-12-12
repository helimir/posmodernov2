import { type BreadcrumbItem } from '@/types';

import ReportShell, { type ReportSharedProps } from '@/components/reports/report-shell';
import ReportTable, { type ReportColumn } from '@/components/reports/report-table';
import { useTranslator } from '@/lib/i18n';
import { formatAmount } from '@/lib/pos';

/**
 * A ROW of the stock in transit account, as the backend hands it over.
 *
 * Every amount is a DECIMAL STRING: the columns are `numeric(25,4)` and a
 * `float` is not money.
 */
interface TransitRow {
    store_id: number;
    store_name: string;
    account_code: string;
    account_name: string;
    debit: string;
    credit: string;
    balance: string;
}

/**
 * An ACCOUNT of the chain: its balance across the scope, and whether it closes.
 */
interface TransitAccount {
    code: string;
    name: string;
    balance: string;
    balanced: boolean;
}

/**
 * A REASON why the chain does not net to zero. Every reason is a fact the
 * report can PROVE: it never invents one.
 */
interface TransitReason {
    code: string;
    value?: string;
    accounts?: string[];
    stores?: string[];
}

interface TransitChain {
    net: string;
    transit_value: string;
    netted: boolean;
    accounts: TransitAccount[];
    reasons: TransitReason[];
}

interface InTransitProps extends ReportSharedProps {
    rows: TransitRow[];
    chain: TransitChain;
}

/**
 * The STOCK IN TRANSIT report: the balance of the transit account per store,
 * and the net of the chain.
 *
 * The account is OPEN on purpose while the merchandise travels, and the report
 * says WHY when the chain does not net to zero instead of only showing the
 * number.
 */
export default function InTransitReport({ rows, chain, ...shared }: InTransitProps) {
    const t = useTranslator();

    const columns: ReportColumn[] = [
        { key: 'store_name', label: t('common.store') },
        { key: 'account', label: t('reports.in_transit.account') },
        { key: 'debit', label: t('reports.in_transit.debit'), align: 'right' },
        { key: 'credit', label: t('reports.in_transit.credit'), align: 'right' },
        { key: 'balance', label: t('reports.in_transit.balance'), align: 'right' },
    ];

    const breadcrumbs: BreadcrumbItem[] = [{ title: t('common.stock_in_transit'), href: '/reportes/transito' }];

    return (
        <ReportShell title={t('common.stock_in_transit')} path="/reportes/transito" exportKey="transito" breadcrumbs={breadcrumbs} {...shared}>
            <div className="mb-4 flex flex-col gap-2" data-testid="transit-chain">
                <p className="text-sm" data-testid="transit-net">
                    {t('reports.in_transit.net')}: {formatAmount(chain.net, shared.currency)}
                </p>

                <p className="text-muted-foreground text-sm" data-testid="transit-value">
                    {t('reports.in_transit.transit_value')}: {formatAmount(chain.transit_value, shared.currency)}
                </p>

                {chain.accounts.map((account) => (
                    <p key={account.code} className="text-muted-foreground text-sm" data-testid={`transit-account-${account.code}`}>
                        {account.code} {account.name}: {formatAmount(account.balance, shared.currency)}{' '}
                        {account.balanced ? t('reports.in_transit.account_closed') : t('reports.in_transit.account_open')}
                    </p>
                ))}

                {chain.netted ? (
                    <p className="text-sm" data-testid="transit-netted">
                        {t('reports.in_transit.netted')}
                    </p>
                ) : (
                    <div className="flex flex-col gap-1" data-testid="transit-not-netted">
                        <p className="text-sm font-medium">{t('reports.in_transit.not_netted')}</p>

                        {chain.reasons.map((reason) => (
                            <p key={reason.code} className="text-muted-foreground text-sm" data-testid={`transit-reason-${reason.code}`}>
                                {reason.code === 'stock_on_the_road' &&
                                    t('reports.in_transit.reason_stock_on_the_road', { value: formatAmount(reason.value ?? '0.0000', shared.currency) })}
                                {reason.code === 'different_accounts' &&
                                    t('reports.in_transit.reason_different_accounts', { accounts: (reason.accounts ?? []).join(', ') })}
                                {reason.code === 'store_without_account' &&
                                    t('reports.in_transit.reason_store_without_account', { stores: (reason.stores ?? []).join(', ') })}
                                {reason.code === 'partial_scope' && t('reports.in_transit.reason_partial_scope')}
                            </p>
                        ))}
                    </div>
                )}
            </div>

            <ReportTable
                columns={columns}
                rows={rows.map((row) => ({
                    store_name: row.store_name,
                    account: `${row.account_code} ${row.account_name}`,
                    debit: formatAmount(row.debit, shared.currency),
                    credit: formatAmount(row.credit, shared.currency),
                    balance: formatAmount(row.balance, shared.currency),
                }))}
                empty={t('reports.in_transit.empty')}
            />
        </ReportShell>
    );
}
