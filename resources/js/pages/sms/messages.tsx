import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * A MESSAGE of the SMS, as the backend hands it over.
 *
 * And the `response` is WHAT THE TRANSPORT ANSWERED: the identifier when it
 * accepted it, the reason when it did not. And `attempts` says how many times
 * it was tried.
 */
export interface SmsMessageRow {
    id: number;
    recipient_name: string | null;
    mobile_number: string;
    body: string;
    status: string;
    sent_at: string | null;
    scheduled_at: string | null;
    attempts: number;
    response: string | null;
}

export interface SmsMessagesProps {
    messages: SmsMessageRow[];
    statuses: string[];
    filter: string;
}

/**
 * The REPORT of the deliveries: the messages, with their state and their reason.
 *
 * And THE LIST BRINGS EVERYTHING: a message that went out is a FACT, and one
 * that failed without being seen is a message that is lost in silence.
 */
export default function SmsMessages({ messages, statuses, filter }: SmsMessagesProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    /**
     * Sends it AGAIN: the human act. Only what failed or ran out of attempts
     * is sent again, and the one who asks knows why.
     */
    const reenviar = async (row: SmsMessageRow): Promise<void> => {
        setBusy(true);
        setError(null);

        try {
            await postJson(`/api/sms/mensajes/${row.id}/reenvio`, {});

            router.reload({ only: ['messages'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('sms.messages.error'));
        } finally {
            setBusy(false);
        }
    };

    const etiqueta = (estado: string): string => {
        if (estado === 'sent') {
            return t('sms.messages.sent');
        }

        if (estado === 'failed') {
            return t('sms.messages.failed');
        }

        if (estado === 'dead') {
            return t('sms.messages.dead');
        }

        if (estado === 'sending') {
            return t('sms.messages.sending');
        }

        return t('sms.messages.pending');
    };

    const variante = (estado: string): 'default' | 'secondary' | 'destructive' => {
        if (estado === 'sent') {
            return 'default';
        }

        if (estado === 'failed' || estado === 'dead') {
            return 'destructive';
        }

        return 'secondary';
    };

    const reenviable = (estado: string): boolean => estado === 'failed' || estado === 'dead';

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('sms.messages.title'),
            href: '/sms/mensajes',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('sms.messages.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardTitle className="text-base">{t('sms.messages.error')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm">{error}</p>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('sms.messages.title')}</CardTitle>
                        <CardDescription>{t('sms.messages.description')}</CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4">
                        <div className="w-64">
                            <Select
                                value={filter}
                                onValueChange={(valor) =>
                                    router.get('/sms/mensajes', { status: valor || undefined }, { preserveState: true })
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('sms.messages.all_statuses')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="">{t('sms.messages.all_statuses')}</SelectItem>
                                    {statuses.map((value) => (
                                        <SelectItem key={value} value={value}>
                                            {etiqueta(value)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr>
                                        <th className="text-left">{t('sms.messages.recipient')}</th>
                                        <th className="text-left">{t('sms.messages.body')}</th>
                                        <th className="text-left">{t('sms.messages.state')}</th>
                                        <th className="text-left">{t('sms.messages.attempts')}</th>
                                        <th className="text-left">{t('sms.messages.answer')}</th>
                                        <th className="text-right">{t('sms.messages.actions')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {messages.map((row) => (
                                        <tr key={row.id}>
                                            <td className="py-2 pr-4 align-top">
                                                <div>{row.recipient_name ?? '-'}</div>
                                                <div className="text-muted-foreground font-mono">{row.mobile_number}</div>
                                            </td>
                                            <td className="py-2 pr-4 align-top">{row.body}</td>
                                            <td className="py-2 pr-4 align-top">
                                                <Badge variant={variante(row.status)}>{etiqueta(row.status)}</Badge>
                                            </td>
                                            <td className="py-2 pr-4 align-top">{row.attempts}</td>
                                            <td className="py-2 pr-4 align-top">{row.response ?? '-'}</td>
                                            <td className="py-2 text-right align-top">
                                                {can('sms.send') && reenviable(row.status) && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() => {
                                                            void reenviar(row);
                                                        }}
                                                    >
                                                        {t('sms.messages.resend')}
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
