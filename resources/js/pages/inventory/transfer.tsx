import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { usePermissions } from '@/lib/permissions';
import { useState } from 'react';

/**
 * A transfer, as the backend hands it over.
 *
 * `value` is a DECIMAL STRING: the columns are `numeric(25,4)` and a `float`
 * is not money. It is the value of the GOODS that change of place (their
 * cost), not an amount that moves.
 *
 * `in_transit` says WHERE THE STOCK IS: a transfer in transit is a stock that
 * is in NOBODY's place (neither in the origin nor in the destination), and
 * `in_transit_value` is what that stock is worth while it travels. The sheet
 * says it, because a transfer in transit without saying so looks like a lost
 * stock. And it is a DOMAIN fact, read and not deduced.
 */
export interface TransferSheet {
    id: number;
    number: string;
    transfer_date: string;
    status: 'draft' | 'in_transit' | 'received' | 'returned' | 'cancelled';
    notes: string | null;
    value: string;
    in_transit: boolean;
    in_transit_value: string;
    source: { id: number; name: string };
    destination: { id: number; name: string };
}

/**
 * A LINE of the transfer: the product, the quantity, the EXIT LOT and the
 * cost (the one of the lot, never the selling price).
 */
export interface TransferLine {
    id: number;
    product: { id: number; code: string; name: string };
    quantity: string;
    unit_cost: string;
    value: string;
    source_lot: { id: number; received_at: string; available: string; unit_cost: string } | null;
}

export interface TransferSheetProps {
    transfer: TransferSheet;
    lines: TransferLine[];
    currency: PosCurrency;
    store: { id: number; name: string; code_name: string | null };
}

/**
 * The SHEET of a transfer: its lines, its product, its quantity, its exit
 * lot and its cost.
 *
 * And the stock is in ONE of two places: on the road (in transit) or in the
 * destination (received). The state says which one, and the sheet says it
 * too.
 */
