import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useCallback, useState } from 'react';

/**
 * A CARD of a campaign, as the backend hands it over.
 *
 * The balance is the DERIVED one (the sum of the movements of the card's book)
 * and the paid and the promotion are the sums of their own. Every amount is a
 * DECIMAL STRING: the columns are `numeric(25,4)` and a `float` is not money.
 */
export interface GiftCardCampaignCard {
    id: number;
    card_no: string;
    status: 'issued' | 'active' | 'expired' | 'cancelled';
    value: string;
    balance: string;
    paid_amount: string;
    promotion_amount: string;
    expires_at: string | null;
}

export interface GiftCardCampaignSheet {
    id: number;
    name: string;
    card_count: number;
    granted_amount: string;
    expires_at: string | null;
    promotion_category: { id: number; code: string; name: string };
    cards: number;
    sold: number;
    pending: number;
    money_in: string;
    promotion: string;
    created_at: string | null;
}

export interface GiftCardCampaignPagination {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
}

export interface GiftCardsShowProps {
    campaign: GiftCardCampaignSheet;
    cards: GiftCardCampaignCard[];
    pagination: GiftCardCampaignPagination;
    currency: PosCurrency;
}

/**
 * The SHEET of a campaign: the lot the business declared, and what became of
 * it.
 *
 * AND THE CODES GO ON PAPER: the sheet that is printed and cut is the campaign
 * without its paper. A campaign whose codes cannot be printed is a campaign
 * that does not exist at the till.
 *
 * AND THE SALE OF A CARD IS THE SALE OF THE CARD: it happens at the till and
 * it asks for what the customer pays. The campaign says what the card grants.
 */
