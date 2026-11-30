import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';

/**
 * A PENDING request to void a sale, as the backend hands it over.
 *
 * It carries the reason the CASHIER wrote, who wrote it and when. The reason
 * is the one the void will carry: it is the explanation of why the sale has
 * to go, and it does not get rewritten.
 */
export interface VoidRequestRow {
    sale_id: number;
    invoice_no: string | null;
    sale_date: string | null;
    customer: string | null;
    grand_total: string | null;
    reason: string | null;
    requested_at: string | null;
    requested_by: { id: number; name: string } | null;
}

export interface VoidRequestsProps {
    requests: VoidRequestRow[];
    store: {
        id: number;
        name: string;
        code_name: string | null;
    };
}

/**
 * The PENDING requests to void a sale: the work queue of whoever may void.
 *
 * The cashier that made the sale did NOT make it: they left the request with
 * their reason, and this is where it is picked up.
 *
 * AND THE SCREEN DOES NOT VOID ANYTHING: voiding is a fiscal operation (it
 * issues a credit note and consumes a number of the series), and it lives in
 * the sale, with the sale. What this screen does is to say WHICH sales are
 * waiting and WHY.
 *
 * AND ONLY THE PENDING ONES: a sale that is already voided is not waiting
 * for anything.
 */
export default function VoidRequests({ requests, store }: VoidRequestsProps) {
    const t = useTranslator();

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('sales.void_requests.title'),
            href: '/ventas/solicitudes-anulacion',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('sales.void_requests.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('sales.void_requests.pending_of', { store: store.name })}</CardTitle>
                        <CardDescription className="mt-1.5">{t('sales.void_requests.description')}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        {requests.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('sales.void_requests.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.sale')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.date')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.customer')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.total')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.show.requested_by')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.show.requested_at')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.reason')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.sale')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {requests.map((request) => (
                                            <tr key={request.sale_id} className="border-b last:border-0">
                                                <td className="px-2 py-2 font-mono">
                                                    {request.invoice_no ?? `#${request.sale_id}`}
                                                </td>
                                                <td className="px-2 py-2 whitespace-nowrap">{request.sale_date ?? '—'}</td>
                                                <td className="px-2 py-2">{request.customer ?? t('common.walk_in_customer')}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {request.grand_total ?? '—'}
                                                </td>
                                                <td className="px-2 py-2">{request.requested_by?.name ?? '—'}</td>
                                                <td className="px-2 py-2 whitespace-nowrap">{request.requested_at ?? '—'}</td>
                                                <td className="px-2 py-2">{request.reason ?? '—'}</td>
                                                <td className="px-2 py-2 text-right">
                                                    <Button asChild variant="outline" size="sm">
                                                        <Link href={`/ventas/${request.sale_id}`}>{t('sales.void_requests.open')}</Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('sales.void_requests.what_title')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        <ul className="text-muted-foreground list-disc space-y-1 pl-5 text-sm">
                            <li>{t('sales.void_requests.what_invoice')}</li>
                            <li>{t('sales.void_requests.what_goods')}</li>
                            <li>{t('sales.void_requests.what_money')}</li>
                            <li>{t('sales.void_requests.what_day')}</li>
                        </ul>

                        <Badge variant="outline" className="mt-3">
                            {t('sales.void_requests.badge')}
                        </Badge>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
