import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { type FiscalStatus, fiscalLabel, fiscalVariant } from '@/lib/fiscal';
import { type Translate, useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * A print target of the store: a printer that writes the bytes.
 */
interface PrintTarget {
    id: number;
    name: string;
    transport: string;
}

interface SaleLine {
    id: number;
    product_name: string;
    product_code: string | null;
    quantity: string;
    unit_price: string;
    discount: string;
    base_amount: string;
    tax_rate_snapshot: string | null;
    evidence_status: string | null;
    tax_amount: string;
    line_total: string;
}

interface SaleTotals {
    sub_total: string;
    discount: string;
    tax_total: string;
    rounding_adjustment: string;
    grand_total: string;
    evidence_status: string | null;
}

/**
 * A payment of the sale, with its THREE figures.
 *
 * `received` is what the customer handed over, `applied` is what the payment
 * COVERED of the sale (the truth) and `change` is what went back.
 */
interface SalePayment {
    id: number;
    payment_method_id: number | null;
    payment_method: string | null;
    type: string;
    received: string;
    applied: string;
    change: string;
}

/**
 * The SUMMARY of the payments of the sale: the sums and the GAP.
 *
 * `difference` is `applied_total` minus the total of the sale, WITH its sign.
 */
interface SalePaymentSummary {
    received_total: string;
    applied_total: string;
    change_total: string;
    total: string | null;
    difference: string | null;
    matches_total: boolean | null;
}

interface LedgerLine {
    account_code: string;
    debit: string;
    credit: string;
}

interface LedgerEntry {
    id: number;
    entry_type: string;
    business_date: string | null;
    amount: string;
    description: string | null;
    lines: LedgerLine[];
}

/**
 * The VOID of a sale: what left it out of the books.
 *
 * It is `null` in a sale that was never voided. When it is there, it says
 * WHEN it happened, WHY, which invoice lost its effect and which CREDIT NOTE
 * carries the correction.
 */
interface SaleVoid {
    reason: string | null;
    voided_at: string | null;
    document: { id: number; number: string; control_number: string | null } | null;
    note: { id: number; number: string; issue_date: string | null } | null;
}

/**
 * The REQUEST to void a sale: what the cashier asked for, and why.
 *
 * It is `null` when nobody asked for it. When it is there, its `status` says
 * where the request stands:
 *
 *  - `pending`: it waits for whoever may void the sales;
 *  - `rejected`: whoever may void said NO, and the rejection carries the
 *    reason, who said it and when;
 *  - `cancelled`: whoever asked for it took it back, with the reason;
 *  - `done`: the sale is voided, so there is nothing left to wait for.
 */
interface SaleVoidRequest {
    id: number;
    status: string;
    reason: string | null;
    requested_at: string | null;
    requested_by: { id: number; name: string } | null;
    rejected_at: string | null;
    rejected_by: { id: number; name: string } | null;
    rejection_reason: string | null;
    cancelled_at: string | null;
    cancelled_by: { id: number; name: string } | null;
    cancellation_reason: string | null;
}

interface SaleDetail {
    id: number;
    invoice_no: string | null;
    sale_date: string | null;
    status: string;
    customer: string | null;
    store: string | null;
    created_at: string | null;
    fiscal: FiscalStatus;
    print_targets: PrintTarget[];
    lines: SaleLine[];
    totals: SaleTotals | null;
    payments: SalePayment[];
    payment_summary: SalePaymentSummary;
    ledger: LedgerEntry | null;
    void: SaleVoid | null;
    day_closed: boolean;
    void_request: SaleVoidRequest | null;
    /** EVERY request of this sale, from the newest to the oldest. */
    void_request_history: SaleVoidRequest[];
}

/**
 * El color del estado de la venta.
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

/**
 * The LABEL of the state of a void request.
 *
 * The states are the ones of the domain (`pending`, `rejected`, `cancelled`
 * and `done`, which is not a state of the request but the voided sale).
 */
function requestStatusLabel(status: string, t: Translate): string {
    switch (status) {
        case 'pending':
            return t('common.pending');
        case 'rejected':
            return t('common.rejected');
        case 'cancelled':
            return t('common.cancelled');
        case 'done':
            return t('common.voided');
        default:
            return status;
    }
}

/**
 * The COLOR of the state of a void request.
 */
function requestStatusVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'pending':
            return 'secondary';
        case 'rejected':
            return 'destructive';
        case 'done':
            return 'default';
        default:
            return 'outline';
    }
}

/**
 * The OUTCOME of a void request: what closed it.
 *
 * A pending request has no outcome yet: it is waiting.
 */
