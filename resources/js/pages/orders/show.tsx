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
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useState } from 'react';

/**
 * A LINE of the order: what was asked for, with the ORDERED price.
 *
 * The amounts are DECIMAL STRINGS: the columns are `numeric(25,4)` and a
 * `float` is not money. The tax of the line is the one of the TAX ENGINE.
 */
export interface OrderLine {
    product_id: number;
    code: string;
    name: string;
    quantity: string;
    unit_price: string;
    discount: string;
    base_amount: string;
    tax_amount: string;
    line_total: string;
}

export interface OrderSheet {
    id: number;
    reference_no: string;
    number: number;
    status: 'placed' | 'confirmed' | 'converted' | 'cancelled';
    business_date: string | null;
    placed_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    converted_at: string | null;
    customer: { id: number; name: string; tax_id: string | null };
    store: { id: number; name: string };
    lines: OrderLine[];
    totals: {
        subtotal: string;
        discount: string;
        tax_total: string;
        rounding_adjustment: string;
        grand_total: string;
    };
    sale_id: number | null;
    sale_reference_no: string | null;
    can_confirm: boolean;
    can_cancel: boolean;
}

export interface OrdersShowProps {
    order: OrderSheet;
    currency: PosCurrency;
    business_date: string;
}

/**
 * The SHEET of an order: what the customer asked for, and what became of it.
 *
 * AND THE SCREEN IS OF TWO WRITINGS: the CONFIRMATION (the business takes
 * the commitment) and the CANCELLATION (the commitment is closed, with its
 * reason). A pending order is not MODIFIED: its number and its price are
 * already the promise of the business.
 */
export default function OrdersShow({ order, currency }: OrdersShowProps) {
    const t = useTranslator();
    const [motivo, setMotivo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [aviso, setAviso] = useState<string | null>(null);

    /**
     * The STATE of an order, as the screen says it.
     */
    const etiquetaEstado = (): string => {
        if (order.status === 'confirmed') {
            return t('orders.status.confirmed');
        }

        if (order.status === 'converted') {
            return t('orders.status.converted');
        }

        if (order.status === 'cancelled') {
            return t('orders.status.cancelled');
        }

        return t('orders.status.placed');
    };

    /**
     * The CONFIRMATION: the business takes the commitment.
     */
    const confirmar = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/pedidos/${order.id}/confirmacion`, {});

            setAviso(t('orders.show.confirm_done'));

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };

    /**
     * The CANCELLATION: the commitment is closed, with its reason.
     */
    const cancelar = async () => {
        setError(null);
        setAviso(null);

        try {
            await postJson(`/pedidos/${order.id}/cancelacion`, { reason: motivo });

            setAviso(t('orders.show.cancel_done'));

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('orders.index.title'),
            href: '/pedidos',
        },
        {
            title: order.reference_no,
            href: `/pedidos/${order.id}`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('orders.show.title', { reference: order.reference_no })} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-3 text-base" data-testid="order-reference">
                            {order.reference_no}
                            <Badge
                                variant={order.status === 'cancelled' ? 'destructive' : 'secondary'}
                                data-testid="order-status"
                            >
                                {etiquetaEstado()}
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            {t('orders.show.customer')}: {order.customer.name} · {order.business_date}
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="flex flex-col gap-4">
                        {aviso !== null && (
                            <p className="text-sm" data-testid="order-notice">
                                {aviso}
                            </p>
                        )}

                        {error !== null && (
                            <p className="text-destructive text-sm" data-testid="order-error">
                                {error}
                            </p>
                        )}

                        <div className="flex flex-col gap-2">
                            <h2 className="font-medium">{t('orders.show.lines')}</h2>

                            {order.lines.map((linea) => (
                                <div
                                    key={linea.product_id}
                                    className="flex items-center justify-between border-b py-2 last:border-b-0"
                                    data-testid="order-line"
                                >
                                    <div className="flex flex-col">
                                        <span className="font-medium">{linea.name}</span>
                                        <span className="text-muted-foreground text-sm">
                                            {linea.code} · {linea.quantity}
                                        </span>
                                    </div>

                                    <span data-testid="order-line-total">
                                        {formatAmount(linea.line_total, currency)}
                                    </span>
                                </div>
                            ))}
                        </div>

                        <div className="flex flex-col gap-1">
                            <h2 className="font-medium">{t('orders.show.totals')}</h2>
                            <div className="flex justify-between">
                                <span>{t('orders.show.totals')}</span>
                                <span data-testid="order-total">{formatAmount(order.totals.grand_total, currency)}</span>
                            </div>
                        </div>



                        {order.converted_at !== null && (
                            <p className="text-muted-foreground text-sm" data-testid="order-charged">
                                {t('orders.show.converted_at')}: {order.converted_at}
                                {order.sale_reference_no !== null ? ` · ${order.sale_reference_no}` : ''}
                            </p>
                        )}

                        {order.cancelled_at !== null && (
                            <p className="text-muted-foreground text-sm" data-testid="order-cancelled">
                                {t('orders.show.cancelled_at')}: {order.cancelled_at}
                                {order.cancel_reason !== null ? ` · ${order.cancel_reason}` : ''}
                            </p>
                        )}

                        <div className="flex flex-wrap items-end gap-3">
                            {order.can_confirm && (
                                <Button onClick={confirmar} data-testid="order-confirm">
                                    {t('orders.show.confirm')}
                                </Button>
                            )}

                            {order.can_cancel && (
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor="motivo">{t('orders.show.cancel_reason')}</Label>
                                    <div className="flex items-end gap-2">
                                        <Input
                                            id="motivo"
                                            value={motivo}
                                            onChange={(evento) => setMotivo(evento.target.value)}
                                            data-testid="order-cancel-reason"
                                        />
                                        <Button
                                            variant="destructive"
                                            onClick={cancelar}
                                            data-testid="order-cancel"
                                        >
                                            {t('orders.show.cancel')}
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
