import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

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
 * A QUOTA of the loan: the calendar of what is owed and when.
 *
 * The amounts are DECIMAL STRINGS: the columns are `numeric(25,4)` and a
 * `float` is not money.
 */
export interface LoanQuota {
    id: number;
    number: number;
    due_date: string;
    amount: string;
    paid_amount: string;
    status: 'pending' | 'paid' | 'overdue';
}

/**
 * A PAYMENT of the loan: the money that came in.
 */
export interface LoanPayment {
    id: number;
    amount: string;
    date: string;
    reference_no: string | null;
    created_by: number | null;
    created_at: string;
}

export interface LoanSheet {
    id: number;
    reference_no: string | null;
    status: 'draft' | 'active' | 'paid' | 'cancelled';
    customer: { id: number; name: string };
    principal: string;
    interest_percentage: string;
    installment_count: number;
    date: string;
    notes: string | null;
    total: string;
    paid: string;
    due: string;
    quotas: LoanQuota[];
    payments: LoanPayment[];
    can_activate: boolean;
    can_collect: boolean;
    can_cancel: boolean;
}

export interface LoansShowProps {
    loan: LoanSheet;
    currency: PosCurrency;
    business_date: string;
}

/**
 * The SHEET of a loan: the money the store gave, its calendar and what is
 * left of it.
 *
 * AND THE SCREEN IS OF THREE WRITINGS: giving the MONEY (the cash of the day
 * goes down), collecting it (the cash of the day goes up) and closing the
 * PAPER (the loan is cancelled, with its reason). A loan is never modified:
 * its terms are the promise of the business.
 */
export default function LoansShow({ loan, currency }: LoansShowProps) {
    const t = useTranslator();
    const [importe, setImporte] = useState('');
    const [motivo, setMotivo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [aviso, setAviso] = useState<string | null>(null);

    /**
     * The STATE of a loan, as the screen says it.
     */
    const etiquetaEstado = (): string => {
        if (loan.status === 'active') {
            return t('loans.status.active');
        }

        if (loan.status === 'paid') {
            return t('loans.status.paid');
        }

        if (loan.status === 'cancelled') {
            return t('loans.status.cancelled');
        }

        return t('loans.status.draft');
    };

    /**
     * The MONEY: the cash of the day goes down and the debt of the customer is
     * born.
     */
    const activar = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/prestamos/${loan.id}/activacion`, {});

            setAviso(t('loans.show.activated_done'));

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };

    /**
     * The PAYMENT: the cash of the day goes up and the debt goes down.
     */
    const cobrar = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/prestamos/${loan.id}/pago`, { amount: importe });

            setAviso(t('loans.show.collected_done'));

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };

    /**
     * The CANCELLATION: the paper is closed, with its reason.
     */
    const cancelar = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/prestamos/${loan.id}/cancelacion`, { reason: motivo });

            setAviso(t('loans.show.cancel_done'));

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('loans.index.title'),
            href: '/prestamos',
        },
        {
            title: loan.reference_no ?? `#${loan.id}`,
            href: `/prestamos/${loan.id}`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('loans.show.title', { reference: loan.reference_no ?? `#${loan.id}` })} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-3 text-base" data-testid="loan-reference">
                            {loan.reference_no ?? `#${loan.id}`}
                            <Badge
                                variant={loan.status === 'cancelled' ? 'destructive' : 'secondary'}
                                data-testid="loan-status"
                            >
                                {etiquetaEstado()}
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            {t('loans.show.customer')}: {loan.customer.name} · {loan.date}
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4">
                        {aviso !== null && (
                            <p className="text-sm" data-testid="loan-notice">
                                {aviso}
                            </p>
                        )}

                        {error !== null && (
                            <p className="text-destructive text-sm" data-testid="loan-error">
                                {error}
                            </p>
                        )}

                        <div className="flex flex-col gap-1">
                            <h2 className="font-medium">{t('loans.show.figures')}</h2>

                            <div className="flex justify-between">
                                <span>{t('loans.show.principal')}</span>
                                <span data-testid="loan-principal">{formatAmount(loan.principal, currency)}</span>
                            </div>

                            <div className="flex justify-between">
                                <span>{t('loans.show.interest')}</span>
                                <span data-testid="loan-interest">{loan.interest_percentage} %</span>
                            </div>

                            <div className="flex justify-between">
                                <span>{t('loans.show.total')}</span>
                                <span data-testid="loan-total">{formatAmount(loan.total, currency)}</span>
                            </div>

                            <div className="flex justify-between">
                                <span>{t('loans.show.paid')}</span>
                                <span data-testid="loan-paid">{formatAmount(loan.paid, currency)}</span>
                            </div>

                            <div className="flex justify-between">
                                <span>{t('loans.show.due')}</span>
                                <span data-testid="loan-due">{formatAmount(loan.due, currency)}</span>
                            </div>
                        </div>

                        <div className="flex flex-col gap-2">
                            <h2 className="font-medium">{t('loans.show.quotas')}</h2>

                            {loan.quotas.map((quota) => (
                                <div
                                    key={quota.id}
                                    className="flex items-center justify-between border-b py-2 last:border-b-0"
                                    data-testid="loan-quota"
                                >
                                    <span className="text-sm">
                                        {quota.number} · {quota.due_date}
                                    </span>

                                    <span data-testid="loan-quota-amount">
                                        {formatAmount(quota.amount, currency)}
                                    </span>
                                </div>
                            ))}
                        </div>

                        {loan.payments.length > 0 && (
                            <div className="flex flex-col gap-2">
                                <h2 className="font-medium">{t('loans.show.payments')}</h2>

                                {loan.payments.map((pago) => (
                                    <div
                                        key={pago.id}
                                        className="flex items-center justify-between border-b py-2 last:border-b-0"
                                        data-testid="loan-payment"
                                    >
                                        <span className="text-sm">{pago.date}</span>

                                        <span>{formatAmount(pago.amount, currency)}</span>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="flex flex-wrap items-end gap-3">
                            {loan.can_activate && (
                                <Button onClick={activar} data-testid="loan-activate">
                                    {t('loans.show.activate')}
                                </Button>
                            )}

                            {loan.can_collect && (
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor="importe">{t('loans.show.collect_amount')}</Label>
                                    <div className="flex items-end gap-2">
                                        <Input
                                            id="importe"
                                            value={importe}
                                            onChange={(evento) => setImporte(evento.target.value)}
                                            data-testid="loan-collect-amount"
                                        />
                                        <Button onClick={cobrar} data-testid="loan-collect">
                                            {t('loans.show.collect')}
                                        </Button>
                                    </div>
                                </div>
                            )}

                            {loan.can_cancel && (
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor="motivo">{t('loans.show.cancel_reason')}</Label>
                                    <div className="flex items-end gap-2">
                                        <Input
                                            id="motivo"
                                            value={motivo}
                                            onChange={(evento) => setMotivo(evento.target.value)}
                                            data-testid="loan-cancel-reason"
                                        />
                                        <Button
                                            variant="destructive"
                                            onClick={cancelar}
                                            data-testid="loan-cancel"
                                        >
                                            {t('loans.show.cancel')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
