import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { useState } from 'react';

/**
 * A CUSTOMER of the store, as the backend hands it over.
 */
export interface SmsCustomer {
    id: number;
    name: string;
    mobile: string;
}

/**
 * A TEMPLATE of the SMS, with its text.
 */
export interface SmsTemplate {
    tag_name: string;
    type: string | null;
    body: string;
}

/**
 * A TRANSPORT of the SMS, as the backend hands it over.
 */
export interface SmsTransport {
    id: number;
    code: string;
    name: string;
    status: boolean;
}

export interface SmsSendProps {
    customers: SmsCustomer[];
    templates: SmsTemplate[];
    transports: SmsTransport[];
}

/**
 * The MARKERS of a template: the data it needs, written `{{like_this}}`.
 *
 * And THE CUSTOMER'S DATA comes from the person: the name and the number are
 * not asked. The rest is asked, one field per marker.
 */
function marcadoresDe(texto: string): string[] {
    const encontrados = texto.match(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi) ?? [];

    return [...new Set(encontrados.map((marcador) => marcador.replace(/[{}\s]/g, '')))].filter(
        (marcador) => !['customer_name', 'customer_mobile'].includes(marcador)
    );
}

/**
 * The SCREEN of sending: to whom, with which template and when.
 *
 * And QUEUEING IS NOT SENDING: the screen writes the row and goes on. The
 * transport is called later, by the job of the queue. A till that waits for
 * Twilio is a till that hangs when Twilio falls.
 */
export default function SmsSend({ customers, templates, transports }: SmsSendProps) {
    const t = useTranslator();
    const [cliente, setCliente] = useState('');
    const [plantilla, setPlantilla] = useState('');
    const [transporte, setTransporte] = useState('');
    const [programado, setProgramado] = useState('');
    const [datos, setDatos] = useState<Record<string, string>>({});
    const [error, setError] = useState<string | null>(null);
    const [enviado, setEnviado] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const elegida = templates.find((row) => row.tag_name === plantilla) ?? null;

    const marcadores = elegida ? marcadoresDe(elegida.body) : [];

    /**
     * QUEUES the message: the text is composed on the server, with the data it
     * knows.
     */
    const enviar = async (): Promise<void> => {
        setBusy(true);
        setError(null);
        setEnviado(null);

        try {
            const respuesta = await postJson<{ id: number }>('/api/sms/envios', {
                customer_id: Number(cliente),
                template: plantilla,
                transport: transporte || undefined,
                scheduled_at: programado || undefined,
                data: datos,
            });

            setEnviado(t('sms.send.queued', { id: String(respuesta.id) }));
            setDatos({});
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('sms.send.error'));
        } finally {
            setBusy(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('sms.send.title'),
            href: '/sms/enviar',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('sms.send.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardTitle className="text-base">{t('sms.send.error')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm">{error}</p>
                        </CardContent>
                    </Card>
                )}

                {enviado !== null && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('sms.send.queued_title')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm">{enviado}</p>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('sms.send.title')}</CardTitle>
                        <CardDescription>{t('sms.send.description')}</CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="customer">{t('sms.send.customer')}</Label>
                            <Select value={cliente} onValueChange={setCliente}>
                                <SelectTrigger id="customer" className="w-full">
                                    <SelectValue placeholder={t('sms.send.customer_placeholder')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {customers.map((row) => (
                                        <SelectItem key={row.id} value={String(row.id)}>
                                            {row.name} · {row.mobile}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="template">{t('sms.send.template')}</Label>
                            <Select
                                value={plantilla}
                                onValueChange={(valor) => {
                                    setPlantilla(valor);
                                    setDatos({});
                                }}
                            >
                                <SelectTrigger id="template" className="w-full">
                                    <SelectValue placeholder={t('sms.send.template_placeholder')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {templates.map((row) => (
                                        <SelectItem key={row.tag_name} value={row.tag_name}>
                                            {row.type ?? row.tag_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {elegida !== null && (
                            <div className="rounded-lg border p-3">
                                <p className="text-sm">{t('sms.send.preview')}</p>
                                <p className="mt-1 text-sm whitespace-pre-wrap">{elegida.body}</p>
                            </div>
                        )}

                        {marcadores.map((marcador) => (
                            <div key={marcador} className="flex flex-col gap-1">
                                <Label htmlFor={`data-${marcador}`}>{marcador}</Label>
                                <Input
                                    id={`data-${marcador}`}
                                    value={datos[marcador] ?? ''}
                                    onChange={(evento) =>
                                        setDatos({ ...datos, [marcador]: evento.target.value })
                                    }
                                />
                            </div>
                        ))}

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="transport">{t('sms.send.transport')}</Label>
                            <Select value={transporte} onValueChange={setTransporte}>
                                <SelectTrigger id="transport" className="w-full">
                                    <SelectValue placeholder={t('sms.send.transport_placeholder')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {transports.map((row) => (
                                        <SelectItem key={row.id} value={row.code}>
                                            {row.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-1">
                            <Label htmlFor="scheduled_at">{t('sms.send.scheduled_at')}</Label>
                            <Input
                                id="scheduled_at"
                                type="datetime-local"
                                value={programado}
                                onChange={(evento) => setProgramado(evento.target.value)}
                            />
                        </div>

                        <div>
                            <Button
                                disabled={busy || cliente === '' || plantilla === ''}
                                onClick={() => {
                                    void enviar();
                                }}
                            >
                                {t('sms.send.submit')}
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
