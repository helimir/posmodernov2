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
 * An ORDER of the listing, as the backend hands it over.
 *
 * The order is a COMMITMENT: what the customer asked for, and what became of
 * it. The amounts are not here on purpose: the total is the one of the TAX
 * ENGINE over the ORDERED lines, and it is computed when the sheet is opened.
 */
export interface OrderRow {
    id: number;
    reference_no: string;
    status: 'placed' | 'confirmed' | 'converted' | 'cancelled';
    business_date: string | null;
    placed_at: string | null;
    customer: { id: number; name: string };
    items: number;
}

export interface OrderPagination {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
}

export interface OrderFilters {
    status: string;
    customer_id: number | null;
}

export interface OrdersIndexProps {
    orders: OrderRow[];
    filters: OrderFilters;
    pagination: OrderPagination;
}

/**
 * The ORDERS: the commitments of the customers, and what became of them.
 *
 * A pending order is a DOCUMENT: it has a number, a customer and a price. The
 * screen shows the WHOLE history, the cancelled ones included: a cancelled
 * order is a fact, and a fact the business cannot consult is a fact it cannot
 * defend.
 */
export default function OrdersIndex({ orders, filters, pagination }: OrdersIndexProps) {
    const t = useTranslator();
    const [estado, setEstado] = useState(filters.status);

    /**
     * The FILTERS, applied by the server: the list is paginated, and the
     * page that comes back is the one that matches the filters.
     */
    const filtrar = useCallback(() => {
        router.get(
            '/pedidos',
            { status: estado || undefined },
            { preserveState: true, preserveScroll: true },
        );
    }, [estado]);

    /**
     * The PAGE: the server paginates, and the page keeps the filters.
     */
    const goToPage = useCallback(
        (page: number) => {
            router.get(
                '/pedidos',
                {
                    status: filters.status || undefined,
                    page: page > 1 ? page : undefined,
                },
                { preserveState: true, preserveScroll: true },
            );
        },
        [filters],
    );

    /**
     * The STATE of an order, as the screen says it.
     */
    const etiqueta = (row: OrderRow): string => {
        if (row.status === 'confirmed') {
            return t('orders.status.confirmed');
        }

        if (row.status === 'converted') {
            return t('orders.status.converted');
        }

        if (row.status === 'cancelled') {
            return t('orders.status.cancelled');
        }

        return t('orders.status.placed');
    };

    const variante = (row: OrderRow): 'secondary' | 'outline' | 'destructive' => {
        if (row.status === 'cancelled') {
            return 'destructive';
        }

        if (row.status === 'converted') {
            return 'outline';
        }

        return 'secondary';
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('orders.index.title'),
            href: '/pedidos',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('orders.index.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            {pagination.total}{' '}
                            {pagination.total === 1
                                ? t('orders.index.count_one')
                                : t('orders.index.count_many')}
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="status">{t('orders.index.filter_status')}</Label>
                            <Select value={estado} onValueChange={setEstado}>
                                <SelectTrigger id="status" className="w-56">
                                    <SelectValue placeholder={t('orders.index.all_statuses')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="placed">{t('orders.status.placed')}</SelectItem>
                                    <SelectItem value="confirmed">{t('orders.status.confirmed')}</SelectItem>
                                    <SelectItem value="converted">{t('orders.status.converted')}</SelectItem>
                                    <SelectItem value="cancelled">{t('orders.status.cancelled')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <Button variant="outline" onClick={filtrar}>
                            {t('common.filter')}
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent>
                        {orders.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('orders.index.empty')}</p>
                        ) : (
                            <div className="flex flex-col gap-2">
                                {orders.map((row) => (
                                    <div
                                        key={row.id}
                                        className="flex flex-wrap items-center justify-between gap-3 border-b py-2 last:border-b-0"
                                    >
                                        <div className="flex flex-col gap-1">
                                            <Link
                                                href={`/pedidos/${row.id}`}
                                                className="font-medium hover:underline"
                                                data-testid={`order-reference-${row.id}`}
                                            >
                                                {row.reference_no}
                                            </Link>
                                            <span className="text-muted-foreground text-sm">
                                                {row.customer.name} · {row.business_date}
                                            </span>
                                        </div>

                                        <Badge variant={variante(row)} data-testid={`order-status-${row.id}`}>
                                            {etiqueta(row)}
                                        </Badge>
                                    </div>
                                ))}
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
