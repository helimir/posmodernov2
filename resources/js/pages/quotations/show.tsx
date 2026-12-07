import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useState } from 'react';

/**
 * A LINE of the quotation: what was offered, with the QUOTED price.
 *
 * The amounts are DECIMAL STRINGS: the columns are `numeric(25,4)` and a
 * `float` is not money. The tax of the line is the one of the TAX ENGINE.
 */
export interface QuotationLine {
    product_id: number;
    code: string;
    name: string;
    quantity: string;
    unit_price: string;
    discount: string;
    base_amount: string;
    tax_amount: string;
    line_total: string;
}

export interface QuotationSheet {
    id: number;
    reference_no: string;
    number: number;
    status: 'issued' | 'accepted' | 'cancelled';
    expired: boolean;
    business_date: string | null;
    issued_at: string | null;
    valid_until: string | null;
    notes: string | null;
    customer: { id: number; name: string; tax_id: string | null };
    store: { id: number; name: string };
    lines: QuotationLine[];
    totals: {
        subtotal: string;
        discount: string;
        tax_total: string;
        rounding_adjustment: string;
        grand_total: string;
        lines: { base_amount: string; tax_amount: string; line_total: string }[];
    };
    sold: boolean;
    sale_id: number | null;
    sale_reference_no: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    can_cancel: boolean;
}

export interface QuotationShowProps {
    quotation: QuotationSheet;
    currency: PosCurrency;
}

/**
 * The SHEET of a quotation: what was offered, what it is worth and what
 * became of it.
 *
 * AN ISSUED QUOTATION IS NOT MODIFIED: its number is already the promise of
 * the business. The only writing of this screen is the CANCELLATION, and it
 * only appears where it makes sense (an issued quotation, and a user who may
 * cancel it).
 *
 */
export default function QuotationShow({ quotation, currency }: QuotationShowProps) {
    const t = useTranslator();
    const [motivo, setMotivo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [aviso, setAviso] = useState<string | null>(null);

    const etiquetaEstado = (): string => {
        if (quotation.expired && quotation.status === 'issued') {
            return t('quotations.status.expired');
        }

        if (quotation.status === 'accepted') {
            return t('quotations.status.accepted');
        }

        if (quotation.status === 'cancelled') {
            return t('quotations.status.cancelled');
        }

        return t('quotations.status.issued');
    };

    /**
     * The CANCELLATION: the offer is closed, with its reason.
     */
    const cancelar = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/cotizaciones/${quotation.id}/cancelacion`, { reason: motivo });

            setAviso(t('quotations.show.cancel_done'));

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };


    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('quotations.index.title'),
            href: '/cotizaciones',
        },
        {
            title: quotation.reference_no,
            href: `/cotizaciones/${quotation.id}`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={quotation.reference_no} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader className="flex-row items-start justify-between gap-3">
                        <div>
                            <CardTitle className="text-base">{quotation.reference_no}</CardTitle>
                            <CardDescription className="mt-1.5">
                                {quotation.customer.name}
                                {quotation.customer.tax_id ? ` · ${quotation.customer.tax_id}` : ''} ·{' '}
                                {quotation.store.name}
                            </CardDescription>
                        </div>

                        <Badge variant={quotation.status === 'cancelled' ? 'destructive' : 'secondary'}>
                            {etiquetaEstado()}
                        </Badge>
                    </CardHeader>

                    <CardContent className="grid gap-2 text-sm sm:grid-cols-3">
                        <div>
                            <span className="text-muted-foreground">{t('common.date')}: </span>
                            {quotation.business_date ?? '—'}
                        </div>
                        <div>
                            <span className="text-muted-foreground">{t('quotations.index.valid_until')}: </span>
                            {quotation.valid_until ?? '—'}
                        </div>
                        <div>
                            <span className="text-muted-foreground">{t('quotations.show.sold')}: </span>
                            {quotation.sold
                                ? `${t('quotations.show.sold')} · ${quotation.sale_reference_no ?? ''}`
                                : t('quotations.show.not_sold')}
                        </div>

                        {quotation.notes ? (
                            <div className="sm:col-span-3">
                                <span className="text-muted-foreground">{t('quotations.show.notes')}: </span>
                                {quotation.notes}
                            </div>
                        ) : null}

                        {quotation.cancel_reason ? (
                            <div className="sm:col-span-3">
                                <span className="text-muted-foreground">{t('quotations.show.cancel_reason')}: </span>
                                {quotation.cancel_reason}
                                {quotation.cancelled_at ? (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · {t('quotations.show.cancelled_at')}: {quotation.cancelled_at}
                                    </span>
                                ) : null}
                            </div>
                        ) : null}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('quotations.show.lines')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-2 py-2 text-left font-medium">{t('common.product')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('common.quantity')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('common.total')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('common.tax')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('common.total')}</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {quotation.lines.map((linea) => (
                                        <tr key={linea.product_id} className="border-b last:border-0" data-testid="quotation-line">
                                            <td className="px-2 py-2">{linea.name}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">{linea.quantity}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(linea.unit_price, currency)}
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(linea.tax_amount, currency)}
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(linea.line_total, currency)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('quotations.show.totals')}</CardTitle>
                    </CardHeader>

                    <CardContent className="grid gap-1 text-sm sm:max-w-xs">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('common.subtotal')}</span>
                            <span className="tabular-nums">{formatAmount(quotation.totals.subtotal, currency)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('common.discount')}</span>
                            <span className="tabular-nums">{formatAmount(quotation.totals.discount, currency)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">{t('common.tax')}</span>
                            <span className="tabular-nums">{formatAmount(quotation.totals.tax_total, currency)}</span>
                        </div>
                        <div className="flex justify-between font-semibold">
                            <span>{t('common.total')}</span>
                            <span className="tabular-nums" data-testid="quotation-total">
                                {formatAmount(quotation.totals.grand_total, currency)}
                            </span>
                        </div>
                    </CardContent>
                </Card>


                {quotation.can_cancel ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                {t('quotations.show.cancel_title', { reference: quotation.reference_no })}
                            </CardTitle>
                            <CardDescription className="mt-1.5">{t('quotations.show.cancel_explained')}</CardDescription>
                        </CardHeader>

                        <CardContent className="flex flex-wrap items-end gap-3">
                            <div className="flex flex-1 flex-col gap-1">
                                <Label htmlFor="reason">{t('quotations.show.cancel_reason')}</Label>
                                <Input
                                    id="reason"
                                    value={motivo}
                                    onChange={(evento) => setMotivo(evento.target.value)}
                                    placeholder={t('common.reason')}
                                />
                            </div>

                            <Button variant="destructive" onClick={cancelar} disabled={motivo.trim() === ''}>
                                {t('quotations.show.cancel')}
                            </Button>
                            <p className="text-muted-foreground text-sm">{t('quotations.show.cancel_confirm')}</p>
                        </CardContent>
                    </Card>
                ) : null}

                {error ? <p className="text-destructive text-sm">{error}</p> : null}
                {aviso ? <p className="text-muted-foreground text-sm">{aviso}</p> : null}
            </div>
        </AppLayout>
    );
}
