import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson, putJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * A master of the catalogue, as the backend hands it over.
 *
 * The CODE is its natural key: it is written when the master is created and
 * it never moves. The STATE is what says whether the business offers it.
 */
export interface TaxonomyMaster {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    parent_id: number | null;
}

/** One of the FOUR taxonomies, with its masters. Only the category has a parent. */
export interface Taxonomy {
    key: string;
    has_parent: boolean;
    masters: TaxonomyMaster[];
}

export interface TaxonomiesIndexProps {
    taxonomies: Taxonomy[];
}

/** The value that means "no parent": Radix does not allow an empty string. */
const NONE = 'none';

/** The form of a master: empty. */
const MAESTRO_VACIO = {
    code: '',
    name: '',
    parent_id: NONE,
};

/**
 * The MASTERS of the catalogue: the categories, the brands, the units and the
 * boxes, in ONE screen with four tabs.
 *
 * AND WHY ONE SCREEN: the four taxonomies are the same thing with a different
 * name (the domain says so). Four screens would be four copies of the same
 * screen and four entries in the menu for the same act.
 *
 * AND THE STATE IS SHOWN: a master that is switched off stays in the list,
 * with its label, because the state is what says whether the business offers
 * it. And switching off is an ACT, not a deletion: there is no button to
 * delete a master here, and no route to delete one.
 */export default function TaxonomiesIndex({ taxonomies }: TaxonomiesIndexProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [tab, setTab] = useState('category');
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [creating, setCreating] = useState(false);
    const [form, setForm] = useState(MAESTRO_VACIO);
    const [editing, setEditing] = useState<TaxonomyMaster | null>(null);
    const [editForm, setEditForm] = useState(MAESTRO_VACIO);

    /**
     * The TAXONOMY of the ACTIVE tab, and its masters.
     */
    const taxonomia = taxonomies.find((item) => item.key === tab) ?? taxonomies[0];

    const maestros = taxonomia?.masters ?? [];

    /**
     * The LABEL of a tab: each of the four taxonomies has its own name.
     */
    const etiquetaDe = (key: string): string => {
        if (key === 'category') {
            return t('common.category');
        }

        if (key === 'brand') {
            return t('common.brand');
        }

        if (key === 'unit') {
            return t('common.unit');
        }

        return t('common.box');
    };

    /**
     * The FIELD of a form that changes.
     */
    const set = (campo: string, valor: string) => setForm((actual) => ({ ...actual, [campo]: valor }));

    const setEdit = (campo: string, valor: string) => setEditForm((actual) => ({ ...actual, [campo]: valor }));

    /**
     * The ENROLMENT of a master. And the server is the authority: it says what
     * it refused and why.
     */
    const createMaster = async () => {
        setError(null);
        setNotice(null);
        setCreating(true);

        try {
            await postJson(`/api/catalogos/${tab}`, {
                code: form.code,
                name: form.name,
                parent_id: form.parent_id === NONE ? null : Number(form.parent_id),
            });

            setForm(MAESTRO_VACIO);
            setNotice(t('taxonomies.index.created'));

            router.reload({ only: ['taxonomies'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('taxonomies.index.create_error'));
        } finally {
            setCreating(false);
        }
    };

    /**
     * The EDITION of a master: its name (and its parent, if it has one). The
     * CODE does not move: it is the natural key.
     */
    const saveMaster = async () => {
        setError(null);
        setNotice(null);

        try {
            await putJson(`/api/catalogos/${tab}/${editing?.id ?? 0}`, {
                name: editForm.name,
                parent_id: editForm.parent_id === NONE ? null : Number(editForm.parent_id),
            });

            setEditing(null);
            setNotice(t('taxonomies.index.renamed'));

            router.reload({ only: ['taxonomies'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('taxonomies.index.save_error'));
        }
    };

    /**
     * The SWITCHING of a master: off, or on again. It is an ACT, and the row
     * STAYS: a master that is used is not deleted (ADR-0004).
     */
    const switchState = async (master: TaxonomyMaster) => {
        setError(null);
        setNotice(null);

        try {
            await postJson(`/api/catalogos/${tab}/${master.id}/${master.is_active ? 'desactivar' : 'encender'}`, {});

            setNotice(master.is_active ? t('taxonomies.index.deactivated') : t('taxonomies.index.activated'));

            router.reload({ only: ['taxonomies'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('taxonomies.index.save_error'));
        }
    };

    /**
     * The EDITION of a master: the form is filled with it.
     */
    const editMaster = (master: TaxonomyMaster) => {
        setError(null);
        setNotice(null);
        setEditing(master);
        setEditForm({
            code: master.code,
            name: master.name,
            parent_id: master.parent_id === null ? NONE : String(master.parent_id),
        });
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.catalog_masters'),
            href: '/catalogos',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.catalog_masters')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm" data-testid="taxonomies-error">
                                {error}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {notice !== null && (
                    <p className="text-sm" data-testid="taxonomies-notice">
                        {notice}
                    </p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('common.catalog_masters')}</CardTitle>
                        <CardDescription className="mt-1.5">{t('taxonomies.index.body')}</CardDescription>
                    </CardHeader>

                    <CardContent className="grid gap-4">
                        <div className="flex flex-wrap gap-2">
                            {taxonomies.map((item) => (
                                <Button
                                    key={item.key}
                                    size="sm"
                                    variant={item.key === tab ? 'default' : 'outline'}
                                    onClick={() => setTab(item.key)}
                                    data-testid={`taxonomies-tab-${item.key}`}
                                >
                                    {etiquetaDe(item.key)}
                                </Button>
                            ))}
                        </div>

                        {maestros.length === 0 ? (
                            <p className="text-muted-foreground text-sm" data-testid="taxonomies-empty">
                                {t('taxonomies.index.empty')}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.code')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                            {taxonomia?.has_parent === true && (
                                                <th className="px-2 py-2 text-left font-medium">{t('taxonomies.index.parent')}</th>
                                            )}
                                            <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {maestros.map((master) => (
                                            <tr key={master.id} className="border-b last:border-0" data-testid={`taxonomies-row-${master.code}`}>
                                                <td className="px-2 py-2">{master.code}</td>
                                                <td className="px-2 py-2">{master.name}</td>
                                                {taxonomia?.has_parent === true && (
                                                    <td className="px-2 py-2">
                                                        {maestros.find((item) => item.id === master.parent_id)?.name ?? '—'}
                                                    </td>
                                                )}
                                                <td className="px-2 py-2">
                                                    <Badge
                                                        variant={master.is_active ? 'default' : 'secondary'}
                                                        data-testid={`taxonomies-state-${master.code}`}
                                                    >
                                                        {master.is_active ? t('common.active') : t('common.inactive')}
                                                    </Badge>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {can('taxonomy.update') && (
                                                            <>
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() => editMaster(master)}
                                                                    data-testid={`taxonomies-edit-${master.code}`}
                                                                >
                                                                    {t('common.edit')}
                                                                </Button>

                                                                {master.is_active ? (
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() => switchState(master)}
                                                                        data-testid={`taxonomies-deactivate-${master.code}`}
                                                                    >
                                                                        {t('taxonomies.index.deactivate')}
                                                                    </Button>
                                                                ) : (
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() => switchState(master)}
                                                                        data-testid={`taxonomies-activate-${master.code}`}
                                                                    >
                                                                        {t('taxonomies.index.activate')}
                                                                    </Button>
                                                                )}
                                                            </>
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

                {can('taxonomy.create') && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('taxonomies.index.new_master')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('taxonomies.index.new_master_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-4 md:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="taxonomy-code">{t('common.code')}</Label>
                                    <Input id="taxonomy-code" value={form.code} onChange={(e) => set('code', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="taxonomy-name">{t('common.name')}</Label>
                                    <Input id="taxonomy-name" value={form.name} onChange={(e) => set('name', e.target.value)} required />
                                </div>

                                {taxonomia?.has_parent === true && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="taxonomy-parent">{t('taxonomies.index.parent')}</Label>
                                        <Select value={form.parent_id} onValueChange={(value) => set('parent_id', value)}>
                                            <SelectTrigger id="taxonomy-parent" aria-label={t('taxonomies.index.parent')}>
                                                <SelectValue placeholder={t('common.none')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE}>{t('common.none')}</SelectItem>
                                                {maestros.map((master) => (
                                                    <SelectItem key={master.id} value={String(master.id)}>
                                                        {master.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                )}
                            </div>

                            <div>
                                <Button size="sm" disabled={creating} onClick={createMaster} data-testid="taxonomies-create">
                                    {t('common.create')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {can('taxonomy.update') && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('taxonomies.index.edit_master')}</CardTitle>
                            {editing === null && <CardDescription className="mt-1.5">{t('taxonomies.index.edit_hint')}</CardDescription>}
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            {editing !== null && (
                                <>
                                    <div className="grid gap-4 md:grid-cols-3">
                                        <div className="grid gap-2">
                                            <Label htmlFor="taxonomy-edit-code">{t('common.code')}</Label>
                                            <Input id="taxonomy-edit-code" value={editing.code} disabled readOnly />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="taxonomy-edit-name">{t('common.name')}</Label>
                                            <Input
                                                id="taxonomy-edit-name"
                                                value={editForm.name}
                                                onChange={(e) => setEdit('name', e.target.value)}
                                                required
                                            />
                                        </div>

                                        {taxonomia?.has_parent === true && (
                                            <div className="grid gap-2">
                                                <Label htmlFor="taxonomy-edit-parent">{t('taxonomies.index.parent')}</Label>
                                                <Select value={editForm.parent_id} onValueChange={(value) => setEdit('parent_id', value)}>
                                                    <SelectTrigger
                                                        id="taxonomy-edit-parent"
                                                        aria-label={t('taxonomies.index.parent')}
                                                    >
                                                        <SelectValue placeholder={t('common.none')} />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value={NONE}>{t('common.none')}</SelectItem>
                                                        {maestros
                                                            .filter((master) => master.id !== editing.id)
                                                            .map((master) => (
                                                                <SelectItem key={master.id} value={String(master.id)}>
                                                                    {master.name}
                                                                </SelectItem>
                                                            ))}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        )}
                                    </div>

                                    <div>
                                        <Button size="sm" onClick={saveMaster} data-testid="taxonomies-save">
                                            {t('common.save')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
