import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type FiscalStatus, fiscalLabel, fiscalVariant } from '@/lib/fiscal';
import { useTranslator } from '@/lib/i18n';

interface SaleSummary {
    id: number;
    invoice_no: string | null;
    sale_date: string | null;
    customer: string | null;
    store: { id: number; name: string };
    status: string;
    grand_total: string | null;
    applied_total: string;
    items_count: number;
    fiscal: FiscalStatus;
}

/**
 * El color del estado de la venta.
 *
 * Los estados son los del dominio (`paid`, `confirmed`, `cancelled`,
 * `fiscal_failed`, `draft`): la pagina los enseña como son, sin traducirlos
 * a un estado propio.
 */
function statusVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'paid':
            return 'default';
        case 'confirmed':
            return 'secondary';
        case 'cancelled':
        case 'fiscal_failed':
            return 'destructive';
        default:
            return 'outline';
    }
}

export default function SalesIndex({ sales }: { sales: SaleSummary[] }) {
    const t = useTranslator();

    /**
     * The COMMAND that makes a sale to try the screen.
     *
     * It is a COMMAND, not copy: it does not change with the language of the
     * interface, and it does not come from the catalogue.
     */
    const SMOKE_SALE_COMMAND = 'php artisan ops:smoke-sale';

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('sales.list.title'),
            href: '/ventas',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('sales.list.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle>{t('sales.list.title')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        {sales.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {t('sales.list.empty')} <code>{SMOKE_SALE_COMMAND}</code> {t('sales.list.empty_command')}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.list.number')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.list.store')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.list.business_date')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.list.customer')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.list.status')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.list.fiscal')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.list.lines')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.list.total')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.list.applied')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {sales.map((sale) => (
                                            <tr key={sale.id} className="border-b last:border-0">
                                                <td className="px-2 py-2">
                                                    <Link
                                                        href={`/ventas/${sale.id}`}
                                                        className="underline underline-offset-4"
                                                    >
                                                        {sale.invoice_no ?? `#${sale.id}`}
                                                    </Link>
                                                </td>
                                                <td className="px-2 py-2">{sale.store?.name ?? '—'}</td>
                                                <td className="px-2 py-2 tabular-nums">{sale.sale_date ?? '—'}</td>
                                                <td className="px-2 py-2">{sale.customer ?? t('common.walk_in_customer')}</td>
                                                <td className="px-2 py-2">
                                                    <Badge variant={statusVariant(sale.status)}>{sale.status}</Badge>
                                                </td>
                                                <td className="px-2 py-2">
                                                    {/*
                                                      The FISCAL badge of a
                                                      VOIDED sale: the invoice
                                                      was issued and then
                                                      annulled, so "not issued"
                                                      would say that it never
                                                      existed.
                                                    */}
                                                    <Badge
                                                        variant={
                                                            sale.status === 'cancelled'
                                                                ? 'destructive'
                                                                : fiscalVariant(sale.fiscal.status)
                                                        }
                                                    >
                                                        {sale.status === 'cancelled'
                                                            ? t('common.voided')
                                                            : fiscalLabel(sale.fiscal.status, t)}
                                                    </Badge>

                                                    {sale.fiscal.control_number && (
                                                        <span className="text-muted-foreground block text-xs tabular-nums">
                                                            {sale.fiscal.control_number}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">{sale.items_count}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{sale.grand_total ?? '—'}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{sale.applied_total}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