export default function TransferSheet({ transfer, lines, currency, store }: TransferSheetProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [warning, setWarning] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [returning, setReturning] = useState(false);
    const [reason, setReason] = useState('');

    /**
     * The STATE of the transfer, as the screen says it.
     */
    const etiqueta = (): string => {
        if (transfer.status === 'in_transit') {
            return t('transfers.status.in_transit');
        }

        if (transfer.status === 'received') {
            return t('transfers.status.received');
        }
        if (transfer.status === 'returned') {
            return t('transfers.status.returned');
        }

        if (transfer.status === 'cancelled') {
            return t('transfers.status.cancelled');
        }

        return t('transfers.status.draft');
    };

    const variante = (): 'secondary' | 'outline' | 'destructive' => {
        if (transfer.status === 'returned') {
            return 'destructive';
        }

        if (transfer.status === 'cancelled') {
            return 'destructive';
        }

        if (transfer.status === 'received') {
            return 'outline';
        }

        return 'secondary';
    };

    /**
     * WHERE THE STOCK IS: the sheet says it.
     *
     * A transfer IN TRANSIT is a stock that is in NOBODY's place: it left the
     * origin and it has not arrived at the destination, and its value is not
     * in the valued inventory (which is derived from the LOTS, and the stock
     * on the road is in no lot). Without saying that, a transfer in transit
     * looks like a lost stock.
     */
    const dondeEstaElStock = (): string => {
        if (transfer.status === 'in_transit') {
            return t('transfers.show.stock_in_transit');
        }

        if (transfer.status === 'received') {
            return t('transfers.show.stock_received');
        }
        if (transfer.status === 'returned') {
            return t('transfers.show.stock_returned');
        }

        if (transfer.status === 'cancelled') {
            return t('transfers.show.stock_cancelled');
        }

        return t('transfers.show.stock_draft');
    };

    /**
     * The DISPATCH: the stock LEAVES the origin store and goes on the road.
     */
    const dispatchTransfer = async () => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            const respuesta = await postJson<{ warning: string | null }>(
                `/api/transferencias/${transfer.id}/confirmar`,
                {},
            );

            setWarning(respuesta.warning);
            router.reload({ only: ['transfer', 'lines'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.index.confirm_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The RECEPTION: the stock ARRIVES at the destination store.
     */
    const receiveTransfer = async () => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            const respuesta = await postJson<{ warning: string | null }>(
                `/api/transferencias/${transfer.id}/recibir`,
                {},
            );

            setWarning(respuesta.warning);
            router.reload({ only: ['transfer', 'lines'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.index.receive_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The CANCEL: the transfer is MARKED, never deleted, and it needs a
     * reason.
     *
     * And it is ONLY possible from a DRAFT: with the stock already on the
     * road, cancelling would mean returning the goods to the origin, and that
     * is ANOTHER operation (one of its own), not something to do on the way.
     */
    const cancelTransfer = async () => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            await postJson<{ status: string }>(`/api/transferencias/${transfer.id}/anular`, { reason });

            setCancelling(false);
            setReason('');
            router.reload({ only: ['transfer', 'lines'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.cancel.error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The RETURN TO ORIGIN: the goods ON THE ROAD go back to the store they
     * left from, and to the SAME lot they left from.
     *
     * And it is NOT a cancel: a cancelled transfer never left, a returned one
     * left and came back. It needs a reason, like the cancel.
     */
    const returnToOrigin = async () => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            const respuesta = await postJson<{ warning: string | null }>(
                `/api/transferencias/${transfer.id}/devolver`,
                { reason },
            );

            setWarning(respuesta.warning);
            setReturning(false);
            setReason('');
            router.reload({ only: ['transfer', 'lines'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.return.error'));
        } finally {
            setSaving(false);
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('transfers.title'),
            href: '/transferencias',
        },
        {
            title: transfer.number,
            href: `/transferencias/${transfer.id}`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('transfers.show.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                {error !== null && (
                    <Card className="border-destructive">
                        <CardHeader>
                            <CardDescription className="text-destructive text-sm">{error}</CardDescription>
                        </CardHeader>
                    </Card>
                )}

                {warning !== null && (
                    <Card className="border-amber-500">
                        <CardHeader>
                            <CardDescription className="text-sm">{warning}</CardDescription>
                        </CardHeader>
                    </Card>
                )}

                <Card>
                    <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
                        <div>
                            <CardTitle className="text-base font-mono">{transfer.number}</CardTitle>
                            <CardDescription className="mt-1.5">{t('transfers.show.body')}</CardDescription>
                        </div>

                        <div className="flex items-center gap-2">
                            <Badge variant={variante()}>{etiqueta()}</Badge>

                            {can('transfer.create') && transfer.status === 'draft' && (
                                <Button size="sm" disabled={saving} data-testid="transfer-dispatch" onClick={dispatchTransfer}>
                                    {t('transfers.index.confirm_action')}
                                </Button>
                            )}

                            {can('transfer.create') && transfer.status === 'in_transit' && (
                                <Button size="sm" disabled={saving} data-testid="transfer-receive" onClick={receiveTransfer}>
                                    {t('transfers.index.receive_action')}
                                </Button>
                            )}
                            {can('transfer.create') && transfer.status === 'in_transit' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    data-testid="transfer-return"
                                    onClick={() => {
                                        setError(null);
                                        setWarning(null);
                                        setReason('');
                                        setReturning(true);
                                    }}
                                >
                                    {t('transfers.return.action')}
                                </Button>
                            )}

                            {can('transfer.create') && transfer.status === 'draft' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    data-testid="transfer-cancel"
                                    onClick={() => {
                                        setError(null);
                                        setWarning(null);
                                        setReason('');
                                        setCancelling(true);
                                    }}
                                >
                                    {t('transfers.cancel.action')}
                                </Button>
                            )}
                        </div>
                    </CardHeader>

                    <CardContent>
                        <div className="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <span className="text-muted-foreground">{t('common.date')}</span>
                                <div className="tabular-nums">{transfer.transfer_date}</div>
                            </div>
                            <div>
                                <span className="text-muted-foreground">{t('common.origin')}</span>
                                <div>{transfer.source.name}</div>
                            </div>
                            <div>
                                <span className="text-muted-foreground">{t('common.destination')}</span>
                                <div>{transfer.destination.name}</div>
                            </div>
                            <div>
                                <span className="text-muted-foreground">{t('transfers.show.total')}</span>
                                <div className="tabular-nums">{formatAmount(transfer.value, currency)}</div>
                            </div>
                            {transfer.notes !== null && (
                                <div className="sm:col-span-2 lg:col-span-4">
                                    <span className="text-muted-foreground">{t('transfers.show.notes')}</span>
                                    <div>{transfer.notes}</div>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* DONDE ESTA EL STOCK: la ficha lo dice, porque un traslado en
                    transito sin explicar parece un stock perdido. */}
                <Card data-testid="transfer-stock">
                    <CardHeader>
                        <CardTitle className="text-base">{t('transfers.show.stock_title')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        <p className="text-sm" data-testid="transfer-stock-where">
                            {dondeEstaElStock()}
                        </p>

                        {transfer.in_transit && (
                            <div className="mt-2 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <span className="text-muted-foreground">
                                        {t('transfers.show.in_transit_value')}
                                    </span>
                                    <div className="tabular-nums" data-testid="transfer-stock-value">
                                        {formatAmount(transfer.in_transit_value, currency)}
                                    </div>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('transfers.show.lines')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-2 py-2 text-left font-medium">{t('common.product')}</th>
                                        <th className="px-2 py-2 text-left font-medium">{t('transfers.show.lot')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('common.quantity')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('transfers.show.cost')}</th>
                                        <th className="px-2 py-2 text-right font-medium">{t('transfers.show.value')}</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {lines.map((linea) => (
                                        <tr key={linea.id} className="border-b last:border-0">
                                            <td className="px-2 py-2">
                                                {linea.product.code} · {linea.product.name}
                                            </td>
                                            <td className="px-2 py-2 font-mono">
                                                {linea.source_lot === null ? '—' : linea.source_lot.id}
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">{linea.quantity}</td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(linea.unit_cost, currency)}
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(linea.value, currency)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                <div className="flex justify-end">
                    <Link href="/transferencias" className="text-sm underline underline-offset-4">
                        {t('transfers.title')}
                    </Link>
                    <span className="text-muted-foreground ml-3 text-sm">{store.name}</span>
                </div>
            </div>

            {/* La ANULACION: el motivo es obligatorio, y solo se puede desde
                un borrador. */}
            <Dialog
                open={cancelling}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelling(false);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('transfers.cancel.title')}</DialogTitle>
                        <DialogDescription>{t('transfers.cancel.body')}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="transfer-reason">{t('common.reason')}</Label>
                        <Input
                            id="transfer-reason"
                            value={reason}
                            data-testid="transfer-reason"
                            onChange={(event) => setReason(event.target.value)}
                            placeholder={t('common.reason')}
                        />
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCancelling(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={saving || reason.trim() === ''}
                            data-testid="transfer-cancel-confirm"
                            onClick={cancelTransfer}
                        >
                            {t('transfers.cancel.action')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            {/* La DEVOLUCION AL ORIGEN: el motivo es obligatorio, y solo se
                puede con el stock en camino. */}
            <Dialog
                open={returning}
                onOpenChange={(open) => {
                    if (!open) {
                        setReturning(false);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('transfers.return.title')}</DialogTitle>
                        <DialogDescription>{t('transfers.return.body')}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="transfer-return-reason">{t('common.reason')}</Label>
                        <Input
                            id="transfer-return-reason"
                            value={reason}
                            data-testid="transfer-return-reason"
                            onChange={(event) => setReason(event.target.value)}
                            placeholder={t('common.reason')}
                        />
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setReturning(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={saving || reason.trim() === ''}
                            data-testid="transfer-return-confirm"
                            onClick={returnToOrigin}
                        >
                            {t('transfers.return.action')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

        </AppLayout>
    );
}
