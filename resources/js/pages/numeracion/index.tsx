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
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * Una ALICUOTA: la EVIDENCIA es lo que la distingue (confirmarla es
 * CERTIFICAR UN HECHO CONTABLE).
 */
export interface TaxRate {
    id: number;
    category_code: string;
    category_name: string;
    percentage: string;
    evidence_status: string;
    source_ref: string | null;
    valid_from: string;
    valid_to: string | null;
}

/**
 * Una FORMA DE PAGO: el ESTADO es POR TIENDA (el maestro es global, y lo que
 * la caja lee es el vinculo de la tienda donde se opera).
 */
export interface PaymentMethod {
    id: number;
    code: string;
    name: string;
    type: string;
    status: string;
}

/**
 * Una MONEDA: la del pais (de lectura) y las de mas. NO TIENE ESTADO (una
 * moneda no se borra ni se apaga: apagarla reescribiria lo ya cobrado).
 */
export interface Currency {
    code: string;
    name: string;
    decimals: number;
    symbol: string | null;
    de_pais: boolean;
}

export interface NumeracionIndexProps {
    rates: TaxRate[];
    payment_methods: PaymentMethod[];
    currencies: Currency[];
}

/** El formulario de la MONEDA: vacio. */
const MONEDA_VACIA = {
    code: '',
    name: '',
    decimals: '2',
    symbol: '',
};

/**
 * LA NUMERACION del negocio: las alicuotas, las formas de pago y las monedas,
 * en UNA pantalla con TRES pestanas.
 *
 * Y POR QUE UNA SOLA PANTALLA: las tres listas son la misma cosa con distinto
 * nombre (lo dice el dominio), y tres pantallas serian tres copias de la misma
 * pantalla y tres entradas de menu para el mismo acto.
 *
 * Y LAS TRES REGLAS QUE LA PANTALLA RESPETA: el ESTADO de un medio de pago es
 * POR TIENDA (el que lee la caja); NO SE BORRA NADA (apagar es la operacion,
 * ADR-0004, y una MONEDA no se apaga: no tiene estado); y CONFIRMAR UNA TASA
 * ES CERTIFICAR UN HECHO CONTABLE (la pantalla pide la FUENTE que la
 * respalda, y quien confirma es la persona de la sesion).
 */
