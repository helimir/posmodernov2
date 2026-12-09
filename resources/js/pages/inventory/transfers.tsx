import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { usePermissions } from '@/lib/permissions';
import { Plus } from 'lucide-react';
import { useState } from 'react';

/**
 * A transfer of the listing, as the backend hands it over.
 *
 * `value` is a DECIMAL STRING: the columns are `numeric(25,4)` and a `float`
 * is not money. It is the value of the GOODS that change of place (their
 * cost), not an amount that moves: a transfer moves stock, not money.
 */
export interface TransferRow {
    id: number;
    number: string;
    transfer_date: string;
    status: 'draft' | 'in_transit' | 'received' | 'cancelled';
    value: string;
    lines_count: number;
    source: { id: number; name: string };
    destination: { id: number; name: string };
}

/**
 * A store of the scope: the origin or the destination of the move.
 */
export interface StoreOption {
    id: number;
    name: string;
}

/**
 * A product of the catalogue of the scope.
 */
export interface ProductOption {
    id: number;
    code: string;
    name: string;
}

/**
 * A LIVE LAYER of the scope: the stock leaves from a CONCRETE lot, and this
 * is the lot the screen offers.
 */
export interface LotOption {
    id: number;
    product_id: number;
    store_id: number;
    available: string;
    unit_cost: string;
    received_at: string;
}

export interface TransfersProps {
    transfers: TransferRow[];
    stores: StoreOption[];
    products: ProductOption[];
    lots: LotOption[];
    currency: PosCurrency;
    business_date: string;
    store: { id: number; name: string; code_name: string | null };
}

/**
 * The draft of a LINE of the transfer.
 */
interface TransferLineDraft {
    product_id: string;
    source_lot_id: string;
    quantity: string;
}

/**
 * The TRANSFERS: the stock that moves from one store to another.
 *
 * A transfer is NOT a purchase: it is the same inventory in another place,
 * so it generates no debt, no expense and no income. The stock leaves from a
 * CONCRETE lot, and it moves in TWO times: dispatching takes it out of the
 * origin (and it is on the road until it is received), and receiving brings
 * it into the destination with its new lot.
 */
