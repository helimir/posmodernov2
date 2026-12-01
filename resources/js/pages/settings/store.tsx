import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslator } from '@/lib/i18n';

type Props = {
    store: { id: number; name: string; code_name: string | null };
    difference_reason_threshold: string | null;
    final_consumer_id_threshold: string | null;
    global_difference_reason_threshold: string;
    effective_difference_reason_threshold: string;
    timezone: string | null;
    auto_print: boolean;
};


/**
 * The value of the selector when the store declares NO timezone: the clock of
 * the application is the one that applies.
 *
 * It is a SENTINEL and not an empty string, because a select item cannot
 * have an empty value.
 */
const ZONA_POR_DEFECTO = '__default__';

/**
 * The TIMEZONES the browser knows about.
 *
 * AND THE ONE THE STORE DECLARES IS ALWAYS IN THE LIST: the browser's list
 * and the server's list are two clocks, and a store whose zone is not in the
 * browser's list still has to be shown as it is.
 */
function zonasHorarias(declarada: string | null): string[] {
    const lista = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : [];

    if (declarada && !lista.includes(declarada)) {
        return [declarada, ...lista];
    }

    return lista;
}

export default function StoreSettings({
    store,
    difference_reason_threshold,
    final_consumer_id_threshold,
    global_difference_reason_threshold,
    effective_difference_reason_threshold,
    timezone,
    auto_print,
}: Props) {
    const t = useTranslator();
const breadcrumbs: BreadcrumbItem[] = [
    {
    title: t('settings.store.title'),
    href: '/settings/store',
    },
    ];

    const { data, setData, put, errors, processing, recentlySuccessful } = useForm({
        difference_reason_threshold: difference_reason_threshold ?? '',
        final_consumer_id_threshold: final_consumer_id_threshold ?? '',
        timezone: timezone ?? '',
        auto_print: auto_print,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('store.update'));
    };

    const zonas = zonasHorarias(timezone);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('settings.store.title')} />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t('settings.store.title')}
                        description={t('settings.store.body', { name: store.name })}
                    />

                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="difference_reason_threshold">{t('settings.store.cash_threshold')}</Label>

                            <Input
                                id="difference_reason_threshold"
                                className="mt-1 block w-full"
                                value={data.difference_reason_threshold}
                                onChange={(e) => setData('difference_reason_threshold', e.target.value)}
                                placeholder={global_difference_reason_threshold}
                                inputMode="decimal"
                            />

                            <p className="text-sm text-neutral-600">
                                A cash difference above this amount needs a reason to close the cash day. Leave it empty to use
                                the global threshold ({global_difference_reason_threshold}). The threshold that applies to this
                                store right now is {effective_difference_reason_threshold}.
                            </p>

                            <InputError className="mt-2" message={errors.difference_reason_threshold} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="final_consumer_id_threshold">{t('settings.store.consumer_threshold')}</Label>

                            <Input
                                id="final_consumer_id_threshold"
                                className="mt-1 block w-full"
                                value={data.final_consumer_id_threshold}
                                onChange={(e) => setData('final_consumer_id_threshold', e.target.value)}
                                placeholder={t('common.never')}
                                inputMode="decimal"
                            />

                            <p className="text-sm text-neutral-600">
                                A sale without a customer above this amount cannot be charged without the document of the final
                                consumer. Leave it empty to never ask for it.
                            </p>

                            <InputError className="mt-2" message={errors.final_consumer_id_threshold} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="timezone">{t('common.timezone')}</Label>

                            <Select
                                value={data.timezone === '' ? ZONA_POR_DEFECTO : data.timezone}
                                onValueChange={(value) => setData('timezone', value === ZONA_POR_DEFECTO ? '' : value)}
                            >
                                <SelectTrigger id="timezone" className="mt-1 w-full">
                                    <SelectValue placeholder={t('settings.store.timezone_hint')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ZONA_POR_DEFECTO}>{t('settings.store.timezone_hint')}</SelectItem>
                                    {zonas.map((zona) => (
                                        <SelectItem key={zona} value={zona}>
                                            {zona}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <p className="text-sm text-neutral-600">
                                The clock of this store: the day of the business belongs to the store, not to the server. Leave it
                                on the default to use the timezone of the application.
                            </p>

                            <InputError className="mt-2" message={errors.timezone} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="auto_print">{t('settings.store.automatic_printing')}</Label>

                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="auto_print"
                                    checked={data.auto_print}
                                    onCheckedChange={(checked) => setData('auto_print', checked === true)}
                                />
                                <p className="text-sm text-neutral-600">
                                    Queue the ticket of every sale as soon as it is charged. With it off, the ticket waits until
                                    somebody asks for it.
                                </p>
                            </div>

                            <InputError className="mt-2" message={errors.auto_print} />
                        </div>

                        <div className="flex items-center gap-4">
                            <Button disabled={processing}>{t('common.save')}</Button>

                            {recentlySuccessful && <p className="text-sm text-neutral-600">{t('common.saved')}</p>}
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