export default function NumeracionIndex({ rates, payment_methods, currencies }: NumeracionIndexProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [tab, setTab] = useState('rates');
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [confirming, setConfirming] = useState<TaxRate | null>(null);
    const [source, setSource] = useState('');
    const [creating, setCreating] = useState(false);
    const [form, setForm] = useState(MONEDA_VACIA);

    /**
     * LAS TRES PESTANAS de la pantalla: la numeracion del negocio son tres
     * listas, y cada una tiene su nombre.
     */
    const pestanas = [
        { clave: 'rates', etiqueta: t('numeration.index.tab_rates') },
        { clave: 'payment_methods', etiqueta: t('numeration.index.tab_payment_methods') },
        { clave: 'currencies', etiqueta: t('numeration.index.tab_currencies') },
    ];

    /**
     * EL CAMPO de un formulario que cambia.
     */
    const set = (campo: string, valor: string) => setForm((actual) => ({ ...actual, [campo]: valor }));

    /**
     * LA CONFIRMACION de una tasa: el ACTO de certificar un hecho contable.
     *
     * Y LA FUENTE NO ES OPCIONAL: sin ella, una cifra que nadie respalda no
     * se puede defender, y el DOMINIO la rechaza.
     */
    const confirmRate = async () => {
        setError(null);
        setNotice(null);

        try {
            await postJson(`/api/numeracion/alicuotas/${confirming?.id ?? 0}/confirmar`, { source_ref: source });

            setConfirming(null);
            setSource('');
            setNotice(t('numeration.index.confirmed'));

            router.reload({ only: ['rates'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('numeration.index.confirm_error'));
        }
    };

    /**
     * EL ESTADO de un medio de pago EN ESTA TIENDA: encender y apagar son
     * actos, y apagar no borra (la fila se queda).
     */
    const switchState = async (method: PaymentMethod) => {
        setError(null);
        setNotice(null);

        const encendiendo = method.status !== 'active';

        try {
            await postJson(
                encendiendo ? `/api/numeracion/formas-de-pago/${method.id}/activar` : `/api/numeracion/formas-de-pago/${method.id}/desactivar`,
                {},
            );

            setNotice(encendiendo ? t('numeration.index.enabled') : t('numeration.index.disabled'));

            router.reload({ only: ['payment_methods'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('numeration.index.state_error'));
        }
    };

    /**
     * UNA MONEDA DE MAS: su codigo (la clave natural), su nombre, sus
     * decimales y su simbolo.
     *
     * Y LA MONEDA DE LA TIENDA NO SE ELIGE AQUI: sale del pais y de su perfil
     * fiscal, y es dato. Lo que se anade son las de mas.
     */
    const createCurrency = async () => {
        setError(null);
        setNotice(null);
        setCreating(true);

        try {
            await postJson('/api/numeracion/monedas', {
                code: form.code,
                name: form.name,
                decimals: Number(form.decimals),
                symbol: form.symbol,
            });

            setForm(MONEDA_VACIA);
            setNotice(t('numeration.index.created'));

            router.reload({ only: ['currencies'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('numeration.index.create_error'));
        } finally {
            setCreating(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.numeration'),
            href: '/numeracion',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.numeration')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm" data-testid="numeracion-error">
                                {error}
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {notice !== null && (
                    <p className="text-sm" data-testid="numeracion-notice">
                        {notice}
                    </p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('common.numeration')}</CardTitle>
                        <CardDescription className="mt-1.5">{t('numeration.index.body')}</CardDescription>
                    </CardHeader>

                    <CardContent className="grid gap-4">
                        <div className="flex flex-wrap gap-2">
                            {pestanas.map((pestana) => (
                                <Button
                                    key={pestana.clave}
                                    size="sm"
                                    variant={tab === pestana.clave ? 'default' : 'outline'}
                                    onClick={() => setTab(pestana.clave)}
                                    data-testid={`numeracion-tab-${pestana.clave}`}
                                >
                                    {pestana.etiqueta}
                                </Button>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                {tab === 'rates' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('numeration.index.tab_rates')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('numeration.index.rates_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            {rates.length === 0 ? (
                                <p className="text-muted-foreground text-sm" data-testid="numeracion-empty">
                                    {t('numeration.index.empty')}
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="px-2 py-2 text-left font-medium">{t('common.tax_category')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('numeration.index.percentage')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('numeration.index.source')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('numeration.index.validity')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {rates.map((rate) => (
                                                <tr key={rate.id} className="border-b last:border-0" data-testid={`numeracion-rate-${rate.id}`}>
                                                    <td className="px-2 py-2">
                                                        {rate.category_code} — {rate.category_name}
                                                    </td>
                                                    <td className="px-2 py-2">{rate.percentage}</td>
                                                    <td className="px-2 py-2">
                                                        <Badge
                                                            variant={rate.evidence_status === 'confirmed' ? 'default' : 'secondary'}
                                                            data-testid={`numeracion-rate-state-${rate.id}`}
                                                        >
                                                            {rate.evidence_status === 'confirmed'
                                                                ? t('numeration.index.confirmed_evidence')
                                                                : t('numeration.index.pending_evidence')}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-2 py-2">{rate.source_ref ?? '—'}</td>
                                                    <td className="px-2 py-2">
                                                        {rate.valid_from} — {rate.valid_to ?? '—'}
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <div className="flex justify-end gap-2">
                                                            {can('numeration.confirm') && rate.evidence_status !== 'confirmed' && (
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() => {
                                                                        setConfirming(rate);
                                                                        setSource('');
                                                                    }}
                                                                    data-testid={`numeracion-rate-confirm-${rate.id}`}
                                                                >
                                                                    {t('numeration.index.confirm')}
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
                )}

                {can('numeration.confirm') && confirming !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('numeration.index.confirm_title')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('numeration.index.confirm_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="tax-rate-source">{t('numeration.index.source_label')}</Label>
                                <Input id="tax-rate-source" value={source} onChange={(e) => setSource(e.target.value)} required />
                                <p className="text-muted-foreground text-sm">{t('numeration.index.source_hint')}</p>
                            </div>

                            <div>
                                <Button size="sm" onClick={confirmRate} data-testid="numeracion-rate-confirm-submit">
                                    {t('numeration.index.confirm')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {tab === 'payment_methods' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('numeration.index.tab_payment_methods')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('numeration.index.payment_methods_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            {payment_methods.length === 0 ? (
                                <p className="text-muted-foreground text-sm" data-testid="numeracion-empty">
                                    {t('numeration.index.empty')}
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="px-2 py-2 text-left font-medium">{t('common.code')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('common.type')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                                <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {payment_methods.map((method) => (
                                                <tr
                                                    key={method.id}
                                                    className="border-b last:border-0"
                                                    data-testid={`numeracion-method-${method.code}`}
                                                >
                                                    <td className="px-2 py-2">{method.code}</td>
                                                    <td className="px-2 py-2">{method.name}</td>
                                                    <td className="px-2 py-2">{method.type}</td>
                                                    <td className="px-2 py-2">
                                                        <Badge
                                                            variant={method.status === 'active' ? 'default' : 'secondary'}
                                                            data-testid={`numeracion-method-state-${method.code}`}
                                                        >
                                                            {method.status === 'active' ? t('common.active') : t('common.inactive')}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <div className="flex justify-end gap-2">
                                                            {can('numeration.update') && (
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() => switchState(method)}
                                                                    data-testid={`numeracion-method-toggle-${method.code}`}
                                                                >
                                                                    {method.status === 'active'
                                                                        ? t('numeration.index.disable')
                                                                        : t('numeration.index.enable')}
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
                )}

                {tab === 'currencies' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('numeration.index.tab_currencies')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('numeration.index.currencies_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            {currencies.length === 0 ? (
                                <p className="text-muted-foreground text-sm" data-testid="numeracion-empty">
                                    {t('numeration.index.empty')}
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b">
                                                <th className="px-2 py-2 text-left font-medium">{t('common.code')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('common.name')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('numeration.index.decimals')}</th>
                                                <th className="px-2 py-2 text-left font-medium">{t('numeration.index.symbol')}</th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            {currencies.map((coin) => (
                                                <tr
                                                    key={coin.code}
                                                    className="border-b last:border-0"
                                                    data-testid={`numeracion-currency-${coin.code}`}
                                                >
                                                    <td className="px-2 py-2">{coin.code}</td>
                                                    <td className="px-2 py-2">
                                                        {coin.name}
                                                        {coin.de_pais && (
                                                            <Badge
                                                                variant="secondary"
                                                                className="ml-2"
                                                                data-testid={`numeracion-currency-origin-${coin.code}`}
                                                            >
                                                                {t('numeration.index.country_currency')}
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-2">{coin.decimals}</td>
                                                    <td className="px-2 py-2">{coin.symbol ?? '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {can('numeration.create') && tab === 'currencies' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('numeration.index.new_currency')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('numeration.index.new_currency_body')}</CardDescription>
                        </CardHeader>

                        <CardContent className="grid gap-4">
                            <div className="grid gap-4 md:grid-cols-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="currency-code">{t('common.code')}</Label>
                                    <Input id="currency-code" value={form.code} onChange={(e) => set('code', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="currency-name">{t('common.name')}</Label>
                                    <Input id="currency-name" value={form.name} onChange={(e) => set('name', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="currency-decimals">{t('numeration.index.decimals')}</Label>
                                    <Input id="currency-decimals" value={form.decimals} onChange={(e) => set('decimals', e.target.value)} required />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="currency-symbol">{t('numeration.index.symbol')}</Label>
                                    <Input id="currency-symbol" value={form.symbol} onChange={(e) => set('symbol', e.target.value)} />
                                </div>
                            </div>

                            <div>
                                <Button size="sm" disabled={creating} onClick={createCurrency} data-testid="numeracion-currency-create">
                                    {t('common.create')}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