export default function Transfers({
    transfers,
    stores,
    products,
    lots,
    currency,
    business_date,
    store,
}: TransfersProps) {
    const t = useTranslator();
    const { can } = usePermissions();
    const [error, setError] = useState<string | null>(null);
    const [warning, setWarning] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);
    const [creating, setCreating] = useState(false);
    const [cancelling, setCancelling] = useState<TransferRow | null>(null);
    const [reason, setReason] = useState('');
    const [sourceStoreId, setSourceStoreId] = useState(String(store.id));
    const [destinationStoreId, setDestinationStoreId] = useState('');
    const [lines, setLines] = useState<TransferLineDraft[]>([]);

    /**
     * The STATE of a transfer, as the screen says it.
     *
     * The state says WHERE THE STOCK IS: in the origin (draft), on the road
     * (in transit) or in the destination (received).
     */
    const etiqueta = (row: TransferRow): string => {
        if (row.status === 'in_transit') {
            return t('transfers.status.in_transit');
        }

        if (row.status === 'received') {
            return t('transfers.status.received');
        }

        if (row.status === 'cancelled') {
            return t('transfers.status.cancelled');
        }

        return t('transfers.status.draft');
    };

    const variante = (row: TransferRow): 'secondary' | 'outline' | 'destructive' => {
        if (row.status === 'cancelled') {
            return 'destructive';
        }

        if (row.status === 'received') {
            return 'outline';
        }

        return 'secondary';
    };

    /**
     * The LOTS of the product in the origin store: the stock leaves from a
     * concrete lot, and only the lots of that store can be moved.
     */
    const lotesDeLaLinea = (linea: TransferLineDraft): LotOption[] => {
        if (linea.product_id === '' || sourceStoreId === '') {
            return [];
        }

        return lots.filter(
            (lote) => lote.product_id.toString() === linea.product_id && lote.store_id.toString() === sourceStoreId,
        );
    };

    /**
     * The ALTA: the transfer is DECLARED in the server (with its number and
     * its lines). Declaring it does not move any stock: that is what the
     * dispatch does.
     */
    const createTransfer = async () => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            const respuesta = await postJson<{ warning: string | null }>('/api/transferencias', {
                source_store_id: Number(sourceStoreId),
                destination_store_id: Number(destinationStoreId),
                lines: lines.map((linea) => ({
                    product_id: Number(linea.product_id),
                    source_lot_id: Number(linea.source_lot_id),
                    quantity: linea.quantity,
                })),
            });

            setCreating(false);
            setDestinationStoreId('');
            setLines([]);
            setWarning(respuesta.warning);
            router.reload({ only: ['transfers'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.index.create_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The DISPATCH: the stock LEAVES the origin store and goes on the road.
     */
    const dispatchTransfer = async (row: TransferRow) => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            const respuesta = await postJson<{ warning: string | null }>(`/api/transferencias/${row.id}/confirmar`, {});

            setWarning(respuesta.warning);
            router.reload({ only: ['transfers'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.index.confirm_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The RECEPTION: the stock ARRIVES at the destination store.
     */
    const receiveTransfer = async (row: TransferRow) => {
        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            const respuesta = await postJson<{ warning: string | null }>(`/api/transferencias/${row.id}/recibir`, {});

            setWarning(respuesta.warning);
            router.reload({ only: ['transfers'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.index.receive_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The CANCEL: the transfer is MARKED, never deleted, and it needs a
     * reason.
     */
    const cancelTransfer = async () => {
        if (cancelling === null) {
            return;
        }

        setError(null);
        setWarning(null);
        setSaving(true);

        try {
            await postJson<{ status: string }>(`/api/transferencias/${cancelling.id}/anular`, { reason });

            setCancelling(null);
            setReason('');
            router.reload({ only: ['transfers'] });
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : t('transfers.index.cancel_error'));
        } finally {
            setSaving(false);
        }
    };

    /**
     * The line of the transfer that is being written.
     */
    const nuevaLinea = (): TransferLineDraft => ({
        product_id: '',
        source_lot_id: '',
        quantity: '1',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('transfers.title'),
            href: '/transferencias',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('transfers.title')} />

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
                            <CardTitle className="text-base">
                                {transfers.length}{' '}
                                {transfers.length === 1
                                    ? t('transfers.index.count_one')
                                    : t('transfers.index.count_many')}
                                <span className="text-muted-foreground ml-2 text-sm font-normal">
                                    {t('transfers.index.in_store', { store: store.name })}
                                </span>
                            </CardTitle>
                            <CardDescription className="mt-1.5">{t('transfers.index.body')}</CardDescription>
                        </div>

                        {can('transfer.create') && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    setError(null);
                                    setWarning(null);
                                    setSourceStoreId(String(store.id));
                                    setDestinationStoreId('');
                                    setLines([nuevaLinea()]);
                                    setCreating(true);
                                }}
                            >
                                <Plus />
                                {t('transfers.index.new')}
                            </Button>
                        )}
                    </CardHeader>

                    <CardContent>
                        {transfers.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('transfers.index.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">
                                                {t('transfers.index.number')}
                                            </th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.date')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.origin')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.destination')}</th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                {t('transfers.index.lines')}
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                {t('transfers.index.value')}
                                            </th>
                                            <th className="px-2 py-2 text-left font-medium">{t('common.status')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('common.actions')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {transfers.map((row) => (
                                            <tr
                                                key={row.id}
                                                className={
                                                    row.status === 'cancelled'
                                                        ? 'border-b last:border-0 text-muted-foreground'
                                                        : 'border-b last:border-0'
                                                }
                                                data-testid={`transfer-row-${row.id}`}
                                            >
                                                <td className="px-2 py-2 font-mono">
                                                    <Link
                                                        href={`/transferencias/${row.id}`}
                                                        className="underline underline-offset-4"
                                                        data-testid={`transfer-number-${row.id}`}
                                                    >
                                                        {row.number}
                                                    </Link>
                                                </td>
                                                <td className="px-2 py-2 tabular-nums">{row.transfer_date}</td>
                                                <td className="px-2 py-2">{row.source.name}</td>
                                                <td className="px-2 py-2">{row.destination.name}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">{row.lines_count}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(row.value, currency)}
                                                </td>
                                                <td className="px-2 py-2">
                                                    <Badge variant={variante(row)}>{etiqueta(row)}</Badge>
                                                </td>
                                                <td className="px-2 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {can('transfer.create') && row.status === 'draft' && (
                                                            <Button variant="outline" size="sm" disabled={saving} onClick={() => dispatchTransfer(row)}>
                                                                {t('transfers.index.confirm_action')}
                                                            </Button>
                                                        )}

                                                        {can('transfer.create') && row.status === 'in_transit' && (
                                                            <Button variant="outline" size="sm" disabled={saving} onClick={() => receiveTransfer(row)}>
                                                                {t('transfers.index.receive_action')}
                                                            </Button>
                                                        )}

                                                        {can('transfer.create') && row.status === 'draft' && (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setError(null);
                                                                    setWarning(null);
                                                                    setReason('');
                                                                    setCancelling(row);
                                                                }}
                                                            >
                                                                {t('transfers.index.cancel_action')}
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

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('common.business_date')}</CardTitle>
                        <CardDescription className="mt-1.5">{business_date}</CardDescription>
                    </CardHeader>
                </Card>
            </div>

            {/* El ALTA: el almacen origen, el destino y las lineas. */}
            <Dialog
                open={creating}
                onOpenChange={(open) => {
                    if (!open) {
                        setCreating(false);
                    }
                }}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('transfers.index.new')}</DialogTitle>
                        <DialogDescription>{t('transfers.index.body')}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="transfer-source">{t('common.origin')}</Label>
                            <Select value={sourceStoreId} onValueChange={(value) => setSourceStoreId(value)}>
                                <SelectTrigger id="transfer-source" aria-label={t('transfers.index.source_hint')}>
                                    <SelectValue placeholder={t('transfers.index.source_hint')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {stores.map((almacen) => (
                                        <SelectItem key={almacen.id} value={almacen.id.toString()}>
                                            {almacen.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="transfer-destination">{t('common.destination')}</Label>
                            <Select value={destinationStoreId} onValueChange={(value) => setDestinationStoreId(value)}>
                                <SelectTrigger
                                    id="transfer-destination"
                                    aria-label={t('transfers.index.destination_hint')}
                                >
                                    <SelectValue placeholder={t('transfers.index.destination_hint')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {stores
                                        .filter((almacen) => almacen.id.toString() !== sourceStoreId)
                                        .map((almacen) => (
                                            <SelectItem key={almacen.id} value={almacen.id.toString()}>
                                                {almacen.name}
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {lines.map((linea, indice) => (
                            <div key={indice} className="grid gap-2 rounded-lg border p-3">
                                <div className="grid gap-2">
                                    <Label htmlFor={`transfer-product-${indice}`}>{t('common.product')}</Label>
                                    <Select
                                        value={linea.product_id}
                                        onValueChange={(value) => {
                                            const copia = [...lines];

                                            copia[indice] = { ...linea, product_id: value, source_lot_id: '' };

                                            setLines(copia);
                                        }}
                                    >
                                        <SelectTrigger
                                            id={`transfer-product-${indice}`}
                                            aria-label={t('transfers.index.product_hint')}
                                        >
                                            <SelectValue placeholder={t('common.product')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {products.map((producto) => (
                                                <SelectItem key={producto.id} value={producto.id.toString()}>
                                                    {producto.code} · {producto.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor={`transfer-lot-${indice}`}>{t('transfers.index.lot')}</Label>
                                    <Select
                                        value={linea.source_lot_id}
                                        onValueChange={(value) => {
                                            const copia = [...lines];

                                            copia[indice] = { ...linea, source_lot_id: value };

                                            setLines(copia);
                                        }}
                                    >
                                        <SelectTrigger
                                            id={`transfer-lot-${indice}`}
                                            aria-label={t('transfers.index.lot_hint')}
                                        >
                                            <SelectValue placeholder={t('transfers.index.lot')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {lotesDeLaLinea(linea).map((lote) => (
                                                <SelectItem key={lote.id} value={lote.id.toString()}>
                                                    {lote.id} · {lote.available}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor={`transfer-quantity-${indice}`}>{t('common.quantity')}</Label>
                                    <Input
                                        id={`transfer-quantity-${indice}`}
                                        value={linea.quantity}
                                        onChange={(event) => {
                                            const copia = [...lines];

                                            copia[indice] = { ...linea, quantity: event.target.value };

                                            setLines(copia);
                                        }}
                                        placeholder={t('transfers.index.quantity_example')}
                                    />
                                </div>

                                <div className="flex justify-end">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setLines(lines.filter((_, i) => i !== indice))}
                                    >
                                        {t('transfers.index.remove_line')}
                                    </Button>
                                </div>
                            </div>
                        ))}

                        <Button variant="outline" size="sm" onClick={() => setLines([...lines, nuevaLinea()])}>
                            <Plus />
                            {t('common.add_line')}
                        </Button>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCreating(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={saving} onClick={createTransfer}>
                            {t('transfers.index.create')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* La ANULACION: el motivo es obligatorio. */}
            <Dialog
                open={cancelling !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelling(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('transfers.index.cancel_title')}</DialogTitle>
                        <DialogDescription>{t('transfers.index.cancel_body')}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="transfer-reason">{t('common.reason')}</Label>
                        <Input
                            id="transfer-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            placeholder={t('common.reason')}
                        />
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCancelling(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={saving} onClick={cancelTransfer}>
                            {t('transfers.index.cancel_action')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
