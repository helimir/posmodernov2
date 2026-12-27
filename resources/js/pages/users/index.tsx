import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson, putJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * A person, as the backend hands it over. The role is the one she has, or
 * `null` when she has none: without a role she cannot do anything.
 */
export interface AdminUser {
    id: number;
    name: string;
    email: string;
    role: { id: number; name: string; slug: string } | null;
    stores: { id: number; name: string; code_name: string | null }[];
}

/** A role of the system, for the selector. */
export interface AdminRole {
    id: number;
    name: string;
    slug: string;
}

/**
 * A store where a person can be enrolled: the stores of the INSTALLATION (the
 * ones of the business, or the demo one when the installation has none).
 */
export type AdminStore = AdminUser['stores'][number];

/**
 * A REQUEST of access, waiting for a decision: a name and an email, and
 * nothing else. The role, the stores and the credentials are the ones the
 * administrator writes when he approves it.
 */
export interface AdminRequest {
    id: number;
    name: string;
    email: string;
    status: string;
    requested_at: string;
    expires_at: string;
}

export interface UsersIndexProps {
    users: AdminUser[];
    roles: AdminRole[];
    stores: AdminStore[];
    requests: AdminRequest[];
}

/** The value that means "this person has no role": Radix does not allow an empty string. */
const NONE = 'none';

/** The form of a NEW person: empty. */
const PERSONA_VACIA = {
    username: '',
    name: '',
    email: '',
    mobile: '',
    password: '',
    password_confirmation: '',
    role_id: NONE,
    stores: [] as number[],
};

/**
 * The form of an APPROVAL: the credentials of the person who is going to be
 * installed, with the role and the stores where she operates.
 */
const APROBACION_VACIA = {
    username: '',
    password: '',
    password_confirmation: '',
    role_id: NONE,
    stores: [] as number[],
};

/**
 * The PEOPLE: who is, what role she has and in which stores she operates.
 */
