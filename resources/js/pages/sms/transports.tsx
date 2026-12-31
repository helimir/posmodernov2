import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { putJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * A TRANSPORT of the SMS, as the backend hands it over.
 *
 * The transport is a CHANNEL: the way a message leaves the store. And it says
 * the three things that matter: whether it is ON, whether it can send at all
 * (a declared transport with no implementation sends nothing), and which
 * environment variables it needs and whether they are set.
 *
 * The credentials are NEVER values: the prefix says where they live, and the
 * flags say whether they are there. A secret on a screen is a secret in a log.
 */
export interface SmsTransportRow {
    id: number;
    code: string;
    name: string;
    credential_env_prefix: string | null;
    status: boolean;
    supports_scheduling: boolean;
    has_implementation: boolean;
    credentials: Record<string, boolean>;
}

export interface SmsTransportsProps {
    transports: SmsTransportRow[];
}

/**
 * The TRANSPORTS of the SMS: the channels, and their switches.
 *
 * And THE SWITCH IS NOT THE SAME THING AS THE CREDENTIALS: the switch is a row
 * of the catalogue (anyone with the permission moves it), and the credentials
 * live in the ENVIRONMENT (only a deployment puts them there). The screen says
 * which variables each transport needs, and whether they are set.
 */
export default function SmsTransports({ transports }: SmsTransportsProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    /**
     * Turns a transport ON or OFF: the switch of the channel.
     */
    const alternar = async (row: SmsTransportRow): Promise<void> => {
        setBusy(true);
        setError(null);

        try {
            await putJson(`/api/sms/transportes/${row.id}`, { status: !row.status });

            router.reload({ only: ['transports'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('sms.transports.error'));
        } finally {
            setBusy(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('sms.transports.title'),
            href: '/sms/transportes',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('sms.transports.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardTitle className="text-base">{t('sms.transports.error')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm">{error}</p>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('sms.transports.title')}</CardTitle>
                        <CardDescription>{t('sms.transports.description')}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr>
                                        <th className="text-left">{t('sms.transports.code')}</th>
                                        <th className="text-left">{t('sms.transports.name')}</th>
                                        <th className="text-left">{t('sms.transports.prefix')}</th>
                                        <th className="text-left">{t('sms.transports.credentials')}</th>
                                        <th className="text-left">{t('sms.transports.state')}</th>
                                        <th className="text-right">{t('sms.transports.actions')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {transports.map((row) => (
                                        <tr key={row.id}>
                                            <td className="py-2 pr-4 align-top font-mono">{row.code}</td>
                                            <td className="py-2 pr-4 align-top">{row.name}</td>
                                            <td className="py-2 pr-4 align-top font-mono">
                                                {row.credential_env_prefix ?? t('sms.transports.no_prefix')}
                                            </td>
                                            <td className="py-2 pr-4 align-top">
                                                {Object.keys(row.credentials).length === 0 ? (
                                                    <span className="text-muted-foreground">
                                                        {t('sms.transports.no_credentials')}
                                                    </span>
                                                ) : (
                                                    <div className="flex flex-col gap-1">
                                                        {Object.entries(row.credentials).map(([variable, puesta]) => (
                                                            <span key={variable} className="font-mono">
                                                                {variable}{' '}
                                                                <Badge variant={puesta ? 'default' : 'destructive'}>
                                                                    {puesta
                                                                        ? t('sms.transports.credential_set')
                                                                        : t('sms.transports.credential_missing')}
                                                                </Badge>
                                                            </span>
                                                        ))}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-2 pr-4 align-top">
                                                <div className="flex flex-col items-start gap-1">
                                                    <Badge variant={row.status ? 'default' : 'secondary'}>
                                                        {row.status
                                                            ? t('sms.transports.on')
                                                            : t('sms.transports.off')}
                                                    </Badge>
                                                    {!row.has_implementation && (
                                                        <Badge variant="destructive">
                                                            {t('sms.transports.cannot_send')}
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-2 text-right align-top">
                                                {can('sms.update') && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() => {
                                                            void alternar(row);
                                                        }}
                                                    >
                                                        {row.status
                                                            ? t('sms.transports.turn_off')
                                                            : t('sms.transports.turn_on')}
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
