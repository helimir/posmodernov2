import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { usePermissions } from '@/lib/permissions';
import { Plus } from 'lucide-react';
import { useState } from 'react';

/**
 * A supplier of the listing, as the backend hands it over.
 *
 * `balance` and `due` are DECIMAL STRINGS: the columns are `numeric(25,4)`
 * and a `float` is not money. The `balance` is the DERIVED saldo of the store
 * with the supplier, WITH ITS SIGN: it comes from its purchases, its returns,
 * its payments and the movements of its book, never from a counter that is
 * written by hand. A NEGATIVE balance is an ADVANCE (the supplier owes the
 * store). The `due` is the part the store OWES: the max(0, balance).
 */
export interface SupplierRow {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    tax_id: string | null;
    balance: string;
    due: string;
}

export interface SuppliersProps {
    suppliers: SupplierRow[];
    currency: PosCurrency;
    business_date: string;
    store: { id: number; name: string; code_name: string | null };
}

/**
 * The SUPPLIERS of the store: who the store buys from, and what it owes.
 */
export default function Suppliers({ suppliers, currency, business_date, store }: SuppliersProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [creating, setCreating] = useState(false);
    const [draft, setDraft] = useState({ name: '', email: '', phone: '', tax_id: '' });

    /**
     * The ALTA: the supplier is born in the server, with its sheet in the
     * store. The balance is never written here: it is derived from the
     * purchases and the returns.
     */
    const createSupplier = async () => {
        setError(null);
        setSaving(true);

        try {
            await postJson('/api/proveedores', {
                name: draft.name,
                email: draft.email,
                phone: draft.phone,
                tax_id: draft.tax_id,
            });

            setCreating(false);
            setDraft({ name: '', email: '', phone: '', tax_id: '' });
            router.reload({ only: ['suppliers'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('purchasing.suppliers.create_error'));
        } finally {
            setSaving(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.suppliers'),
            href: '/proveedores',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.suppliers')} />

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
                                {suppliers.length} {suppliers.length === 1 ? t('purchasing.suppliers.count_one') : t('purchasing.suppliers.count_many')}
                                <span className="text-muted-foreground ml-2 text-sm font-normal">in {store.name}</span>
                            </CardTitle>
                            <CardDescription className="mt-1.5">
                                {t('common.business_date')} {business_date}. The balance is DERIVED from the
                                supplier's purchases, its returns and the movements of its book: it is never a
                                counter written by hand. The due is the part the store owes.
                            </CardDescription>
                        </div>

                        {can('supplier.create') && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    setError(null);
                                    setDraft({ name: '', email: '', phone: '', tax_id: '' });
                                    setCreating(true);
                                }}
                            >
                                <Plus />
                                {t('purchasing.suppliers.new')}
                            </Button>
                        )}
                    </CardHeader>

                    <CardContent>
                        {suppliers.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('purchasing.suppliers.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.tax_id')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.phone')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.balance')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.due')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {suppliers.map((proveedor) => (
                                            <tr key={proveedor.id} className="border-b last:border-0">
                                                <td className="px-2 py-2">{proveedor.name}</td>
                                                <td className="px-2 py-2">{proveedor.tax_id ?? '—'}</td>
                                                <td className="px-2 py-2">{proveedor.phone ?? '—'}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(proveedor.balance, currency)}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(proveedor.due, currency)}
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

            {/* El ALTA: el nombre es lo unico obligatorio. */}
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
                        <DialogTitle>{t('purchasing.suppliers.new')}</DialogTitle>
                        <DialogDescription>
                            {t('purchasing.suppliers.body')}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="supplier-name">{t('common.name')}</Label>
                            <Input
                                id="supplier-name"
                                value={draft.name}
                                onChange={(event) => setDraft({ ...draft, name: event.target.value })}
                                placeholder={t('purchasing.suppliers.name_example')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="supplier-tax-id">{t('common.tax_id')}</Label>
                            <Input
                                id="supplier-tax-id"
                                value={draft.tax_id}
                                onChange={(event) => setDraft({ ...draft, tax_id: event.target.value })}
                                placeholder={t('purchasing.suppliers.tax_id_example')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="supplier-phone">{t('common.phone')}</Label>
                            <Input
                                id="supplier-phone"
                                value={draft.phone}
                                onChange={(event) => setDraft({ ...draft, phone: event.target.value })}
                                placeholder={t('purchasing.suppliers.phone_example')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="supplier-email">{t('common.email')}</Label>
                            <Input
                                id="supplier-email"
                                value={draft.email}
                                onChange={(event) => setDraft({ ...draft, email: event.target.value })}
                                placeholder={t('purchasing.suppliers.email_example')}
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCreating(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={saving} onClick={createSupplier}>
                            {t('purchasing.suppliers.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
