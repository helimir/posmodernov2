import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import { useCallback, useState } from 'react';

/**
 * A quotation of the listing, as the backend hands it over.
 *
 * Every amount is a DECIMAL STRING: the columns are `numeric(25,4)` and a
 * `float` is not money. The total is the one of the TAX ENGINE, calculated
 * over the QUOTED lines: a quotation does not store totals.
 */
export interface QuotationRow {
    id: number;
    reference_no: string;
    status: 'issued' | 'accepted' | 'cancelled';
    expired: boolean;
    business_date: string | null;
    issued_at: string | null;
    valid_until: string | null;
    total: string;
    items_count: number;
    customer: { id: number; name: string };
    store: { id: number; name: string };
}

export interface QuotationPagination {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
}

export interface QuotationFilters {
    status: string;
    customer_id: number | null;
}

export interface QuotationsIndexProps {
    quotations: QuotationRow[];
    filters: QuotationFilters;
    pagination: QuotationPagination;
    customers: { id: number; name: string }[];
}

/**
 * The QUOTATIONS: the offers the business made, and what became of them.
 *
 * A quotation is a DOCUMENT: it has a number, a customer, a price and a
 * validity date. Until this screen existed it was issued at the till, handed
 * over by hand and lost: a document the business cannot consult is a
 * document it cannot defend.
 *
 * AND THE SCREEN IS OF READINGS: an issued quotation is NOT modified (its
 * number is already the promise of the business). The only writing is the
 * CANCELLATION, and it lives in the sheet of the quotation.
 */
export default function QuotationsIndex({ quotations, filters, pagination, customers }: QuotationsIndexProps) {
    const t = useTranslator();
    const [estado, setEstado] = useState(filters.status);
    const [cliente, setCliente] = useState(filters.customer_id === null ? '' : String(filters.customer_id));

    /**
     * The FILTERS, applied by the server: the list is paginated, and the
     * page that comes back is the one that matches the filters.
     */
    const filtrar = useCallback(() => {
        router.get(
            '/cotizaciones',
            {
                status: estado || undefined,
                customer_id: cliente || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    }, [estado, cliente]);

    /**
     * The PAGE: the server paginates, and the page keeps the filters.
     */
    const goToPage = useCallback(
        (page: number) => {
            router.get(
                '/cotizaciones',
                {
                    status: filters.status || undefined,
                    customer_id: filters.customer_id ?? undefined,
                    page: page > 1 ? page : undefined,
                },
                { preserveState: true, preserveScroll: true },
            );
        },
        [filters],
    );

    /**
     * The STATE of a quotation, as the screen says it.
     *
     * The EXPIRY is not a state: it is the validity date that already
     * passed, and it is said next to the state that is still there.
     */
    const etiqueta = (row: QuotationRow): string => {
        if (row.expired && row.status === 'issued') {
            return t('quotations.status.expired');
        }

        if (row.status === 'accepted') {
            return t('quotations.status.accepted');
        }

        if (row.status === 'cancelled') {
            return t('quotations.status.cancelled');
        }

        return t('quotations.status.issued');
    };

    const variante = (row: QuotationRow): 'secondary' | 'outline' | 'destructive' => {
        if (row.status === 'cancelled') {
            return 'destructive';
        }

        if (row.status === 'accepted') {
            return 'outline';
        }

        return 'secondary';
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('quotations.index.title'),
            href: '/cotizaciones',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('quotations.index.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            {pagination.total}{' '}
                            {pagination.total === 1
                                ? t('quotations.index.count_one')
                                : t('quotations.index.count_many')}
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="status">{t('quotations.index.filter_status')}</Label>
                            <Select value={estado} onValueChange={setEstado}>
                                <SelectTrigger id="status" className="w-56">
                                    <SelectValue placeholder={t('quotations.index.all_statuses')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="issued">{t('quotations.status.issued')}</SelectItem>
                                    <SelectItem value="accepted">{t('quotations.status.accepted')}</SelectItem>
                                    <SelectItem value="cancelled">{t('quotations.status.cancelled')}</SelectItem>
                                    <SelectItem value="expired">{t('quotations.status.expired')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="customer_id">{t('quotations.index.filter_customer')}</Label>
                            <Select value={cliente} onValueChange={setCliente}>
                                <SelectTrigger id="customer_id" className="w-56">
                                    <SelectValue placeholder={t('quotations.index.all_customers')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {customers.map((fila) => (
                                        <SelectItem key={fila.id} value={String(fila.id)}>
                                            {fila.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <Button onClick={filtrar}>{t('common.filter')}</Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent>
                        {quotations.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('quotations.index.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">
                                                {t('quotations.index.number')}
                                            </th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.date')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.customer')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.total')}</th>
                                            <th className="px-2 py-2 text-left font-medium">
                                                {t('quotations.index.valid_until')}
                                            </th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.store')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {quotations.map((row) => (
                                            <tr
                                                key={row.id}
                                                className="border-b last:border-0"
                                                data-testid={`quotation-row-${row.id}`}
                                            >
                                                <td className="px-2 py-2 font-mono">
                                                    <Link
                                                        href={`/cotizaciones/${row.id}`}
                                                        className="underline underline-offset-4"
                                                        data-testid={`quotation-reference-${row.id}`}
                                                    >
                                                        {row.reference_no}
                                                    </Link>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <Badge variant={variante(row)}>{etiqueta(row)}</Badge>
                                                </td>
                                                <td className="px-2 py-2 whitespace-nowrap">{row.business_date ?? '—'}</td>
                                                <td className="px-2 py-2">{row.customer.name}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{row.total}</td>
                                                <td className="px-2 py-2 whitespace-nowrap">{row.valid_until ?? '—'}</td>
                                                <td className="px-2 py-2">{row.store.name}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-end gap-2">
                        <Button
                            variant="outline"
                            disabled={pagination.page <= 1}
                            onClick={() => goToPage(pagination.page - 1)}
                        >
                            {t('common.previous')}
                        </Button>
                        <span className="text-muted-foreground text-sm">
                            {t('common.page')} {pagination.page} of {pagination.last_page}
                        </span>
                        <Button
                            variant="outline"
                            disabled={pagination.page >= pagination.last_page}
                            onClick={() => goToPage(pagination.page + 1)}
                        >
                            {t('common.next')}
                        </Button>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
