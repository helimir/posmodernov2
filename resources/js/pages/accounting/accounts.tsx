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
import { deleteJson, postJson, putJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { AlertTriangle, Plus, Power, PowerOff, Trash2 } from 'lucide-react';
import { useState } from 'react';

/**
 * An account of the catalogue, as the backend hands it over.
 *
 * `role` is the role the account plays in the ACTIVE store, or `null` when it
 * plays none. `type` is the accounting type of the account, and it is what
 * the role demands: a revenue account cannot be the cash of a store.
 */
export interface ChartAccount {
    id: number;
    code: string;
    name: string;
    type: 'asset' | 'liability' | 'equity' | 'income' | 'expense';
    is_active: boolean;
    role: string | null;
}

/**
 * A role of the plan, with the account type it demands.
 *
 * `required_for_charge` says whether the CHARGE needs the role: without the
 * four roles of the charge the till cannot charge, and without the rest it
 * charges perfectly. The screen does not keep that list by hand: the backend
 * sends it with the role.
 */
export interface ChartRole {
    value: string;
    label: string;
    required_type: string;
    required_for_charge: boolean;
}

/**
 * An accounting TYPE of the catalogue.
 *
 * The set is CLOSED and the backend sends it: the screen does not write the
 * types by hand, because a list written by hand is a list that gets old.
 */
export interface ChartAccountType {
    value: string;
    label: string;
}

export interface ChartOfAccountsProps {
    accounts: ChartAccount[];
    roles: ChartRole[];
    types: ChartAccountType[];
    missing_roles: string[];
    missing_charge_roles: string[];
    transit_chain: { split: boolean; accounts: { store_id: number; store_name: string; code: string; name: string }[] };
    store: { id: number; name: string; code_name: string | null };
}

/**
 * The value that means "this account plays no role". Radix does not allow an
 * empty string as the value of an item.
 */
const NONE = 'none';

/**
 * The form of the ALTA: the code, the name and the type of the account.
 */
interface AccountDraft {
    code: string;
    name: string;
    type: string;
}

/**
 * The action that waits for a CONFIRMATION.
 */
type PendingAction = 'deactivate' | 'activate' | 'delete';

/**
 * The CHART OF ACCOUNTS of the active store: the catalogue of accounts and
 * the role each one plays in this store.
 */
export default function ChartOfAccounts({
    accounts,
    roles,
    types,
    missing_roles,
    missing_charge_roles,
    transit_chain,
    store,
}: ChartOfAccountsProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [warnings, setWarnings] = useState<string[]>([]);
    const [saving, setSaving] = useState<number | null>(null);
    const [creating, setCreating] = useState(false);
    const [busy, setBusy] = useState(false);
    const [draft, setDraft] = useState<AccountDraft>({ code: '', name: '', type: '' });
    const [pending, setPending] = useState<{ account: ChartAccount; action: PendingAction } | null>(null);

    /**
     * The ROLE of an account changes: the backend decides whether the account
     * can play that role, and says why when it cannot.
     */
    const changeRole = async (account: ChartAccount, role: string) => {
        setError(null);
        setSaving(account.id);

        try {
            await putJson(`/api/contabilidad/cuentas/${account.id}/rol`, { role: role === NONE ? null : role });

            router.reload({ only: ['accounts', 'missing_roles', 'missing_charge_roles', 'transit_chain'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('accounting.accounts.role_error'));
        } finally {
            setSaving(null);
        }
    };

    /**
     * The ALTA: the account enters the catalogue with its code, its name and
     * its type. The code is the natural key of the account, and the backend
     * normalises it and refuses a repeated one.
     */
    const createAccount = async () => {
        setError(null);
        setBusy(true);

        try {
            await postJson('/api/contabilidad/cuentas', {
                code: draft.code,
                name: draft.name,
                type: draft.type,
            });

            setCreating(false);
            setDraft({ code: '', name: '', type: types[0]?.value ?? '' });
            router.reload({ only: ['accounts', 'missing_roles', 'missing_charge_roles', 'transit_chain'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('accounting.accounts.create_error'));
        } finally {
            setBusy(false);
        }
    };

    /**
     * The DEACTIVATE and the ACTIVATE: the account stops (or starts again)
     * fulfilling its role, and the plan of the store may become incomplete.
     * The backend says which plan, and the screen shows it.
     */
    const toggleActive = async (account: ChartAccount, activar: boolean) => {
        setError(null);
        setWarnings([]);
        setSaving(account.id);
        setPending(null);

        try {
            const respuesta = await postJson<{ warnings?: string[] }>(
                `/api/contabilidad/cuentas/${account.id}/${activar ? 'encender' : 'desactivar'}`,
                {},
            );

            setWarnings(respuesta.warnings ?? []);
            router.reload({ only: ['accounts', 'missing_roles', 'missing_charge_roles', 'transit_chain'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('accounting.accounts.save_error'));
        } finally {
            setSaving(null);
        }
    };

    /**
     * The DELETE: only the account that was NEVER USED leaves the catalogue.
     * An account with history is deactivated, not deleted, and the backend
     * says why when it refuses.
     */
    const removeAccount = async (account: ChartAccount) => {
        setError(null);
        setSaving(account.id);
        setPending(null);

        try {
            await deleteJson(`/api/contabilidad/cuentas/${account.id}`);

            router.reload({ only: ['accounts', 'missing_roles', 'missing_charge_roles', 'transit_chain'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('accounting.accounts.delete_error'));
        } finally {
            setSaving(null);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('accounting.accounts.title'),
            href: '/contabilidad/cuentas',
        },
    ];

    const etiquetaDe = (value: string) => roles.find((rol) => rol.value === value)?.label ?? value;

    const etiquetaDeTipo = (value: string) => types.find((tipo) => tipo.value === value)?.label ?? value;

    /**
     * The CONFIRMATION of the action that waits: what it does and what it
     * costs.
     */
    const confirmacion = () => {
        if (pending === null) {
            return null;
        }

        if (pending.action === 'deactivate') {
            return {
                title: t('accounting.accounts.deactivate_title', { code: pending.account.code }),
                description: t('accounting.accounts.deactivate_description'),
                label: t('accounting.accounts.deactivate'),
                destructive: true,
            };
        }

        if (pending.action === 'activate') {
            return {
                title: t('accounting.accounts.activate_title', { code: pending.account.code }),
                description: t('accounting.accounts.activate_description'),
                label: t('accounting.accounts.activate'),
                destructive: false,
            };
        }

        return {
            title: t('accounting.accounts.delete_title', { code: pending.account.code }),
            description: t('accounting.accounts.delete_description'),
            label: t('common.delete'),
            destructive: true,
        };
    };

    const pedido = confirmacion();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('accounting.accounts.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {transit_chain.split && (
                    <Card className="border-amber-500">
                        <CardHeader>
                            <CardTitle className="text-base">{t('accounting.accounts.transit_split_title')}</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <p className="text-sm">{t('accounting.accounts.transit_split_body')}</p>

                            <ul className="mt-2 text-sm">
                                {transit_chain.accounts.map((cuenta) => (
                                    <li key={cuenta.store_id}>
                                        {cuenta.store_name} · {cuenta.code} {cuenta.name}
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}
                {missing_roles.length > 0 && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardTitle className="text-destructive flex items-center gap-2 text-base">
                                <AlertTriangle className="size-4" />
                                {t('accounting.accounts.incomplete_title')}
                            </CardTitle>
                            <CardDescription>
                                {t('accounting.accounts.missing_roles')} {missing_roles.map((rol) => etiquetaDe(rol)).join(', ')}.
                                {missing_charge_roles.length > 0
                                    ? ` ${t('accounting.accounts.cannot_charge_roles', {
                                          roles: missing_charge_roles.map((rol) => etiquetaDe(rol)).join(', '),
                                      })}`
                                    : ` ${t('accounting.accounts.can_still_charge')}`}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {warnings.length > 0 && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardTitle className="text-destructive flex items-center gap-2 text-base">
                                <AlertTriangle className="size-4" />
                                {t('accounting.accounts.changed_title')}
                            </CardTitle>
                            <CardDescription>
                                <ul className="list-disc space-y-1 pl-4">
                                    {warnings.map((aviso) => (
                                        <li key={aviso}>{aviso}</li>
                                    ))}
                                </ul>
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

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
                                {accounts.length} {accounts.length === 1 ? t('accounting.accounts.count_one') : t('accounting.accounts.count_many')}
                                <span className="text-muted-foreground ml-2 text-sm font-normal">in {store.name}</span>
                            </CardTitle>
                            <CardDescription className="mt-1.5">
                                {t('accounting.accounts.role_body')}
                            </CardDescription>
                        </div>

                        {can('accounting.create') && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    setError(null);
                                    setDraft({ code: '', name: '', type: types[0]?.value ?? '' });
                                    setCreating(true);
                                }}
                            >
                                <Plus />
                                {t('accounting.accounts.new')}
                            </Button>
                        )}
                    </CardHeader>

                    <CardContent>
                        {accounts.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {t('accounting.accounts.empty')}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.code')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.type')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('accounting.accounts.role_in_store')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {accounts.map((account) => (
                                            <tr
                                                key={account.id}
                                                className={
                                                    account.is_active
                                                        ? 'border-b last:border-0'
                                                        : 'border-b last:border-0 text-muted-foreground'
                                                }
                                            >
                                                <td className="px-2 py-2 tabular-nums">{account.code}</td>
                                                <td className="px-2 py-2">{account.name}</td>
                                                <td className="px-2 py-2">
                                                    <Badge variant="secondary">{etiquetaDeTipo(account.type)}</Badge>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <Select
                                                        value={account.role ?? NONE}
                                                        disabled={saving === account.id || !account.is_active || !can('accounting.update')}
                                                        onValueChange={(value) => changeRole(account, value)}
                                                    >
                                                        <SelectTrigger
                                                            aria-label={t('accounting.accounts.role_of', { code: account.code })}
                                                            title={
                                                                account.is_active
                                                                    ? undefined
                                                                    : t('accounting.accounts.inactive_role_title')
                                                            }
                                                            className="w-44"
                                                        >
                                                            <SelectValue placeholder={t('common.no_role')} />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value={NONE}>{t('common.no_role')}</SelectItem>
                                                            {roles.map((rol) => (
                                                                <SelectItem key={rol.value} value={rol.value}>
                                                                    {rol.label}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <Badge variant={account.is_active ? 'default' : 'secondary'}>
                                                        {account.is_active ? t('common.active') : t('common.inactive')}
                                                    </Badge>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {can('accounting.update') && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                disabled={saving === account.id}
                                                                onClick={() =>
                                                                    setPending({
                                                                        account,
                                                                        action: account.is_active ? 'deactivate' : 'activate',
                                                                    })
                                                                }
                                                            >
                                                                {account.is_active ? <PowerOff /> : <Power />}
                                                                {account.is_active ? t('accounting.accounts.deactivate') : t('accounting.accounts.activate')}
                                                            </Button>
                                                        )}

                                                        {can('accounting.delete') && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                disabled={saving === account.id}
                                                                onClick={() => setPending({ account, action: 'delete' })}
                                                            >
                                                                <Trash2 />
                                                                {t('common.delete')}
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

            {/* El ALTA: el codigo, el nombre y el tipo de la cuenta. */}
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
                        <DialogTitle>{t('accounting.accounts.new')}</DialogTitle>
                        <DialogDescription>
                            {t('accounting.accounts.code_body')}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="account-code">{t('common.code')}</Label>
                            <Input
                                id="account-code"
                                value={draft.code}
                                onChange={(event) => setDraft({ ...draft, code: event.target.value })}
                                placeholder={t('accounting.accounts.code_example')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="account-name">{t('common.name')}</Label>
                            <Input
                                id="account-name"
                                value={draft.name}
                                onChange={(event) => setDraft({ ...draft, name: event.target.value })}
                                placeholder={t('accounting.accounts.withheld_tax')}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="account-type">{t('common.type')}</Label>
                            <Select
                                value={draft.type}
                                onValueChange={(value) => setDraft({ ...draft, type: value })}
                            >
                                <SelectTrigger id="account-type" aria-label={t('accounting.accounts.type_hint')}>
                                    <SelectValue placeholder={t('accounting.accounts.type_hint')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {types.map((tipo) => (
                                        <SelectItem key={tipo.value} value={tipo.value}>
                                            {tipo.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCreating(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={busy} onClick={createAccount}>
                            {t('accounting.accounts.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* La CONFIRMACION de lo que va a romper el plan. */}
            <Dialog
                open={pending !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPending(null);
                    }
                }}
            >
                <DialogContent>
                    {pedido !== null && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{pedido.title}</DialogTitle>
                                <DialogDescription>{pedido.description}</DialogDescription>
                            </DialogHeader>

                            <DialogFooter>
                                <Button variant="outline" onClick={() => setPending(null)}>
                                    {t('common.cancel')}
                                </Button>
                                <Button
                                    variant={pedido.destructive ? 'destructive' : 'default'}
                                    disabled={saving !== null}
                                    onClick={() => {
                                        if (pending === null) {
                                            return;
                                        }

                                        if (pending.action === 'delete') {
                                            removeAccount(pending.account);

                                            return;
                                        }

                                        toggleActive(pending.account, pending.action === 'activate');
                                    }}
                                >
                                    {pedido.label}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
