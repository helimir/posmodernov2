import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useState } from 'react';

/**
 * A PAYMENT to a supplier, as the backend hands it over.
 *
 * And the `amount` is a DECIMAL STRING: the columns are `numeric(25,4)` and a
 * `float` is not money.
 */
export interface SupplierPaymentRow {
    id: number;
    amount: string;
    date: string;
    created_at: string;
    invoice_no: string | null;
    reference_no: string | null;
    supplier_name: string | null;
    method_name: string | null;
    details: string | null;
}

export interface PaymentMethod {
    id: number;
    name: string;
}

export interface PaymentsSuppliersProps {
    payments: SupplierPaymentRow[];
    methods: PaymentMethod[];
    filter: string;
    currency: PosCurrency;
}

/**
 * The LEDGER of the payments to the suppliers: what the store paid, and when.
 *
 * And it is the SISTER of the ledger of the collections: what comes in and what
 * goes out are the same question.
 */
export default function PaymentsSuppliers({
    payments,
    methods,
    filter,
    currency,
}: PaymentsSuppliersProps) {
    const t = useTranslator();
    const [medio, setMedio] = useState(filter);

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('payments.suppliers.title'),
            href: '/pagos-proveedor',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('payments.suppliers.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('payments.suppliers.title')}</CardTitle>
                        <CardDescription>{t('payments.suppliers.description')}</CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4">
                        <div className="w-64">
                            <Select
                                value={medio}
                                onValueChange={(valor) => {
                                    setMedio(valor);
                                    router.get('/pagos-proveedor', { method: valor || undefined }, { preserveState: true });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('payments.suppliers.all_methods')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="">{t('payments.suppliers.all_methods')}</SelectItem>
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
                                        <th className="text-left">{t('payments.suppliers.date')}</th>
                                        <th className="text-left">{t('payments.suppliers.supplier')}</th>
                                        <th className="text-left">{t('payments.suppliers.invoice')}</th>
                                        <th className="text-left">{t('payments.suppliers.method')}</th>
                                        <th className="text-right">{t('payments.suppliers.amount')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {payments.map((row) => (
                                        <tr key={row.id}>
                                            <td className="py-2 pr-4 align-top">{row.date}</td>
                                            <td className="py-2 pr-4 align-top">{row.supplier_name ?? '-'}</td>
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
