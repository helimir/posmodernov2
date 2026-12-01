import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { FileWarning, Printer, ScrollText, Send } from 'lucide-react';
import { useState } from 'react';

/**
 * A paper CONTINGENCY FORM, as the backend hands it over.
 *
 * A contingency form is the PAPER a store falls back to when the electronic
 * system cannot issue. It is NOT a fiscal document: opening one issues no
 * receipt and burns no correlative. What it declares is the range of numbers
 * the form came with, the taxated cause it was opened for, and which of its
 * physical documents were actually used.
 */
export interface ContingencyFormRow {
    id: number;
    store_id: number;
    fiscal_profile_id: number;
    profile_code: string;
    profile_name: string;
    cause: string;
    cause_label: string;
    control_from: number;
    control_to: number;
    document_from: number;
    document_to: number;
    used_document_from: number | null;
    used_document_to: number | null;
    used_control_from: number | null;
    used_control_to: number | null;
    issued_at: string | null;
    registered_at: string | null;
    pdf_remitted_at: string | null;
    failed_issuances_at_open: number | null;
    status: string;
    prints: number;
}

/**
 * A CLOSED set of choices: the eight taxated causes.
 */
export interface ContingencyChoice {
    value: string;
    label: string;
}

export interface ContingencyIndexProps {
    forms: ContingencyFormRow[];
    causes: ContingencyChoice[];
    store: { id: number; name: string; code_name: string | null };
    evidence: { failed_issuances: number };
    warnings: string[];
}

/**
 * The form of the ALTA of a contingency form.
 */
interface OpenDraft {
    cause: string;
    control_from: string;
    control_to: string;
    document_from: string;
    document_to: string;
}

/**
 * The form of the REGISTRO of the physical documents used.
 */
interface UsageDraft {
    document_from: string;
    document_to: string;
    control_from: string;
    control_to: string;
}

/**
 * The CONTINGENCY screen: the paper forms of the store and what is left to do
 * with each one.
 *
 * The screen is deliberately plain. The contingency is used at the WORST
 * moment — the system is failing — so it opens fast, says what has to be
 * done, and asks for nothing that is not needed.
 *
 * The three acts are three different acts, and each one has its own
 * permission: the till opens the form and registers what it used (it saw
 * it), the accountant remits the PDFs the next day (it answers for that),
 * and both can print the sheet.
 */