export default function UsersIndex({ users, roles, stores, requests }: UsersIndexProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [saving, setSaving] = useState<number | null>(null);
    const [creating, setCreating] = useState(false);
    const [form, setForm] = useState(PERSONA_VACIA);
    const [approving, setApproving] = useState<AdminRequest | null>(null);
    const [approval, setApproval] = useState(APROBACION_VACIA);
    const [rejecting, setRejecting] = useState<AdminRequest | null>(null);
    const [reason, setReason] = useState('');

    /**
     * The ROLE of a person: it is assigned, and the server says what it
     * refused and why.
     */
    const assignRole = async (user: AdminUser, roleId: number | null) => {
        setError(null);
        setSaving(user.id);

        try {
            await putJson(`/api/usuarios/${user.id}/rol`, { role_id: roleId });

            router.reload({ only: ['users'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('users.index.role_error'));
        } finally {
            setSaving(null);
        }
    };

    /**
     * The ENROLMENT of a new person: her credentials, her role and the
     * stores where she operates. And the server is the authority: it says
     * what it refused and why.
     */
    const createPerson = async () => {
        setError(null);
        setNotice(null);

        setCreating(true);

        try {
            await postJson('/api/usuarios', {
                ...form,
                mobile: form.mobile === '' ? null : form.mobile,
                role_id: form.role_id === NONE ? null : Number(form.role_id),
            });

            setForm(PERSONA_VACIA);
            setNotice(t('users.index.created'));

            router.reload({ only: ['users'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('users.index.create_error'));
        } finally {
            setCreating(false);
        }
    };

    const toggleStore = (storeId: number, checked: boolean) => {
        setForm((current) => ({
            ...current,
            stores: checked ? [...current.stores, storeId] : current.stores.filter((item) => item !== storeId),
        }));
    };

    /**
     * The APPROVAL of a request: the person is installed with the role, the
     * stores and the credentials written here.
     *
     * AND THE SERVER IS THE AUTHORITY: it says what it refused and why, and
     * the approval is ONE transaction (the person and the decision).
     */
    const approveRequest = async () => {
        setError(null);
        setNotice(null);

        try {
            await postJson(`/api/solicitudes-de-alta/${approving?.id ?? 0}/aprobacion`, {
                username: approval.username,
                password: approval.password,
                password_confirmation: approval.password_confirmation,
                role_id: approval.role_id === NONE ? null : Number(approval.role_id),
                stores: approval.stores,
            });

            setApproving(null);
            setApproval(APROBACION_VACIA);
            setNotice(t('users.index.approved'));

            router.reload({ only: ['requests', 'users'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('users.index.approve_error'));
        }
    };

    /**
     * The REJECTION of a request: the "no", with its reason.
     *
     * AND A REJECTION INSTALLS NOBODY: the request leaves the queue and the
     * people stay the ones they were.
     */
    const rejectRequest = async () => {
        setError(null);
        setNotice(null);

        try {
            await postJson(`/api/solicitudes-de-alta/${rejecting?.id ?? 0}/rechazo`, { reason });

            setRejecting(null);
            setReason('');
            setNotice(t('users.index.rejected'));

            router.reload({ only: ['requests'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('users.index.reject_error'));
        }
    };

    /** The STORE that the approval adds (or takes away). */
    const toggleApprovalStore = (storeId: number, checked: boolean) => {
        setApproval((current) => ({
            ...current,
            stores: checked ? [...current.stores, storeId] : current.stores.filter((item) => item !== storeId),
        }));
    };

    /** El CAMPO del formulario que cambia. */
    const set = (campo: string, valor: string) => setForm((actual) => ({ ...actual, [campo]: valor }));

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.users'),
            href: '/usuarios',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.users')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm" data-testid="users-error">
                                {error}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {notice !== null && (
                    <p className="text-sm" data-testid="users-notice">
                        {notice}
                    </p>
                )}

                {can('user.create') && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('users.index.new_person')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('users.index.new_person_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="user-username">{t('common.username')}</Label>
                                    <Input id="user-username" value={form.username} onChange={(e) => set('username', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="user-name">{t('common.name')}</Label>
                                    <Input id="user-name" value={form.name} onChange={(e) => set('name', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="user-email">{t('common.email')}</Label>
                                    <Input id="user-email" type="email" value={form.email} onChange={(e) => set('email', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="user-mobile">{t('common.mobile')}</Label>
                                    <Input id="user-mobile" value={form.mobile} onChange={(e) => set('mobile', e.target.value)} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="user-password">{t('common.password')}</Label>
                                    <Input
                                        id="user-password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.password}
                                        onChange={(e) => set('password', e.target.value)}
                                        required
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="user-password-confirmation">{t('common.password_confirmation')}</Label>
                                    <Input
                                        id="user-password-confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.password_confirmation}
                                        onChange={(e) => set('password_confirmation', e.target.value)}
                                        required
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="user-role">{t('common.role')}</Label>
                                    <Select value={form.role_id} onValueChange={(value) => setForm({ ...form, role_id: value })}>
                                        <SelectTrigger id="user-role" aria-label={t('common.role')}>
                                            <SelectValue placeholder={t('common.role')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roles.map((role) => (
                                                <SelectItem key={role.id} value={String(role.id)}>
                                                    {role.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label>{t('common.stores')}</Label>
                                <CardDescription>{t('users.index.stores_hint')}</CardDescription>

                                <div className="grid gap-2">
                                    {stores.map((store) => (
                                        <label key={store.id} className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                data-testid="user-store"
                                                checked={form.stores.includes(store.id)}
                                                onCheckedChange={(checked) => toggleStore(store.id, checked === true)}
                                            />
                                            <span>{store.name}</span>
                                            {store.code_name !== null && <Badge variant="outline">{store.code_name}</Badge>}
                                        </label>
                                    ))}
                                </div>
                            </div>

                            <div>
                                <Button size="sm" disabled={creating} onClick={createPerson} data-testid="users-create">
                                    {t('common.create')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('common.people')}</CardTitle>
                        <CardDescription className="mt-1.5">{t('users.index.body')}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                        <th className="px-2 py-2 text-left font-medium">{t('common.email')}</th>
                                        <th className="px-2 py-2 text-left font-medium">{t('common.role')}</th>
                                        <th className="px-2 py-2 text-left font-medium">{t('common.stores')}</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {users.map((user) => (
                                        <tr key={user.id} className="border-b last:border-0">
                                            <td className="px-2 py-2">{user.name}</td>
                                            <td className="px-2 py-2">{user.email}</td>
                                            <td className="px-2 py-2">
                                                {can('user.update') ? (
                                                    <Select
                                                        value={user.role === null ? NONE : String(user.role.id)}
                                                        disabled={saving === user.id}
                                                        onValueChange={(value) => assignRole(user, value === NONE ? null : Number(value))}
                                                    >
                                                        <SelectTrigger aria-label={t('users.index.role_of', { name: user.name })} className="w-48">
                                                            <SelectValue placeholder={t('common.no_role')} />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value={NONE}>{t('common.no_role')}</SelectItem>
                                                            {roles.map((role) => (
                                                                <SelectItem key={role.id} value={String(role.id)}>
                                                                    {role.name}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                ) : (
                                                    <Badge variant="secondary">{user.role?.name ?? t('common.no_role')}</Badge>
                                                )}
                                            </td>
                                            <td className="px-2 py-2">
                                                {user.stores.length === 0 ? (
                                                    <span className="text-muted-foreground">—</span>
                                                ) : (
                                                    <div className="flex flex-wrap gap-1">
                                                        {user.stores.map((store) => (
                                                            <Badge key={store.id} variant="outline">
                                                                {store.name}
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                {/*
                 * LA COLA de las solicitudes de alta: las que esperan una
                 * DECISION. Y SOLO LAS PENDIENTES: una solicitud vencida ya
                 * no se puede aprobar, y una decided ya no espera a nadie.
                 */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('users.index.queue_title')}</CardTitle>
                        <CardDescription className="mt-1.5">{t('users.index.queue_body')}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        {requests.length === 0 ? (
                            <p className="text-muted-foreground text-sm" data-testid="users-queue-empty">
                                {t('users.index.queue_empty')}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.email')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('users.index.requested_at')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('users.index.expires_at')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {requests.map((request) => (
                                            <tr key={request.id} className="border-b last:border-0" data-testid={`users-request-${request.id}`}>
                                                <td className="px-2 py-2">{request.name}</td>
                                                <td className="px-2 py-2">{request.email}</td>
                                                <td className="px-2 py-2">{request.requested_at}</td>
                                                <td className="px-2 py-2">{request.expires_at}</td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {can('user.create') && (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => {
                                                                    setApproving(request);
                                                                    setApproval(APROBACION_VACIA);
                                                                }}
                                                                data-testid={`users-request-approve-${request.id}`}
                                                            >
                                                                {t('users.index.approve')}
                                                            </Button>
                                                        )}

                                                        {can('user.create') && (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => {
                                                                    setRejecting(request);
                                                                    setReason('');
                                                                }}
                                                                data-testid={`users-request-reject-${request.id}`}
                                                            >
                                                                {t('users.index.reject')}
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

                {/*
                 * LA APROBACION: el rol, el ambito y las credenciales de la
                 * persona que se instala. Y LA CONTRASENA LA PONE EL
                 * ADMINISTRADOR: la solicitud solo trajo un nombre y un
                 * correo.
                 */}
                {approving !== null && can('user.create') && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('users.index.approve_title')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('users.index.approve_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="request-username">{t('common.username')}</Label>
                                    <Input
                                        id="request-username"
                                        value={approval.username}
                                        onChange={(e) => setApproval({ ...approval, username: e.target.value })}
                                        required
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="request-password">{t('common.password')}</Label>
                                    <Input
                                        id="request-password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={approval.password}
                                        onChange={(e) => setApproval({ ...approval, password: e.target.value })}
                                        required
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="request-password-confirmation">{t('common.password_confirmation')}</Label>
                                    <Input
                                        id="request-password-confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        value={approval.password_confirmation}
                                        onChange={(e) => setApproval({ ...approval, password_confirmation: e.target.value })}
                                        required
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="request-role">{t('common.role')}</Label>
                                    <Select value={approval.role_id} onValueChange={(value) => setApproval({ ...approval, role_id: value })}>
                                        <SelectTrigger id="request-role" aria-label={t('common.role')}>
                                            <SelectValue placeholder={t('common.role')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roles.map((role) => (
                                                <SelectItem key={role.id} value={String(role.id)}>
                                                    {role.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label>{t('common.stores')}</Label>
                                <CardDescription>{t('users.index.approve_stores_hint')}</CardDescription>

                                <div className="grid gap-2">
                                    {stores.map((store) => (
                                        <label key={store.id} className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                data-testid="user-request-store"
                                                checked={approval.stores.includes(store.id)}
                                                onCheckedChange={(checked) => toggleApprovalStore(store.id, checked === true)}
                                            />
                                            <span>{store.name}</span>
                                            {store.code_name !== null && <Badge variant="outline">{store.code_name}</Badge>}
                                        </label>
                                    ))}
                                </div>
                            </div>

                            <div>
                                <Button size="sm" onClick={approveRequest} data-testid="users-request-approve-submit">
                                    {t('users.index.approve')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* EL RECHAZO: el "no", con su motivo. */}
                {rejecting !== null && can('user.create') && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('users.index.reject_title')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('users.index.reject_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="request-reason">{t('common.reason')}</Label>
                                <Input
                                    id="request-reason"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    required
                                />
                            </div>

                            <div>
                                <Button size="sm" onClick={rejectRequest} data-testid="users-request-reject-submit">
                                    {t('users.index.reject')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
