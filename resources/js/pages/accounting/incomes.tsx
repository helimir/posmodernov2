import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { usePermissions } from '@/lib/permissions';
import { Plus } from 'lucide-react';
import { useState } from 'react';

/**
 * An income of the listing, as the backend hands it over.
 *
 * An income is money that COMES IN and that does not come from a sale. The
 * `amount` is a DECIMAL STRING, and `payment_type` says where the money
 * entered: the drawer of the till or a bank account.
 */
export interface IncomeRow {
    id: number;
    amount: string;
    description: string | null;
    reference: string | null;
    business_date: string;
    status: 'recorded' | 'cancelled';
    payment_type: 'cash' | 'bank';
    bank_account_id: number | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    source: { code: string; name: string; account_code: string | null } | null;
}

/**
 * An origin of income, with the account it is credited to.
 */
export interface IncomeSource {
    id: number;
    code: string;
    name: string;
    account_code: string | null;
}

/**
 * A bank account of the store, with its ledger account.
 */
export interface BankAccountOption {
    id: number;
    name: string;
    account_code: string;
}

export interface IncomesProps {
    incomes: IncomeRow[];
    sources: IncomeSource[];
    bank_accounts: BankAccountOption[];
    currency: PosCurrency;
    business_date: string;
    store: { id: number; name: string; code_name: string | null };
}

/**
 * The value that means "the cash of the till".
 */
const CASH = 'cash';

/**
 * The draft of the ALTA: the amount, the origin and where the money enters.
 */
interface IncomeDraft {
    amount: string;
    income_source_id: string;
    payment_type: string;
    bank_account_id: string;
    description: string;
    reference: string;
}

/**
 * The INCOMES of the store: the money that comes in and does not come from a
 * sale.
 */