export default function ContingencyIndex({ forms, causes, store, evidence, warnings }: ContingencyIndexProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const [open, setOpen] = useState(false);
    const [opening, setOpening] = useState<OpenDraft>({
        cause: '',
        control_from: '1',
        control_to: '500',
        document_from: '1',
        document_to: '100',
    });

    const [registering, setRegistering] = useState<ContingencyFormRow | null>(null);
    const [usage, setUsage] = useState<UsageDraft>({
        document_from: '',
        document_to: '',
        control_from: '',
        control_to: '',
    });

    const [printing, setPrinting] = useState<ContingencyFormRow | null>(null);
    const [reason, setReason] = useState('');

    const resetOpening = () => {
        setOpening({ cause: '', control_from: '1', control_to: '500', document_from: '1', document_to: '100' });
    };

    const resetUsage = () => {
        setUsage({ document_from: '', document_to: '', control_from: '', control_to: '' });
    };

    const abrir = async () => {
        setError(null);
        setBusy(true);

        try {
            await postJson('/api/fiscal/contingencia', {
                cause: opening.cause,
                control_from: opening.control_from,
                control_to: opening.control_to,
                document_from: opening.document_from,
                document_to: opening.document_to,
            });

            setOpen(false);
            resetOpening();
            router.reload();
        } catch (fallo) {
            setError((fallo as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const registrar = async () => {
        if (registering === null) {
            return;
        }

        setError(null);
        setBusy(true);

        try {
            await postJson(`/api/fiscal/contingencia/${registering.id}/registro`, {
                document_from: usage.document_from,
                document_to: usage.document_to,
                control_from: usage.control_from,
                control_to: usage.control_to,
            });

            setRegistering(null);
            resetUsage();
            router.reload();
        } catch (fallo) {
            setError((fallo as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const remitir = async (row: ContingencyFormRow) => {
        setError(null);
        setBusy(true);

        try {
            await postJson(`/api/fiscal/contingencia/${row.id}/remision`, {});
            router.reload();
        } catch (fallo) {
            setError((fallo as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const imprimir = async (row: ContingencyFormRow) => {
        setError(null);
        setBusy(true);

        // The window opens FIRST: a browser blocks a window that opens after
        // an await, and the sheet has to come out even when the audit write
        // is slow.
        const ventana = window.open('', '_blank');

        try {
            const respuesta = await postJson<{ url: string }>(`/api/fiscal/contingencia/${row.id}/impresion`, {
                reason: reason,
            });

            if (ventana !== null) {
                ventana.location.href = respuesta.url;
            }

            setPrinting(null);
            setReason('');
            router.reload();
        } catch (fallo) {
            ventana?.close();
            setError((fallo as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('common.paper_contingency'),
            href: '/fiscal/contingencia',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('common.paper_contingency')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm">{error}</CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {warnings.length > 0 && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardTitle className="text-base">{t('fiscal.contingency.about')}</CardTitle>
                            <CardDescription>
                                <ul className="list-disc space-y-1 pl-4">
                                    {warnings.map((warning) => (
                                        <li key={warning}>{warning}</li>
                                    ))}
                                </ul>
                            </CardDescription>
                        </CardHeader>
                    </Card>
                )}

                <Card>
                    <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
                        <div>
                            <CardTitle className="text-base">
                                {forms.length} {forms.length === 1 ? 'form' : 'forms'}
                            </CardTitle>
                            <CardDescription className="mt-1.5">
                                {t('fiscal.contingency.paper_of')} {store.name} is only for contingency, and the form is the paper that came from
                                the printer: the system declares the range it carries and never renumbers it. The
                                physical documents are registered when the contingency ends, and the PDFs are remitted the
                                next day.{' '}
                                {evidence.failed_issuances} {evidence.failed_issuances === 1 ? 'issuance' : 'issuances'} of
                                this store could not go through the electronic channel.
                            </CardDescription>
                        </div>

                        {can('contingency.open') && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    setError(null);
                                    resetOpening();
                                    setOpen(true);
                                }}
                            >
                                <FileWarning />
                                {t('fiscal.contingency.open_form')}
                            </Button>
                        )}
                    </CardHeader>

                    <CardContent>
                        {forms.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                There is no contingency form yet. Open one only when the electronic system cannot issue.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('fiscal.contingency.cause')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.profile')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('fiscal.contingency.control_range')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('fiscal.contingency.document_range')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('fiscal.contingency.documents_used')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.state')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {forms.map((row) => (
                                            <tr key={row.id} className="border-b last:border-0">
                                                <td className="px-2 py-2">{row.cause_label || '—'}</td>
                                                <td className="px-2 py-2">
                                                    <span className="font-mono text-xs">{row.profile_code}</span>
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {row.control_from}–{row.control_to}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {row.document_from}–{row.document_to}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {row.used_document_from === null
                                                        ? '—'
                                                        : `${row.used_document_from}–${row.used_document_to}`}
                                                </td>
                                                <td className="px-2 py-2">{row.status}</td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {can('contingency.register') && row.status === 'open' && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setError(null);
                                                                    setUsage({
                                                                        document_from: String(row.document_from),
                                                                        document_to: String(row.document_to),
                                                                        control_from: String(row.control_from),
                                                                        control_to: String(row.control_to),
                                                                    });
                                                                    setRegistering(row);
                                                                }}
                                                            >
                                                                <ScrollText />
                                                                {t('fiscal.contingency.register')}
                                                            </Button>
                                                        )}

                                                        {can('contingency.remit') && row.status === 'registered' && (
                                                            <Button variant="outline" size="sm" disabled={busy} onClick={() => remitir(row)}>
                                                                <Send />
                                                                {t('fiscal.contingency.remit')}
                                                            </Button>
                                                        )}

                                                        {can('contingency.print') && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setError(null);
                                                                    setReason('');
                                                                    setPrinting(row);
                                                                }}
                                                            >
                                                                <Printer />
                                                                {t('common.print_action')}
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

            <Dialog open={open} onOpenChange={(value) => (value ? setOpen(true) : setOpen(false))}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('fiscal.contingency.open_title')}</DialogTitle>
                        <DialogDescription>
                            The paper comes from the printer with its numbers already on it: declare the range it carries
                            and the taxated cause it is opened for. Opening a form issues no receipt and burns no
                            correlative.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="contingency-cause">{t('fiscal.contingency.cause')}</Label>
                            <Select value={opening.cause} onValueChange={(value) => setOpening({ ...opening, cause: value })}>
                                <SelectTrigger id="contingency-cause" aria-label={t('fiscal.contingency.cause_hint')}>
                                    <SelectValue placeholder={t('fiscal.contingency.cause_placeholder')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {causes.map((cause) => (
                                        <SelectItem key={cause.value} value={cause.value}>
                                            {cause.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="contingency-control-from">{t('fiscal.contingency.first_control')}</Label>
                            <Input
                                id="contingency-control-from"
                                type="number"
                                min={1}
                                value={opening.control_from}
                                onChange={(event) => setOpening({ ...opening, control_from: event.target.value })}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="contingency-control-to">{t('fiscal.contingency.last_control')}</Label>
                            <Input
                                id="contingency-control-to"
                                type="number"
                                min={1}
                                value={opening.control_to}
                                onChange={(event) => setOpening({ ...opening, control_to: event.target.value })}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="contingency-document-from">{t('fiscal.contingency.first_document')}</Label>
                            <Input
                                id="contingency-document-from"
                                type="number"
                                min={1}
                                value={opening.document_from}
                                onChange={(event) => setOpening({ ...opening, document_from: event.target.value })}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="contingency-document-to">{t('fiscal.contingency.last_document')}</Label>
                            <Input
                                id="contingency-document-to"
                                type="number"
                                min={1}
                                value={opening.document_to}
                                onChange={(event) => setOpening({ ...opening, document_to: event.target.value })}
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={busy || opening.cause === ''} onClick={abrir}>
                            <FileWarning />
                            {t('fiscal.contingency.open_the_form')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={registering !== null}
                onOpenChange={(value) => (value ? setRegistering(registering) : setRegistering(null))}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('fiscal.contingency.register_used')}</DialogTitle>
                        <DialogDescription>
                            The documents that were written on the paper are the ones the reconciliation counts. They have
                            to be inside the range the form carries.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="usage-document-from">{t('fiscal.contingency.first_document_used')}</Label>
                            <Input
                                id="usage-document-from"
                                type="number"
                                min={1}
                                value={usage.document_from}
                                onChange={(event) => setUsage({ ...usage, document_from: event.target.value })}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="usage-document-to">{t('fiscal.contingency.last_document_used')}</Label>
                            <Input
                                id="usage-document-to"
                                type="number"
                                min={1}
                                value={usage.document_to}
                                onChange={(event) => setUsage({ ...usage, document_to: event.target.value })}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="usage-control-from">{t('fiscal.contingency.first_control_used')}</Label>
                            <Input
                                id="usage-control-from"
                                type="number"
                                min={1}
                                value={usage.control_from}
                                onChange={(event) => setUsage({ ...usage, control_from: event.target.value })}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="usage-control-to">{t('fiscal.contingency.last_control_used')}</Label>
                            <Input
                                id="usage-control-to"
                                type="number"
                                min={1}
                                value={usage.control_to}
                                onChange={(event) => setUsage({ ...usage, control_to: event.target.value })}
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setRegistering(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={busy} onClick={registrar}>
                            <ScrollText />
                            {t('fiscal.contingency.register')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={printing !== null} onOpenChange={(value) => (value ? setPrinting(printing) : setPrinting(null))}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('fiscal.contingency.print_sheet')}</DialogTitle>
                        <DialogDescription>
                            {printing !== null && printing.prints > 0
                                ? 'This sheet has already been printed. Printing it again is a reprint, and a reprint says why.'
                                : 'The sheet is the document of the reconciliation: the form, its cause and the range of physical documents used.'}
                        </DialogDescription>
                    </DialogHeader>

                    {printing !== null && printing.prints > 0 && (
                        <div className="grid gap-2">
                            <Label htmlFor="print-reason">{t('fiscal.contingency.reprint_reason')}</Label>
                            <Input
                                id="print-reason"
                                value={reason}
                                onChange={(event) => setReason(event.target.value)}
                                placeholder={t('fiscal.contingency.reprint_hint')}
                            />
                        </div>
                    )}

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setPrinting(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={busy} onClick={() => printing !== null && imprimir(printing)}>
                            <Printer />
                            {t('common.print_action')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