function requestOutcome(request: SaleVoidRequest, t: Translate): string {
    if (request.status === 'rejected') {
        return request.rejection_reason ?? t('common.rejected');
    }

    if (request.status === 'cancelled') {
        return request.cancellation_reason ?? t('common.cancelled');
    }

    if (request.status === 'done') {
        return t('sales.show.outcome_voided');
    }

    return t('sales.show.outcome_waiting');
}

/**
 * Una fila de la tabla: la etiqueta y su valor.
 */
function Field({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="text-sm tabular-nums">{value}</dd>
        </div>
    );
}

export default function SaleShow({ sale }: { sale: SaleDetail }) {
    const { can } = usePermissions();
    const t = useTranslator();
    const [retrying, setRetrying] = useState(false);
    const [printing, setPrinting] = useState(false);
    const [delivering, setDelivering] = useState(false);
    const [fiscalError, setFiscalError] = useState<string | null>(null);
    const [voidOpen, setVoidOpen] = useState(false);
    const [voidReason, setVoidReason] = useState('');
    const [voiding, setVoiding] = useState(false);
    const [voidError, setVoidError] = useState<string | null>(null);
    const [requestOpen, setRequestOpen] = useState(false);
    const [requestReason, setRequestReason] = useState('');
    const [requesting, setRequesting] = useState(false);
    const [requestError, setRequestError] = useState<string | null>(null);
    const [rejectOpen, setRejectOpen] = useState(false);
    const [rejectReason, setRejectReason] = useState('');
    const [rejecting, setRejecting] = useState(false);
    const [rejectError, setRejectError] = useState<string | null>(null);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [cancelReason, setCancelReason] = useState('');
    const [cancelling, setCancelling] = useState(false);
    const [cancelError, setCancelError] = useState<string | null>(null);

    /**
     * The GAP between what the payments APPLIED and the total of the sale.
     *
     * It carries its sign: a sale that adds up has no gap, and a number
     * without a sign would hide which side the hole is on.
     */
    const descuadre = sale.payment_summary.difference;
    const sobra = descuadre !== null && !descuadre.startsWith('-');
    const absoluto = descuadre === null ? null : descuadre.replace('-', '');

    /**
     * The FISCAL STATUS of a VOIDED sale.
     *
     * The document of a voided sale is VOID: it was issued and it was
     * annulled, and saying "not issued" would say that it never existed.
     * The screen composes the two facts it has: the sale is cancelled and
     * the void block tells the rest.
     */
    const anulada = sale.void !== null;
    const etiquetaFiscal = anulada ? t('common.voided') : fiscalLabel(sale.fiscal.status, t);
    const colorFiscal = anulada ? 'destructive' : fiscalVariant(sale.fiscal.status);

    /**
     * The PENDING request to void this sale.
     *
     * When it is there, the reason of the request is the reason of the void:
     * the cashier wrote why, and that is the explanation the void carries.
     */
    const solicitudPendiente = sale.void_request !== null && sale.void_request.status === 'pending' ? sale.void_request : null;

    /**
     * The REJECTED request: whoever may void said NO.
     *
     * It is the notification of the rejection: the cashier sees it here,
     * with the reason, who rejected it and when. A request that is closed in
     * silence is a request the cashier never learns about.
     */
    const solicitudRechazada = sale.void_request !== null && sale.void_request.status === 'rejected' ? sale.void_request : null;

    /**
     * The CANCELLED request: whoever asked for it took it back.
     */
    const solicitudCancelada = sale.void_request !== null && sale.void_request.status === 'cancelled' ? sale.void_request : null;

    /**
     * The USER of the session: the request is MINE only when I asked for it.
     *
     * Only the one who asked can take the request back: the permission opens
     * the door, the row says whose it is.
     */
    const { auth } = usePage<SharedData>().props;

    const usuarioActual = auth?.user?.id ?? null;

    const peticionEsMia =
        solicitudPendiente !== null &&
        solicitudPendiente.requested_by !== null &&
        solicitudPendiente.requested_by.id === usuarioActual;

    /**
     * The RETRY of the fiscal issuance.
     *
     * It REUSES the reservation and does not burn numbers: a retry that
     * fails leaves the sale alone, and the screen says why.
     */
    const retryIssuance = async () => {
        setRetrying(true);
        setFiscalError(null);

        try {
            await postJson(`/ventas/${sale.id}/emision`, {});

            router.reload();
        } catch (fallo) {
            setFiscalError((fallo as Error).message);
        } finally {
            setRetrying(false);
        }
    };

    /**
     * The VOID of the sale.
     *
     * It needs a REASON: the server rejects the void without one, and the
     * reason is written in the audit trail.
     *
     * AND IT DOES NOT RETURN THE GOODS: the void is fiscal and accounting
     * only. The screen says it, because a void that looks like a return is
     * how the stock ends up wrong.
     */
    const voidSale = async () => {
        setVoiding(true);
        setVoidError(null);

        try {
            await postJson(`/ventas/${sale.id}/anulacion`, {
                reason: solicitudPendiente !== null ? solicitudPendiente.reason : voidReason,
            });

            router.reload();
        } catch (fallo) {
            setVoidError((fallo as Error).message);
        } finally {
            setVoiding(false);
        }
    };

    /**
     * The REQUEST to void this sale.
     *
     * It needs a REASON: the server rejects a request without one, and the
     * reason written is the one the void will carry.
     *
     * AND IT DOES NOT VOID ANYTHING: the sale stays in place until whoever
     * may void picks the request up.
     */
    const requestVoid = async () => {
        setRequesting(true);
        setRequestError(null);

        try {
            await postJson(`/ventas/${sale.id}/solicitud-anulacion`, { reason: requestReason });

            router.reload();
        } catch (fallo) {
            setRequestError((fallo as Error).message);
        } finally {
            setRequesting(false);
        }
    };

    /**
     * The REJECTION of the request: whoever may void says NO.
     *
     * It needs a REASON: the server rejects the rejection without one, and
     * the reason is what the cashier reads in his sale, with the name of
     * whoever wrote it.
     *
     * AND IT DOES NOT VOID ANYTHING: the sale stays in place. A rejection is
     * "I will not do it", and the void is "I did it": they are different
     * facts.
     */
    const rejectRequest = async () => {
        setRejecting(true);
        setRejectError(null);

        try {
            await postJson(`/ventas/${sale.id}/solicitud-anulacion/rechazo`, { reason: rejectReason });

            router.reload();
        } catch (fallo) {
            setRejectError((fallo as Error).message);
        } finally {
            setRejecting(false);
        }
    };

    /**
     * The CANCELLATION of the request: the one who asked takes it back.
     *
     * It needs a REASON: a request that is taken back without an explanation
     * does not say why it was taken back.
     *
     * AND IT DOES NOT VOID ANYTHING either: the sale stays in place.
     */
    const cancelRequest = async () => {
        setCancelling(true);
        setCancelError(null);

        try {
            await postJson(`/ventas/${sale.id}/solicitud-anulacion/cancelacion`, { reason: cancelReason });

            router.reload();
        } catch (fallo) {
            setCancelError((fallo as Error).message);
        } finally {
            setCancelling(false);
        }
    };

    /**
     * The PRINT of the receipt: the ticket goes to the queue of the target,
     * and the agent LAN writes the bytes.
     */
    const printReceipt = async (targetId: number) => {
        setPrinting(true);
        setFiscalError(null);

        try {
            await postJson(`/comprobantes/${sale.fiscal.document_id}/imprimir`, {
                print_target_id: targetId,
            });
        } catch (fallo) {
            setFiscalError((fallo as Error).message);
        } finally {
            setPrinting(false);
        }
    };

    /**
     * The DELIVERY of the receipt to the customer: the mail goes out again
     * with the link to the public consultation.
     *
     * It is an ACT with its own permission (`receipt.deliver`): seeing the
     * receipt is not sending it. And the server says why when it refuses:
     * a customer without an email has nowhere to receive it.
     */
    const deliverReceipt = async () => {
        setDelivering(true);
        setFiscalError(null);

        try {
            await postJson(`/ventas/${sale.id}/comprobante/entrega`, {});

            router.reload();
        } catch (fallo) {
            setFiscalError((fallo as Error).message);
        } finally {
            setDelivering(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('sales.list.title'),
            href: '/ventas',
        },
        {
            title: sale.invoice_no ?? t('sales.show.title', { id: sale.id }),
            href: `/ventas/${sale.id}`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={sale.invoice_no ?? t('sales.show.title', { id: sale.id })} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-3">
                            {sale.invoice_no ?? t('sales.show.title', { id: sale.id })}
                            <Badge variant={statusVariant(sale.status)}>{sale.status}</Badge>
                        </CardTitle>
                    </CardHeader>

                    <CardContent>
                        <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <Field label={t('sales.show.business_date')} value={sale.sale_date ?? '—'} />
                            <Field label={t('sales.show.customer')} value={sale.customer ?? t('common.walk_in_customer')} />
                            <Field label={t('sales.show.store')} value={sale.store ?? '—'} />
                            <Field label={t('sales.show.created_at')} value={sale.created_at ?? '—'} />
                        </dl>

                        {/*
                          The WARNING: the applied payments do not add up to the
                          total of the sale. The hole is a fact, and the screen
                          says it WITH the figures.
                        */}
                        {sale.payment_summary.matches_total === false && (
                            <Alert variant="destructive" className="mt-4">
                                <AlertTitle>{t('sales.show.mismatch_title')}</AlertTitle>
                                <AlertDescription>
                                    {t('sales.show.mismatch', {
                                        applied: sale.payment_summary.applied_total,
                                        total: sale.payment_summary.total ?? '—',
                                    })}
                                    {absoluto !== null && (
                                        <> — {sobra ? t('sales.show.over_by') : t('sales.show.short_by')} {absoluto}.</>
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}

                        {/*
                          The VOID: it is a SUPERVISION action, so the button
                          only appears with its permission, and never in a
                          sale that is already voided.

                          AND THE REQUEST: the cashier that made the sale does
                          not undo it, they ASK for it with their reason, and
                          whoever may void picks the request up. That is why
                          the request has its own permission, and why the two
                          buttons are not the same thing.

                          AND THE THREE WAYS OUT OF A REQUEST: the person who
                          may void can REJECT it (with a reason), and the one
                          who asked can TAKE IT BACK (with a reason). A request
                          that could not be closed would wait forever.
                        */}
                        {!anulada && sale.day_closed && (
                            <Alert className="mt-4" data-testid="sale-day-closed">
                                <AlertTitle>{t('sales.show.day_closed_title')}</AlertTitle>
                                <AlertDescription>
                                    {t('sales.show.day_closed_body')}
                                    {can('cash_day.reopen') && (
                                        <>
                                            {' '}
                                            <Link href="/caja/dia" className="underline underline-offset-4">
                                                {t('sales.show.day_closed_link')}
                                            </Link>
                                        </>
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}
                        {!anulada && (
                            <div className="mt-4 flex flex-wrap items-center justify-end gap-2">
                                {can('sales.void') && (
                                    <Link
                                        href="/ventas/solicitudes-anulacion"
                                        className="text-sm underline underline-offset-4"
                                    >
                                        {t('sales.show.pending_requests')}
                                    </Link>
                                )}

                                {can('sales.void_request') && solicitudPendiente === null && (
                                    <Button variant="outline" onClick={() => setRequestOpen(true)}>
                                        {t('sales.show.request_void')}
                                    </Button>
                                )}

                                {can('sales.void') && solicitudPendiente !== null && (
                                    <Button variant="outline" onClick={() => setRejectOpen(true)}>
                                        {t('sales.show.reject_request')}
                                    </Button>
                                )}

                                {can('sales.void_request') && peticionEsMia && (
                                    <Button variant="outline" onClick={() => setCancelOpen(true)}>
                                        {t('sales.show.cancel_request')}
                                    </Button>
                                )}

                                {can('sales.void') && (
                                    <Button variant="destructive" onClick={() => setVoidOpen(true)}>
                                        {solicitudPendiente !== null ? t('sales.show.void_requested') : t('sales.show.void_sale')}
                                    </Button>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('sales.show.fiscal_document')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <dt className="text-muted-foreground text-xs">{t('sales.show.fiscal_status')}</dt>
                                <dd className="text-sm">
                                    <Badge variant={colorFiscal}>{etiquetaFiscal}</Badge>
                                </dd>
                            </div>

                            <Field label={t('sales.show.control_number')} value={sale.fiscal.control_number ?? '—'} />

                            <Field
                                label={t('sales.show.document')}
                                value={sale.fiscal.document_id !== null ? String(sale.fiscal.document_id) : '—'}
                            />
                        </dl>

                        {sale.fiscal.message && (
                            <p className="text-destructive mt-3 text-sm">{sale.fiscal.message}</p>
                        )}

                        {fiscalError && <p className="text-destructive mt-3 text-sm">{fiscalError}</p>}

                        <div className="mt-4 flex flex-wrap gap-2">
                            {sale.fiscal.receipt_url && (
                                <Button asChild variant="outline">
                                    <a href={sale.fiscal.receipt_url} target="_blank" rel="noreferrer">
                                        {t('sales.show.view_receipt')}
                                    </a>
                                </Button>
                            )}

                            {sale.fiscal.can_retry && can('sales.fiscal_retry') && (
                                <Button onClick={retryIssuance} disabled={retrying}>
                                    {retrying ? t('common.retrying') : t('sales.show.retry_issuance')}
                                </Button>
                            )}

                            {sale.fiscal.receipt_url &&
                                can('receipt.print') &&
                                sale.print_targets.map((target) => (
                                    <Button
                                        key={target.id}
                                        variant="outline"
                                        onClick={() => printReceipt(target.id)}
                                        disabled={printing}
                                    >
                                        {printing ? t('common.queueing') : t('sales.show.print_to', { name: target.name })}
                                    </Button>
                                ))}

                            {/*
                              The DELIVERY to the customer: the mail with the
                              link to the public consultation.

                              It is an ACT with its own permission: seeing the
                              receipt is not sending it. And it only appears
                              when there IS a receipt to send.
                            */}
                            {sale.fiscal.receipt_url && can('receipt.deliver') && (
                                <Button variant="outline" onClick={deliverReceipt} disabled={delivering}>
                                    {delivering ? t('common.sending') : t('sales.show.send_receipt')}
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/*
                  The VOID: the block that says this sale was annulled, WHY,
                  and which credit note carries the correction.

                  AND IT SAYS WHAT IT DID NOT DO: the goods are NOT back in
                  the warehouse. A void that looks like a return is how the
                  stock ends up wrong.
                */}
                {sale.void !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.voided_sale')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Field label={t('sales.show.voided_at')} value={sale.void.voided_at ?? '—'} />
                                <Field label={t('common.reason')} value={sale.void.reason ?? '—'} />
                                <Field label={t('sales.show.invoice')} value={sale.void.document?.number ?? '—'} />
                                <Field
                                    label={t('sales.show.control_number')}
                                    value={sale.void.document?.control_number ?? '—'}
                                />
                                <Field label={t('sales.show.credit_note')} value={sale.void.note?.number ?? t('common.none')} />
                                <Field
                                    label={t('sales.show.credit_note_date')}
                                    value={sale.void.note?.issue_date ?? '—'}
                                />
                            </dl>

                            <Alert variant="destructive" className="mt-4">
                                <AlertTitle>{t('sales.show.goods_not_returned_title')}</AlertTitle>
                                <AlertDescription>{t('sales.show.goods_not_returned_body')}</AlertDescription>
                            </Alert>

                            {/*
                              NO CREDIT NOTE: the sale had no issued document, so there was nothing to
                              annul before the authority. The screen says it, because a void without
                              a note looks like a void that forgot to issue it.
                            */}
                            {sale.void.note === null && (
                                <p className="text-muted-foreground mt-3 text-sm">{t('sales.show.no_credit_note')}</p>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/*
                  The PENDING REQUEST: what the cashier asked for, and why.

                  AND IT SAYS WHO HAS TO ACT: the request is not an approval,
                  it is a queue entry. Whoever may void picks it up from the
                  sale and voids it there.
                */}
                {solicitudPendiente !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.void_requested_title')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Field label={t('sales.show.requested_at')} value={solicitudPendiente.requested_at ?? '—'} />
                                <Field
                                    label={t('sales.show.requested_by')}
                                    value={solicitudPendiente.requested_by?.name ?? '—'}
                                />
                                <Field label={t('common.status')} value={t('common.pending')} />
                            </dl>

                            <div className="mt-4">
                                <dt className="text-muted-foreground text-xs">{t('common.reason')}</dt>
                                <dd className="text-sm">{solicitudPendiente.reason ?? '—'}</dd>
                            </div>

                            <Alert className="mt-4">
                                <AlertTitle>{t('sales.show.not_voided_yet_title')}</AlertTitle>
                                <AlertDescription>{t('sales.show.not_voided_yet_body')}</AlertDescription>
                            </Alert>
                        </CardContent>
                    </Card>
                )}

                {/*
                  The REJECTED REQUEST: the notification of the rejection.

                  It is what the cashier sees when whoever may void said NO:
                  the reason of the request, the reason of the rejection, who
                  rejected it and when. A rejection that is not on the screen
                  is a rejection the cashier never learns about.
                */}
                {solicitudRechazada !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.rejected_title')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Field label={t('sales.show.requested_at')} value={solicitudRechazada.requested_at ?? '—'} />
                                <Field
                                    label={t('sales.show.requested_by')}
                                    value={solicitudRechazada.requested_by?.name ?? '—'}
                                />
                                <Field label={t('sales.show.rejected_at')} value={solicitudRechazada.rejected_at ?? '—'} />
                                <Field
                                    label={t('sales.show.rejected_by')}
                                    value={solicitudRechazada.rejected_by?.name ?? '—'}
                                />
                            </dl>

                            <div className="mt-4">
                                <dt className="text-muted-foreground text-xs">{t('sales.show.reason_of_request')}</dt>
                                <dd className="text-sm">{solicitudRechazada.reason ?? '—'}</dd>
                            </div>

                            <div className="mt-4">
                                <dt className="text-muted-foreground text-xs">{t('sales.show.reason_of_rejection')}</dt>
                                <dd className="text-sm">{solicitudRechazada.rejection_reason ?? '—'}</dd>
                            </div>

                            <Alert className="mt-4">
                                <AlertTitle>{t('sales.show.not_voided_title')}</AlertTitle>
                                <AlertDescription>{t('sales.show.not_voided_body')}</AlertDescription>
                            </Alert>
                        </CardContent>
                    </Card>
                )}

                {/*
                  The CANCELLED REQUEST: whoever asked for it took it back.

                  It says who and when, and why: a request that is taken back
                  without an explanation does not say why it was taken back.
                */}
                {solicitudCancelada !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.cancelled_title')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Field label={t('sales.show.requested_at')} value={solicitudCancelada.requested_at ?? '—'} />
                                <Field
                                    label={t('sales.show.requested_by')}
                                    value={solicitudCancelada.requested_by?.name ?? '—'}
                                />
                                <Field label={t('sales.show.cancelled_at')} value={solicitudCancelada.cancelled_at ?? '—'} />
                                <Field
                                    label={t('sales.show.cancelled_by')}
                                    value={solicitudCancelada.cancelled_by?.name ?? '—'}
                                />
                            </dl>

                            <div className="mt-4">
                                <dt className="text-muted-foreground text-xs">{t('sales.show.reason_of_request')}</dt>
                                <dd className="text-sm">{solicitudCancelada.reason ?? '—'}</dd>
                            </div>

                            <div className="mt-4">
                                <dt className="text-muted-foreground text-xs">{t('sales.show.reason_of_cancellation')}</dt>
                                <dd className="text-sm">{solicitudCancelada.cancellation_reason ?? '—'}</dd>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/*
                  The HISTORY: EVERY request of this sale, from the newest to
                  the oldest.

                  A request that is replaced by another one does not
                  disappear: the sale keeps the story of what was asked, who
                  asked it and how it ended.
                */}
                {sale.void_request_history.length > 1 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.history_title')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.show.requested_at')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.show.requested_by')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.reason')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.show.outcome')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {sale.void_request_history.map((request) => (
                                            <tr key={request.id} className="border-b last:border-0">
                                                <td className="px-2 py-2">
                                                    <Badge variant={requestStatusVariant(request.status)}>
                                                        {requestStatusLabel(request.status, t)}
                                                    </Badge>
                                                </td>
                                                <td className="px-2 py-2 whitespace-nowrap">
                                                    {request.requested_at ?? '—'}
                                                </td>
                                                <td className="px-2 py-2">{request.requested_by?.name ?? '—'}</td>
                                                <td className="px-2 py-2">{request.reason ?? '—'}</td>
                                                <td className="px-2 py-2">{requestOutcome(request, t)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('sales.show.lines')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        {sale.lines.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('sales.show.no_lines')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('sales.show.product')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.quantity')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.show.unit_price')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.show.taxable_base')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.show.tax_rate')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.tax')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('sales.show.line_total')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {sale.lines.map((line) => (
                                            <tr key={line.id} className="border-b last:border-0">
                                                <td className="px-2 py-2">
                                                    <span className="block">{line.product_name}</span>
                                                    {line.product_code && (
                                                        <span className="text-muted-foreground text-xs">{line.product_code}</span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">{line.quantity}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{line.unit_price}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{line.base_amount}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {line.tax_rate_snapshot === null ? '—' : `${line.tax_rate_snapshot}%`}
                                                    {line.evidence_status && (
                                                        <span className="text-muted-foreground block text-xs">{line.evidence_status}</span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">{line.tax_amount}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{line.line_total}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.totals')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            {sale.totals === null ? (
                                <p className="text-muted-foreground text-sm">{t('sales.show.no_totals')}</p>
                            ) : (
                                <dl className="grid gap-3 text-sm">
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">{t('common.subtotal')}</dt>
                                        <dd className="tabular-nums">{sale.totals.sub_total}</dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">{t('common.discount')}</dt>
                                        <dd className="tabular-nums">{sale.totals.discount}</dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">{t('common.tax')}</dt>
                                        <dd className="tabular-nums">{sale.totals.tax_total}</dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">{t('common.rounding_adjustment')}</dt>
                                        <dd className="tabular-nums">{sale.totals.rounding_adjustment}</dd>
                                    </div>
                                    <div className="flex justify-between border-t pt-3 font-medium">
                                        <dt>{t('common.total')}</dt>
                                        <dd className="tabular-nums">{sale.totals.grand_total}</dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt>{t('sales.show.applied_to_sale')}</dt>
                                        <dd className="tabular-nums">{sale.payment_summary.applied_total}</dd>
                                    </div>
                                    {sale.totals.evidence_status && (
                                        <div className="flex justify-between">
                                            <dt className="text-muted-foreground">{t('sales.show.evidence')}</dt>
                                            <dd>{sale.totals.evidence_status}</dd>
                                        </div>
                                    )}
                                </dl>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('sales.show.payments')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            {sale.payments.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{t('sales.show.no_payments')}</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="px-2 py-2 text-left font-medium">{t('common.payment_method')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('common.type')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('common.received')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('common.applied')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('common.change')}</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {sale.payments.map((payment) => (
                                                <tr key={payment.id} className="border-b last:border-0">
                                                    <td className="px-2 py-2">
                                                        <span className="block">{payment.payment_method ?? t('common.payment')}</span>
                                                        {payment.type === 'credit' && (
                                                            <span className="text-muted-foreground block text-xs">
                                                                {t('sales.show.credit_is_not_money')}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-2">{payment.type}</td>
                                                    <td className="px-2 py-2 text-right tabular-nums">
                                                        {payment.received}
                                                    </td>
                                                    <td className="px-2 py-2 text-right font-medium tabular-nums">
                                                        {payment.applied}
                                                    </td>
                                                    <td className="px-2 py-2 text-right tabular-nums">
                                                        {payment.change === '0.0000' ? '—' : payment.change}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>

                                        <tfoot>
                                            <tr className="border-t">
                                                <td className="px-2 py-2 font-medium" colSpan={2}>
                                                    {t('sales.show.totals')}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {sale.payment_summary.received_total}
                                                </td>
                                                <td className="px-2 py-2 text-right font-semibold tabular-nums">
                                                    {sale.payment_summary.applied_total}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {sale.payment_summary.change_total}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('sales.show.ledger_entry')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        {sale.ledger === null ? (
                            <p className="text-muted-foreground text-sm">{t('sales.show.no_ledger_entry')}</p>
                        ) : (
                            <div className="space-y-3">
                                <dl className="grid gap-4 sm:grid-cols-3">
                                    <Field label={t('common.type')} value={sale.ledger.entry_type} />
                                    <Field label={t('sales.show.business_date')} value={sale.ledger.business_date ?? '—'} />
                                    <Field label={t('common.total')} value={sale.ledger.amount} />
                                </dl>

                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="px-2 py-2 text-left font-medium">{t('sales.show.account')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('sales.show.debit')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('sales.show.credit')}</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {sale.ledger.lines.map((line, index) => (
                                                <tr key={`${line.account_code}-${index}`} className="border-b last:border-0">
                                                    <td className="px-2 py-2">{line.account_code}</td>
                                                    <td className="px-2 py-2 text-right tabular-nums">{line.debit}</td>
                                                    <td className="px-2 py-2 text-right tabular-nums">{line.credit}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <p className="text-muted-foreground text-sm">
                    <Link href="/ventas" className="underline underline-offset-4">
                        {t('sales.show.back')}
                    </Link>
                </p>

                {/*
                  The REQUEST DIALOG: the reason is REQUIRED, because the
                  reason written here is the reason the void will carry.
                */}
                <Dialog
                    open={requestOpen}
                    onOpenChange={(value) => {
                        setRequestOpen(value);

                        if (!value) {
                            setRequestReason('');
                            setRequestError(null);
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('sales.show.request_dialog_title')}</DialogTitle>
                            <DialogDescription>{t('sales.show.request_dialog_body')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="void-request-reason">{t('common.reason')}</Label>
                            <textarea
                                id="void-request-reason"
                                rows={3}
                                value={requestReason}
                                onChange={(event) => setRequestReason(event.target.value)}
                                placeholder={t('sales.show.request_reason_placeholder')}
                                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            />

                            {requestError && <p className="text-destructive text-sm">{requestError}</p>}
                        </div>

                        <DialogFooter>
                            <Button variant="outline" onClick={() => setRequestOpen(false)}>
                                {t('common.cancel')}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={requestVoid}
                                disabled={requesting || requestReason.trim() === ''}
                            >
                                {requesting ? t('common.requesting') : t('sales.show.request_void')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/*
                  The REJECTION DIALOG: the reason is REQUIRED, because the
                  cashier reads it in his sale, with the name of whoever wrote
                  it.

                  And it says what a rejection is NOT: the sale is not
                  voided.
                */}
                <Dialog
                    open={rejectOpen}
                    onOpenChange={(value) => {
                        setRejectOpen(value);

                        if (!value) {
                            setRejectReason('');
                            setRejectError(null);
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('sales.show.reject_dialog_title')}</DialogTitle>
                            <DialogDescription>{t('sales.show.reject_dialog_body')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="void-reject-reason">{t('sales.show.reason_of_rejection')}</Label>
                            <textarea
                                id="void-reject-reason"
                                rows={3}
                                value={rejectReason}
                                onChange={(event) => setRejectReason(event.target.value)}
                                placeholder={t('sales.show.reject_reason_placeholder')}
                                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            />

                            {rejectError && <p className="text-destructive text-sm">{rejectError}</p>}
                        </div>

                        <DialogFooter>
                            <Button variant="outline" onClick={() => setRejectOpen(false)}>
                                {t('common.cancel')}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={rejectRequest}
                                disabled={rejecting || rejectReason.trim() === ''}
                            >
                                {rejecting ? t('common.rejecting') : t('sales.show.reject_request')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/*
                  The CANCELLATION DIALOG: the reason is REQUIRED, because a
                  request that is taken back without an explanation does not
                  say why it was taken back.
                */}
                <Dialog
                    open={cancelOpen}
                    onOpenChange={(value) => {
                        setCancelOpen(value);

                        if (!value) {
                            setCancelReason('');
                            setCancelError(null);
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('sales.show.cancel_dialog_title')}</DialogTitle>
                            <DialogDescription>{t('sales.show.cancel_dialog_body')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="void-cancel-reason">{t('sales.show.reason_of_cancellation')}</Label>
                            <textarea
                                id="void-cancel-reason"
                                rows={3}
                                value={cancelReason}
                                onChange={(event) => setCancelReason(event.target.value)}
                                placeholder={t('sales.show.cancel_reason_placeholder')}
                                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            />

                            {cancelError && <p className="text-destructive text-sm">{cancelError}</p>}
                        </div>

                        <DialogFooter>
                            <Button variant="outline" onClick={() => setCancelOpen(false)}>
                                {t('common.cancel')}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={cancelRequest}
                                disabled={cancelling || cancelReason.trim() === ''}
                            >
                                {cancelling ? t('common.cancelling') : t('sales.show.cancel_request')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/*
                  The VOID DIALOG: the reason is REQUIRED, and the dialog says
                  what the void does NOT do.

                  The credit note takes a number of its own in the series of
                  the invoice, and the invoice is voided: the number that was
                  published is never published again.
                */}
                <Dialog
                    open={voidOpen}
                    onOpenChange={(value) => {
                        setVoidOpen(value);

                        if (!value) {
                            setVoidReason('');
                            setVoidError(null);
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('sales.show.void_dialog_title')}</DialogTitle>
                            <DialogDescription>{t('sales.show.void_dialog_body')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <Label htmlFor="void-reason">{t('common.reason')}</Label>
                            <textarea
                                id="void-reason"
                                rows={3}
                                value={solicitudPendiente !== null ? (solicitudPendiente.reason ?? '') : voidReason}
                                onChange={(event) => setVoidReason(event.target.value)}
                                disabled={solicitudPendiente !== null}
                                placeholder={t('sales.show.void_reason_placeholder')}
                                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                            />

                            {/*
                              The REASON of a pending request is not rewritten:
                              it is the reason the cashier wrote, and it is the
                              reason the void carries.
                            */}
                            {solicitudPendiente !== null && (
                                <p className="text-muted-foreground text-sm">
                                    {t('sales.show.pending_reason_note', {
                                        name: solicitudPendiente.requested_by?.name ?? t('sales.show.the_cashier'),
                                    })}
                                </p>
                            )}

                            {voidError && <p className="text-destructive text-sm">{voidError}</p>}

                            <Alert variant="destructive">
                                <AlertTitle>{t('sales.show.goods_not_returned_short_title')}</AlertTitle>
                                <AlertDescription>{t('sales.show.goods_not_returned_short_body')}</AlertDescription>
                            </Alert>
                        </div>

                        <DialogFooter>
                            <Button variant="outline" onClick={() => setVoidOpen(false)}>
                                {t('common.cancel')}
                            </Button>
                            <Button
                                variant="destructive"
                                onClick={voidSale}
                                disabled={voiding || (solicitudPendiente === null && voidReason.trim() === '')}
                            >
                                {voiding ? t('common.voiding') : t('sales.show.void_action')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
