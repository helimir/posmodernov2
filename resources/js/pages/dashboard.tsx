import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type Translate, useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount, formatPlainAmount } from '@/lib/pos';

/**
 * The STATE of the day, as the domain says it.
 *
 * Three states, and the third is not a state of the register: it is the
 * ABSENCE of the register. The domain owns them (`CashDayState`), and this
 * screen only reads them.
 */
export type DashboardDayState = 'not_opened' | 'open' | 'closed';

/**
 * The STORE the panel talks about: the active one, where the money is made.
 */
export interface DashboardStore {
    id: number;
    name: string;
    code_name: string | null;
}

/**
 * What ENTERED the register by payment method.
 *
 * `is_cash` is false for a payment of type `credit`: that is a DEBT, not
 * money of the drawer, and the cashier does not count it.
 */
export interface DashboardPayment {
    id: number | null;
    name: string | null;
    type: string;
    amount: string;
    is_cash: boolean;
}

/**
 * The MONEY of the day. Every amount is a DECIMAL STRING: the columns are
 * `numeric(25,4)` and a `float` is not money.
 *
 * It is `null` when the chart of accounts of the store does not declare a cash
 * account: the gap is SHOWN, it is not invented.
 */
export interface DashboardCash {
    opening_balance: string | null;
    running_balance: string;
    expected_balance: string;
    counted_balance: string | null;
    difference: string | null;
    total: string;
    payments: DashboardPayment[];
}

/**
 * The SALES of the day, of the store of the panel.
 */
export interface DashboardSales {
    count: number;
    subtotal: string;
    discount: string;
    tax_total: string;
    grand_total: string;
}

/**
 * The STOCK that is running out, of the store of the panel.
 */
export interface DashboardLowStock {
    threshold: number;
    total: number;
    products: {
        id: number;
        code: string;
        name: string;
        sell_price: string;
        stock: string;
    }[];
}

/**
 * A VOID REQUEST waiting for someone who can carry it out.
 */
export interface DashboardVoidRequest {
    sale_id: number;
    invoice_no: string | null;
    customer: string | null;
    grand_total: string | null;
    reason: string | null;
    requested_at: string | null;
}

export interface DashboardProps {
    store: DashboardStore;
    business_date: string;
    currency: PosCurrency;
    day: {
        state: DashboardDayState;
        opened_at: string | null;
        closed_at: string | null;
    };
    cash: DashboardCash | null;
    sales: DashboardSales;
    low_stock: DashboardLowStock;
    /**
     * The VOID REQUESTS, and they are `null` for whoever cannot carry them
     * out: that queue is the desk of whoever voids, not a report of the day.
     */
    void_requests: { total: number; items: DashboardVoidRequest[] } | null;
}

/**
 * The LABEL of the state of the day.
 *
 * And the state comes from the DOMAIN: the panel and the screen of the cash
 * day have to say the same thing about the same day.
 */
function etiquetaDelDia(t: Translate, estado: DashboardDayState): string {
    if (estado === 'open') {
        return t('dashboard.day_state_open');
    }

    if (estado === 'closed') {
        return t('dashboard.day_state_closed');
    }

    return t('dashboard.day_state_not_opened');
}

/**
 * The VARIANT of the badge of the state of the day.
 */
function varianteDelDia(estado: DashboardDayState): 'default' | 'secondary' | 'outline' {
    if (estado === 'open') {
        return 'default';
    }

    if (estado === 'closed') {
        return 'secondary';
    }

    return 'outline';
}

/**
 * EL PANEL DEL NEGOCIO: como va la tienda donde se esta operando.
 *
 * The panel says WHICH store it talks about and WHICH day: the figures are
 * of the ACTIVE store (where the money is made) and of its BUSINESS DAY (the
 * day of the store's clock, not the server's).
 *
 * And it is a READ-ONLY screen: it informs, and it does not write. There is
 * no button here that changes a single row of the business.
 */
