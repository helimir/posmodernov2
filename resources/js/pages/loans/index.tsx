import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useCallback, useState } from 'react';

/**
 * A LOAN of the listing, as the backend hands it over.
 *
 * The loan is a CREDIT: the money the store gave to the customer, and what is
 * left of it. The amounts are DECIMAL STRINGS: the columns are `numeric(25,4)`
 * and a `float` is not money.
 */
export interface LoanRow {
    id: number;
    reference_no: string | null;
    status: 'draft' | 'active' | 'paid' | 'cancelled';
    customer_id: number;
    customer_name: string | null;
    principal: string;
    interest_percentage: string;
    installment_count: number;
    date: string;
    total: string;
    paid: string;
    due: string;
}

export interface LoanFilters {
    status: string | null;
}

export interface LoansIndexProps {
    loans: LoanRow[];
    filters: LoanFilters;
    statuses: string[];
    currency: PosCurrency;
    business_date: string;
}

/**
 * The LOANS: the credits of the store, and what is left of them.
 *
 * A cancelled loan is a FACT: the screen shows the WHOLE history, the
 * cancelled ones included, and the filter by state is what narrows it. The
 * filter `due` of the legacy is the state `active` here, and the `paid` of the
 * legacy is the state `paid`: the business of the loan is the same, only the
 * names are the ones of this system.
 */
export default function LoansIndex({ loans, filters, statuses, currency }: LoansIndexProps) {
    const t = useTranslator();
    const [estado, setEstado] = useState(filters.status ?? '');

    /**
     * The FILTERS, applied by the server: the list that comes back is the one
     * that matches the filter.
     */
    const filtrar = useCallback(() => {
        router.get('/prestamos', { status: estado || undefined }, { preserveState: true, preserveScroll: true });
    }, [estado]);

    /**
     * The STATE of a loan, as the screen says it.
     */
    const etiqueta = (row: LoanRow): string => {
        if (row.status === 'active') {
            return t('loans.status.active');
        }

        if (row.status === 'paid') {
            return t('loans.status.paid');
        }

        if (row.status === 'cancelled') {
            return t('loans.status.cancelled');
        }

        return t('loans.status.draft');
    };

    const variante = (row: LoanRow): 'secondary' | 'outline' | 'destructive' => {
        if (row.status === 'cancelled') {
            return 'destructive';
        }

        if (row.status === 'paid') {
            return 'outline';
        }

        return 'secondary';
    };

    /**
     * The LABEL of a state, as the screen says it.
     */
    const etiquetaEstado = (estado: string): string => {
        if (estado === 'active') {
            return t('loans.status.active');
        }

        if (estado === 'paid') {
            return t('loans.status.paid');
        }

        if (estado === 'cancelled') {
            return t('loans.status.cancelled');
        }

        return t('loans.status.draft');
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('loans.index.title'),
            href: '/prestamos',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('loans.index.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            {loans.length}{' '}
                            {loans.length === 1 ? t('loans.index.count_one') : t('loans.index.count_many')}
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="status">{t('loans.index.filter_status')}</Label>
                            <Select value={estado} onValueChange={setEstado}>
                                <SelectTrigger id="status" className="w-56">
                                    <SelectValue placeholder={t('loans.index.all_statuses')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {statuses.map((value) => (
                                        <SelectItem key={value} value={value}>
                                            {etiquetaEstado(value)}
                                        </SelectItem>
                                    ))}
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
                        {loans.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('loans.index.empty')}</p>
                        ) : (
                            <div className="flex flex-col gap-2">
                                {loans.map((row) => (
                                    <div
                                        key={row.id}
                                        className="flex flex-wrap items-center justify-between gap-3 border-b py-2 last:border-b-0"
                                    >
                                        <div className="flex flex-col gap-1">
                                            <Link
                                                href={`/prestamos/${row.id}`}
                                                className="font-medium hover:underline"
                                                data-testid={`loan-reference-${row.id}`}
                                            >
                                                {row.reference_no ?? `#${row.id}`}
                                            </Link>
                                            <span className="text-muted-foreground text-sm">
                                                {row.customer_name} · {row.date}
                                            </span>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <span className="text-sm" data-testid={`loan-due-${row.id}`}>
                                                {formatAmount(row.due, currency)}
                                            </span>

                                            <Badge variant={variante(row)} data-testid={`loan-status-${row.id}`}>
                                                {etiqueta(row)}
                                            </Badge>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