export default function GiftCardsShow({ campaign, cards, pagination, currency }: GiftCardsShowProps) {
    const t = useTranslator();
    const { can } = usePermissions();

    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);
    const [codigo, setCodigo] = useState('');
    const [pagado, setPagado] = useState('');

    /**
     * SELLS the card of the campaign: the money comes in and the promotion is
     * charged in the category the campaign declares.
     */
    const vender = useCallback(async () => {
        setBusy(true);
        setError(null);
        setNotice(null);

        try {
            const tarjeta = await postJson<{ card_no: string; balance: string }>(
                `/caja/tarjetas/${encodeURIComponent(codigo)}/vender`,
                { paid_amount: pagado },
            );

            setNotice(t('giftcards.show.sold_notice', { card: tarjeta.card_no, balance: tarjeta.balance }));

            setOpen(false);
            setCodigo('');
            setPagado('');

            router.reload();
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        } finally {
            setBusy(false);
        }
    }, [codigo, pagado, t]);

    /**
     * The PAGE: the server paginates, and the page keeps the filters.
     */
    const goToPage = useCallback(
        (page: number) => {
            router.get(`/campanas/${campaign.id}`, { page: page > 1 ? page : undefined }, { preserveState: true });
        },
        [campaign.id],
    );

    /**
     * The STATE of a card, as the screen says it.
     */
    const etiqueta = (status: GiftCardCampaignCard['status']): string => {
        if (status === 'issued') {
            return t('giftcards.show.status_issued');
        }

        if (status === 'cancelled') {
            return t('giftcards.show.status_cancelled');
        }

        return t('giftcards.show.status_active');
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('giftcards.index.title'),
            href: '/campanas',
        },
        {
            title: campaign.name,
            href: `/campanas/${campaign.id}`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={campaign.name} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader className="flex-row items-start justify-between gap-3">
                        <div>
                            <CardTitle className="text-base">{campaign.name}</CardTitle>
                            <CardDescription className="mt-1.5">
                                {t('giftcards.show.granted')}: {formatAmount(campaign.granted_amount, currency)} ·{' '}
                                {campaign.promotion_category.name}
                            </CardDescription>
                        </div>

                        <div className="flex items-center gap-2">
                            {/*
                              LA HOJA DE CODIGOS: un enlace NORMAL, no el
                              `Link` de Inertia. El papel es una PAGINA QUE NO
                              ES DE INERTIA (es el documento que el navegador
                              imprime), y el `Link` intercepta el clic y la pide
                              como una visita de Inertia: la respuesta no es una
                              pagina de Inertia y la visita se rompe.
                            */}
                            <Button asChild variant="outline">
                                <a
                                    href={`/campanas/${campaign.id}/codigos`}
                                    target="_blank"
                                    rel="noreferrer"
                                    data-testid="giftcards-sheet"
                                >
                                    {t('giftcards.show.sheet')}
                                </a>
                            </Button>

                            {can('gift_card.sell') && (
                                <Button onClick={() => setOpen(true)} data-testid="giftcards-sell-open">
                                    {t('giftcards.show.sell')}
                                </Button>
                            )}
                        </div>
                    </CardHeader>

                    <CardContent className="grid gap-2 text-sm sm:grid-cols-4">
                        <div>
                            <span className="text-muted-foreground">{t('giftcards.index.cards')}: </span>
                            {campaign.cards}
                        </div>
                        <div>
                            <span className="text-muted-foreground">{t('giftcards.index.sold')}: </span>
                            {campaign.sold}
                        </div>
                        <div>
                            <span className="text-muted-foreground">{t('giftcards.index.pending')}: </span>
                            {campaign.pending}
                        </div>
                        <div>
                            <span className="text-muted-foreground">{t('giftcards.index.expires_at')}: </span>
                            {campaign.expires_at ?? t('giftcards.index.no_expiry')}
                        </div>

                        <div>
                            <span className="text-muted-foreground">{t('giftcards.index.money_in')}: </span>
                            <span className="tabular-nums" data-testid="giftcards-money-in">
                                {formatAmount(campaign.money_in, currency)}
                            </span>
                        </div>
                        <div>
                            <span className="text-muted-foreground">{t('giftcards.index.promotion')}: </span>
                            <span className="tabular-nums" data-testid="giftcards-promotion">
                                {formatAmount(campaign.promotion, currency)}
                            </span>
                        </div>
                    </CardContent>
                </Card>

                {notice !== null && (
                    <p className="text-sm" data-testid="giftcards-notice">
                        {notice}
                    </p>
                )}

                {error !== null && (
                    <p className="text-destructive text-sm" data-testid="giftcards-error">
                        {error}
                    </p>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('giftcards.show.cards_title')}</CardTitle>
                    </CardHeader>

                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-2 py-2 text-left font-medium">
                                            {t('giftcards.show.card_code')}
                                        </th>
                                        <th className="px-2 py-2 text-left font-medium">
                                            {t('giftcards.show.card_status')}
                                        </th>
                                        <th className="px-2 py-2 text-right font-medium">
                                            {t('giftcards.show.card_paid')}
                                        </th>
                                        <th className="px-2 py-2 text-right font-medium">
                                            {t('giftcards.show.card_promotion')}
                                        </th>
                                        <th className="px-2 py-2 text-right font-medium">
                                            {t('giftcards.show.card_balance')}
                                        </th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {cards.map((card) => (
                                        <tr
                                            key={card.id}
                                            className="border-b last:border-0"
                                            data-testid={`giftcards-card-${card.card_no}`}
                                        >
                                            <td className="px-2 py-2 font-mono">{card.card_no}</td>
                                            <td className="px-2 py-2">
                                                <Badge
                                                    variant={card.status === 'cancelled' ? 'destructive' : 'secondary'}
                                                >
                                                    {etiqueta(card.status)}
                                                </Badge>
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(card.paid_amount, currency)}
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(card.promotion_amount, currency)}
                                            </td>
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {formatAmount(card.balance, currency)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-end gap-2">
                        <Button
                            variant="outline"
                            disabled={pagination.page <= 1}
                            onClick={() => goToPage(pagination.page - 1)}
                        >
                            {t('common.previous')}
                        </Button>
                        <span className="text-muted-foreground text-sm">
                            {t('common.page')} {pagination.page} of {pagination.last_page}
                        </span>
                        <Button
                            variant="outline"
                            disabled={pagination.page >= pagination.last_page}
                            onClick={() => goToPage(pagination.page + 1)}
                        >
                            {t('common.next')}
                        </Button>
                    </div>
                )}

                {/* THE SALE of a card of the campaign: what the customer pays. */}
                <Dialog open={open} onOpenChange={setOpen}>
                    <DialogContent className="max-w-md">
                        <DialogHeader>
                            <DialogTitle>{t('giftcards.show.sell')}</DialogTitle>
                            <DialogDescription>{t('giftcards.show.sell_explained')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <div className="space-y-1">
                                <Label htmlFor="giftcards-card-no">{t('giftcards.show.card_code')}</Label>
                                <Input
                                    id="giftcards-card-no"
                                    value={codigo}
                                    onChange={(evento) => setCodigo(evento.target.value)}
                                    data-testid="giftcards-sell-code"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="giftcards-paid">{t('giftcards.show.sell_paid')}</Label>
                                <Input
                                    id="giftcards-paid"
                                    value={pagado}
                                    onChange={(evento) => setPagado(evento.target.value)}
                                    inputMode="decimal"
                                    data-testid="giftcards-sell-paid"
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                onClick={vender}
                                disabled={busy || codigo === '' || pagado === ''}
                                data-testid="giftcards-sell-submit"
                            >
                                {t('giftcards.show.sell_confirm')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
