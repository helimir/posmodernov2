import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useState } from 'react';

/**
 * A COLLECTION of the ledger, as the backend hands it over.
 *
 * And the `amount` is a DECIMAL STRING: the columns are `numeric(25,4)` and a
 * `float` is not money.
 */
export interface PaymentRow {
    id: number;
    amount: string;
    date: string;
    created_at: string;
    invoice_no: string | null;
    reference_no: string | null;
    customer_name: string | null;
    method_name: string | null;
    details: string | null;
}

export interface PaymentMethod {
    id: number;
    name: string;
}

export interface PaymentsCollectionsProps {
    collections: PaymentRow[];
    methods: PaymentMethod[];
    filter: string;
    currency: PosCurrency;
}

/**
 * The LEDGER of the collections: what the store collected, and when.
 *
 * And the ANSWER it gives is the one the accountant asks for: what was
 * collected, to whom, with which method and how much.
 */
export default function PaymentsCollections({
    collections,
    methods,
    filter,
    currency,
}: PaymentsCollectionsProps) {
    const t = useTranslator();
    const [medio, setMedio] = useState(filter);

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('payments.collections.title'),
            href: '/cobros',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('payments.collections.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('payments.collections.title')}</CardTitle>
                        <CardDescription>{t('payments.collections.description')}</CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4">
                        <div className="w-64">
                            <Select
                                value={medio}
                                onValueChange={(valor) => {
                                    setMedio(valor);
                                    router.get('/cobros', { method: valor || undefined }, { preserveState: true });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('payments.collections.all_methods')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="">{t('payments.collections.all_methods')}</SelectItem>
                                    {methods.map((row) => (
                                        <SelectItem key={row.id} value={String(row.id)}>
                                            {row.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr>
                                        <th className="text-left">{t('payments.collections.date')}</th>
                                        <th className="text-left">{t('payments.collections.customer')}</th>
                                        <th className="text-left">{t('payments.collections.invoice')}</th>
                                        <th className="text-left">{t('payments.collections.method')}</th>
                                        <th className="text-right">{t('payments.collections.amount')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {collections.map((row) => (
                                        <tr key={row.id}>
                                            <td className="py-2 pr-4 align-top">{row.date}</td>
                                            <td className="py-2 pr-4 align-top">
                                                {row.customer_name ?? '-'}
                                            </td>
                                            <td className="py-2 pr-4 align-top">
                                                {row.invoice_no ?? row.reference_no ?? '-'}
                                            </td>
                                            <td className="py-2 pr-4 align-top">{row.method_name ?? '-'}</td>
                                            <td className="py-2 text-right align-top">
                                                {formatAmount(row.amount, currency)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