export default function Incomes({ incomes, sources, bank_accounts, currency, business_date, store }: IncomesProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [creating, setCreating] = useState(false);
    const [cancelling, setCancelling] = useState<IncomeRow | null>(null);
    const [reason, setReason] = useState('');
    const [draft, setDraft] = useState<IncomeDraft>({
        amount: '',
        income_source_id: '',
        payment_type: CASH,
        bank_account_id: '',
        description: '',
        reference: '',
    });

    /**
     * The ALTA: the income is born in the server and its ledger entry is
     * written there.
     */
    const createIncome = async () => {
        setError(null);
        setSaving(true);

        try {
            await postJson('/api/contabilidad/ingresos', {
                amount: draft.amount,
                income_source_id: draft.income_source_id === '' ? null : Number(draft.income_source_id),
                payment_type: draft.payment_type,
                bank_account_id:
                    draft.payment_type === 'bank' && draft.bank_account_id !== '' ? Number(draft.bank_account_id) : null,
                description: draft.description,
                reference: draft.reference,
            });

            setCreating(false);
            setDraft({
                amount: '',
                income_source_id: '',
                payment_type: CASH,
                bank_account_id: '',
                description: '',
                reference: '',
            });
            router.reload({ only: ['incomes'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('accounting.incomes.create_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The CANCEL: the income is MARKED, never deleted, and it needs a reason.
     */
    const cancelIncome = async () => {
        if (cancelling === null) {
            return;
        }

        setError(null);
        setSaving(true);

        try {
            await postJson(`/api/contabilidad/ingresos/${cancelling.id}/anular`, { reason });

            setCancelling(null);
            setReason('');
            router.reload({ only: ['incomes'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('accounting.incomes.cancel_error'));
        } finally {
            setSaving(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.incomes'),
            href: '/contabilidad/ingresos',
        },
    ];

    /**
     * The name of the bank account an income entered.
     */
    const nombreDelBanco = (id: number | null): string => {
        if (id === null) {
            return '';
        }

        return bank_accounts.find((banco) => banco.id === id)?.name ?? '';
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.incomes')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm">{error}</CardDescription>
                        </CardHeader>
                    </Card>
                )}

                <Card>
                    <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
                        <div>
                            <CardTitle className="text-base">
                                {incomes.length} {incomes.length === 1 ? 'income' : 'incomes'}
                                <span className="text-muted-foreground ml-2 text-sm font-normal">in {store.name}</span>
                            </CardTitle>
                            <CardDescription className="mt-1.5">
                                {t('common.business_date')} {business_date}. An income is money that comes in and does not come from a
                                sale. It is born in the register of the store and its ledger entry is written from it.
                                Entered in the till, it raises the cash of the day; entered in the bank, it does not.
                            </CardDescription>
                        </div>

                        {can('income.create') && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    setError(null);
                                    setDraft({
                                        amount: '',
                                        income_source_id: sources[0]?.id.toString() ?? '',
                                        payment_type: CASH,
                                        bank_account_id: '',
                                        description: '',
                                        reference: '',
                                    });
                                    setCreating(true);
                                }}
                            >
                                <Plus />
                                {t('accounting.incomes.new')}
                            </Button>
                        )}
                    </CardHeader>

                    <CardContent>
                        {incomes.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('accounting.incomes.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.date')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.origin')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.description')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.amount')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.entered_in')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {incomes.map((ingreso) => (
                                            <tr
                                                key={ingreso.id}
                                                className={
                                                    ingreso.status === 'recorded'
                                                        ? 'border-b last:border-0'
                                                        : 'border-b last:border-0 text-muted-foreground'
                                                }
                                            >
                                                <td className="px-2 py-2 tabular-nums">{ingreso.business_date}</td>
                                                <td className="px-2 py-2">{ingreso.source?.name ?? '—'}</td>
                                                <td className="px-2 py-2">{ingreso.description ?? '—'}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(ingreso.amount, currency)}
                                                </td>
                                                <td className="px-2 py-2">
                                                    {ingreso.payment_type === 'cash'
                                                        ? 'Cash'
                                                        : nombreDelBanco(ingreso.bank_account_id)}
                                                </td>
                                                <td className="px-2 py-2">
                                                    <Badge variant={ingreso.status === 'recorded' ? 'default' : 'secondary'}>
                                                        {ingreso.status === 'recorded' ? 'Recorded' : 'Cancelled'}
                                                    </Badge>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end">
                                                        {can('income.cancel') && ingreso.status === 'recorded' && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setError(null);
                                                                    setReason('');
                                                                    setCancelling(ingreso);
                                                                }}
                                                            >
                                                                {t('common.cancel')}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* El ALTA: el importe, el origen y donde entra el dinero. */}
            <Dialog
                open={creating}
                onOpenChange={(open) => {
                    if (!open) {
                        setCreating(false);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('accounting.incomes.new')}</DialogTitle>
                        <DialogDescription>
                            {t('accounting.incomes.born_in_register')}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="income-amount">{t('common.amount')}</Label>
                            <Input
                                id="income-amount"
                                value={draft.amount}
                                onChange={(event) => setDraft({ ...draft, amount: event.target.value })}
                                placeholder={t('accounting.incomes.amount_example')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="income-source">{t('common.origin')}</Label>
                            <Select
                                value={draft.income_source_id}
                                onValueChange={(value) => setDraft({ ...draft, income_source_id: value })}
                            >
                                <SelectTrigger id="income-source" aria-label={t('accounting.incomes.origin_hint')}>
                                    <SelectValue placeholder={t('common.origin')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {sources.map((origen) => (
                                        <SelectItem key={origen.id} value={origen.id.toString()}>
                                            {origen.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="income-payment">{t('common.entered_in')}</Label>
                            <Select
                                value={draft.payment_type}
                                onValueChange={(value) => setDraft({ ...draft, payment_type: value })}
                            >
                                <SelectTrigger id="income-payment" aria-label={t('accounting.incomes.where_enters')}>
                                    <SelectValue placeholder={t('common.entered_in')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={CASH}>{t('common.cash')}</SelectItem>
                                    <SelectItem value="bank">{t('common.bank_account')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {draft.payment_type === 'bank' && (
                            <div className="grid gap-2">
                                <Label htmlFor="income-bank">{t('common.bank_account')}</Label>
                                <Select
                                    value={draft.bank_account_id}
                                    onValueChange={(value) => setDraft({ ...draft, bank_account_id: value })}
                                >
                                    <SelectTrigger id="income-bank" aria-label={t('accounting.incomes.bank_of_income')}>
                                        <SelectValue placeholder={t('common.bank_account')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {bank_accounts.map((banco) => (
                                            <SelectItem key={banco.id} value={banco.id.toString()}>
                                                {banco.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="income-description">{t('common.description')}</Label>
                            <Input
                                id="income-description"
                                value={draft.description}
                                onChange={(event) => setDraft({ ...draft, description: event.target.value })}
                                placeholder={t('accounting.incomes.description_example')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="income-reference">{t('common.reference')}</Label>
                            <Input
                                id="income-reference"
                                value={draft.reference}
                                onChange={(event) => setDraft({ ...draft, reference: event.target.value })}
                                placeholder={t('accounting.expenses.reference_example')}
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCreating(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={saving} onClick={createIncome}>
                            {t('accounting.incomes.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* La ANULACION: el motivo es obligatorio. */}
            <Dialog
                open={cancelling !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelling(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('accounting.incomes.cancel_title')}</DialogTitle>
                        <DialogDescription>
                            The income will be MARKED, never deleted, and its ledger entry will be reversed. The reason is
                            mandatory.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="income-reason">{t('common.reason')}</Label>
                        <Input
                            id="income-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            placeholder={t('accounting.expenses.reason_example')}
                        />
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCancelling(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={saving} onClick={cancelIncome}>
                            {t('accounting.incomes.cancel_action')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