export default function Dashboard({
    store,
    business_date,
    currency,
    day,
    cash,
    sales,
    low_stock,
    void_requests,
}: DashboardProps) {
    const t = useTranslator();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.dashboard'),
            href: '/dashboard',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.dashboard')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4" data-testid="dashboard-panel">
                {/* DE QUE TIENDA HABLA Y DE QUE DIA: el panel lo dice. */}
                <div className="flex flex-wrap items-start justify-between gap-3" data-testid="dashboard-header">
                    <div>
                        <h1 className="text-2xl font-semibold" data-testid="dashboard-store">
                            {store.name}
                        </h1>

                        <p className="text-muted-foreground text-sm" data-testid="dashboard-business-date">
                            {t('common.business_date')}: {business_date}
                        </p>
                    </div>

                    <Badge variant={varianteDelDia(day.state)} data-testid="dashboard-day-state" data-state={day.state}>
                        {etiquetaDelDia(t, day.state)}
                    </Badge>
                </div>

                {/* LAS CIFRAS DEL DIA. */}
                <div className="grid gap-4 md:grid-cols-3">
                    <Card data-testid="dashboard-sales">
                        <CardHeader>
                            <CardTitle className="text-base">{t('dashboard.sales_of_the_day')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <p className="text-2xl font-semibold tabular-nums" data-testid="dashboard-sales-count">
                                {sales.count}
                            </p>

                            <p className="text-lg tabular-nums" data-testid="dashboard-sales-total">
                                {formatAmount(sales.grand_total, currency)}
                            </p>

                            <p className="text-muted-foreground text-sm tabular-nums" data-testid="dashboard-sales-tax">
                                {t('common.tax')}: {formatAmount(sales.tax_total, currency)}
                            </p>
                        </CardContent>
                    </Card>

                    <Card data-testid="dashboard-cash-summary">
                        <CardHeader>
                            <CardTitle className="text-base">{t('dashboard.cash_of_the_day')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <p className="text-2xl font-semibold tabular-nums" data-testid="dashboard-cash-total">
                                {cash === null ? '-' : formatAmount(cash.total, currency)}
                            </p>

                            <p className="text-muted-foreground text-sm tabular-nums" data-testid="dashboard-running-balance">
                                {t('dashboard.running_balance')}: {cash === null ? '-' : formatAmount(cash.running_balance, currency)}
                            </p>
                        </CardContent>
                    </Card>

                    <Card data-testid="dashboard-low-stock-summary">
                        <CardHeader>
                            <CardTitle className="text-base">{t('common.low_stock')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <p className="text-2xl font-semibold tabular-nums" data-testid="dashboard-low-stock-count">
                                {low_stock.total}
                            </p>

                            <p className="text-muted-foreground text-sm">
                                {t('dashboard.below_threshold', { threshold: low_stock.threshold })}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* LA CAJA DEL DIA: el saldo y lo que entro por cada medio de pago. */}
                {cash === null ? (
                    <Card data-testid="dashboard-cash-missing">
                        <CardContent>
                            <p className="text-muted-foreground text-sm">{t('dashboard.no_cash_account')}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <Card data-testid="dashboard-cash">
                        <CardHeader>
                            <CardTitle className="text-base">{t('dashboard.cash_of_the_day')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <p className="text-muted-foreground text-sm">{t('dashboard.opening_balance')}</p>
                                    <p className="tabular-nums" data-testid="dashboard-opening-balance">
                                        {cash.opening_balance === null ? '-' : formatAmount(cash.opening_balance, currency)}
                                    </p>
                                </div>

                                <div>
                                    <p className="text-muted-foreground text-sm">{t('dashboard.running_balance')}</p>
                                    <p className="tabular-nums" data-testid="dashboard-expected-balance">
                                        {formatAmount(cash.expected_balance, currency)}
                                    </p>
                                </div>

                                <div>
                                    <p className="text-muted-foreground text-sm">{t('common.counted')}</p>
                                    <p className="tabular-nums" data-testid="dashboard-counted-balance">
                                        {cash.counted_balance === null ? '-' : formatAmount(cash.counted_balance, currency)}
                                    </p>
                                </div>

                                <div>
                                    <p className="text-muted-foreground text-sm">{t('common.difference')}</p>
                                    <p className="tabular-nums" data-testid="dashboard-difference">
                                        {cash.difference === null ? '-' : formatAmount(cash.difference, currency)}
                                    </p>
                                </div>
                            </div>

                            {cash.payments.length > 0 && (
                                <table className="mt-4 w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.payment_method')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.amount')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {cash.payments.map((pago) => (
                                            <tr key={String(pago.id ?? pago.name)} className="border-b last:border-0">
                                                <td className="px-2 py-2">{pago.name ?? '-'}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{formatAmount(pago.amount, currency)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* LO QUE SE ESTA ACABANDO. */}
                <Card data-testid="dashboard-low-stock">
                    <CardHeader>
                        <CardTitle className="text-base">{t('common.low_stock')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        {low_stock.products.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('dashboard.nothing_is_running_out')}</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-2 py-2 text-left font-medium">{t('common.code')}</th>
                                        <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('common.stock')}</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {low_stock.products.map((producto) => (
                                        <tr key={producto.id} className="border-b last:border-0">
                                            <td className="px-2 py-2">{producto.code}</td>
                                            <td className="px-2 py-2">{producto.name}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatPlainAmount(producto.stock, currency)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                {/* LO QUE ESPERA UNA DECISION: solo la mesa de quien puede decidir. */}
                {void_requests !== null && (
                    <Card data-testid="dashboard-void-requests">
                        <CardHeader>
                            <CardTitle className="text-base">{t('common.void_requests')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            {void_requests.items.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{t('dashboard.no_void_requests')}</p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.invoice')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.customer')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.reason')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.amount')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {void_requests.items.map((peticion) => (
                                            <tr key={peticion.sale_id} className="border-b last:border-0">
                                                <td className="px-2 py-2">{peticion.invoice_no ?? '-'}</td>
                                                <td className="px-2 py-2">{peticion.customer ?? '-'}</td>
                                                <td className="px-2 py-2">{peticion.reason ?? '-'}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {peticion.grand_total === null ? '-' : formatAmount(peticion.grand_total, currency)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
