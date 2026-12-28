import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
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

/**
 * EL ACUSE del correo: lo que el TRANSPORTE dijo del ultimo envio.
 *
 * AND THE STATE IS DATA: the acknowledgement says `sent` or `failed` (or
 * `dead`, when the attempts ran out), and the SCREEN translates it with the
 * catalogue. The screen does not decide what a state means.
 */
export interface QuotationDelivery {
    status: 'pending' | 'sending' | 'sent' | 'failed' | 'dead';
    attempts: number;
    address: string;
    sent_at: string | null;
    failure_reason: string | null;
}

export interface QuotationShowProps {
    quotation: QuotationSheet;
    print_targets: { id: number; name: string; transport: string }[];
    currency: PosCurrency;
    delivery: QuotationDelivery | null;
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
 * AND THE QUOTATION LEAVES THE STORE FROM HERE: the PAPER is the document
 * the customer takes away (printed from the browser, or saved as a PDF), and
 * the PRINTER is the same queue of jobs that prints the fiscal receipt.
 */
export default function QuotationShow({ quotation, print_targets, currency, delivery }: QuotationShowProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [destino, setDestino] = useState('');
    const [motivo, setMotivo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [aviso, setAviso] = useState<string | null>(null);

    /**
     * EL CORREO: lo que el TRANSPORTE dijo del ultimo envio.
     *
     * AND IT SAYS WHAT IT KNOWS: `sent` is the transport accepting it (never
     * "delivered": there is no delivery confirmation), `failed` is the
     * transport rejecting it, and `dead` is the attempts running out. A
     * quotation that was never sent by e-mail has nothing to say.
     */
    const estadoDelCorreo = (): string => {
        if (!delivery) {
            return t('quotations.mail.delivery_none');
        }

        if (delivery.status === 'sent') {
            return t('quotations.mail.delivery_sent');
        }

        if (delivery.status === 'failed') {
            return t('quotations.mail.delivery_failed', { reason: delivery.failure_reason ?? '—' });
        }

        if (delivery.status === 'dead') {
            return t('quotations.mail.delivery_dead');
        }

        return t('quotations.mail.delivery_pending');
    };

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

    /**
     * The PRINTER: the quotation goes out through the same queue of jobs as
     * the fiscal receipt.
     */
    const imprimir = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/cotizaciones/${quotation.id}/imprimir`, {
                print_target_id: Number(destino),
            });

            setAviso(t('quotations.show.print_done'));
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };

    /**
     * The E-MAIL: the quotation goes out as a NOTICE with the link to its
     * paper. The link is signed and temporary: the customer has no session.
     */
    const enviarPorCorreo = async () => {
        setError(null);
        setAviso(null);

        try {
            const respuesta = await postJson<{ recipient: string }>(`/cotizaciones/${quotation.id}/correo`, {});

            setAviso(t('quotations.mail.queued', { email: respuesta.recipient }));
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('quotations.mail.error'));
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

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('quotations.show.print')}</CardTitle>
                    </CardHeader>

                    <CardContent className="flex flex-wrap items-end gap-3">
                        {/*
                          EL PAPEL: un enlace NORMAL, no el `Link` de Inertia.

                          Y POR QUE: el papel es una PAGINA QUE NO ES DE INERTIA
                          (es el documento que el navegador imprime), y el
                          `Link` de Inertia intercepta el clic y la pide como
                          una visita de Inertia: la respuesta no es una pagina
                          de Inertia y la visita se rompe. El papel se abre en
                          otra pestana, como el comprobante fiscal.
                        */}
                        <Button asChild variant="outline">
                            <a
                                href={`/cotizaciones/${quotation.id}/documento`}
                                target="_blank"
                                rel="noreferrer"
                                data-testid="quotation-paper"
                            >
                                {t('quotations.show.paper')}
                            </a>
                        </Button>
                        {can('quotation.print') && quotation.status !== 'cancelled' ? (
                            <Button variant="outline" data-testid="quotation-mail" onClick={enviarPorCorreo}>
                                {t('quotations.mail.action')}
                            </Button>
                        ) : null}

                        {can('quotation.print') && print_targets.length > 0 ? (
                            <>
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor="print_target_id">{t('print.targets.count_one')}</Label>
                                    <Select value={destino} onValueChange={setDestino}>
                                        <SelectTrigger id="print_target_id" className="w-56">
                                            <SelectValue placeholder={t('print.targets.count_one')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {print_targets.map((destino) => (
                                                <SelectItem key={destino.id} value={String(destino.id)}>
                                                    {destino.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <Button onClick={imprimir} disabled={destino === ''}>
                                    {t('quotations.show.print')}
                                </Button>
                            </>
                        ) : null}
                    </CardContent>
                </Card>

                {/*
                  EL CORREO: lo que el TRANSPORTE dijo del ultimo envio.

                  AND IT IS NOT THE CONTENT OF THE MAIL: it is what the
                  transport answered, and the answer is a FACT. Without it the
                  counter does not know whether the offer reached the customer.
                */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('quotations.mail.delivery_title')}</CardTitle>
                    </CardHeader>

                    <CardContent className="grid gap-1 text-sm" data-testid="quotation-delivery">
                        <div>{estadoDelCorreo()}</div>

                        {delivery ? (
                            <div>
                                <span className="text-muted-foreground">{t('quotations.mail.delivery_address')}: </span>
                                {delivery.address}
                            </div>
                        ) : null}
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
