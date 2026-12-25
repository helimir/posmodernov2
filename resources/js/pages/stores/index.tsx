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
import { useState } from 'react';

/**
 * A store of the business, as the backend hands it over. The code is its
 * natural key: the one that says which business it is.
 */
export interface AdminStore {
    id: number;
    name: string;
    code_name: string | null;
}

/** A country, for the selector: the country brings the currency and the regime. */
export interface AdminCountry {
    id: number;
    name: string;
    iso_code: string;
}

export interface StoresIndexProps {
    stores: AdminStore[];
    countries: AdminCountry[];
}

/** The value that means "no country yet": Radix does not allow an empty string. */
const NONE = 'none';

/** The form of a NEW store: empty. */
const TIENDA_VACIA = {
    name: '',
    code_name: '',
    country_id: NONE,
    tax_id: '',
};

/**
 * The STORES of the business, and the ENROLMENT of a new one.
 *
 * THE LIST is the one of `BusinessStores`: the stores of the business. The
 * demonstration store is not one of them, and the screen does not offer it.
 *
 * AND THE ENROLMENT is of the whole store or of nothing: the clock, the
 * fiscal registration, the chart of accounts and the cash payment method are
 * the domain's business, and the screen only asks for what a person can
 * declare: the name, the natural code, the country and the tax id.
 */
export default function StoresIndex({ stores, countries }: StoresIndexProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [creating, setCreating] = useState(false);
    const [form, setForm] = useState(TIENDA_VACIA);

    /**
     * The ENROLMENT of a new store. And the server is the authority: it says
     * what it refused and why.
     */
    const createStore = async () => {
        setError(null);
        setNotice(null);

        setCreating(true);

        try {
            await postJson('/api/tiendas', {
                ...form,
                country_id: form.country_id === NONE ? null : Number(form.country_id),
            });

            setForm(TIENDA_VACIA);
            setNotice(t('stores.index.created'));

            router.reload({ only: ['stores'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('stores.index.create_error'));
        } finally {
            setCreating(false);
        }
    };

    /** The FIELD of the form that changes. */
    const set = (campo: string, valor: string) => setForm((actual) => ({ ...actual, [campo]: valor }));

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.stores'),
            href: '/tiendas',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.stores')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm" data-testid="stores-error">
                                {error}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {notice !== null && (
                    <p className="text-sm" data-testid="stores-notice">
                        {notice}
                    </p>
                )}

                {can('store.create') && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('stores.index.new_store')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('stores.index.new_store_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="store-name">{t('common.name')}</Label>
                                    <Input id="store-name" value={form.name} onChange={(e) => set('name', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="store-code">{t('common.code')}</Label>
                                    <Input id="store-code" value={form.code_name} onChange={(e) => set('code_name', e.target.value)} required />
                                    <CardDescription>{t('stores.index.code_hint')}</CardDescription>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="store-country">{t('common.country')}</Label>
                                    <Select value={form.country_id} onValueChange={(value) => set('country_id', value)}>
                                        <SelectTrigger id="store-country" aria-label={t('common.country')}>
                                            <SelectValue placeholder={t('common.country')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {countries.map((country) => (
                                                <SelectItem key={country.id} value={String(country.id)}>
                                                    {country.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="store-tax-id">{t('common.tax_id')}</Label>
                                    <Input id="store-tax-id" value={form.tax_id} onChange={(e) => set('tax_id', e.target.value)} required />
                                </div>
                            </div>

                            <div>
                                <Button size="sm" disabled={creating} onClick={createStore} data-testid="stores-create">
                                    {t('common.create')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('common.stores')}</CardTitle>
                        <CardDescription className="mt-1.5">{t('stores.index.body')}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        {stores.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('stores.index.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.code')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {stores.map((store) => (
                                            <tr key={store.id} className="border-b last:border-0">
                                                <td className="px-2 py-2">{store.name}</td>
                                                <td className="px-2 py-2">
                                                    {store.code_name !== null ? (
                                                        <Badge variant="outline" data-testid="stores-code">
                                                            {store.code_name}
                                                        </Badge>
                                                    ) : null}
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
        </AppLayout>
    );
}
