import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';

/**
 * A gift card of the listing, as the backend hands it over.
 *
 * `balance` is a DECIMAL STRING: the columns are `numeric(25,4)` and a `float`
 * is not money. And it is the DERIVED balance (the sum of the movements of
 * the card's book), not the cache of the row.
 */
export interface GiftCardRow {
    id: number;
    card_no: string;
    customer_id: number | null;
    /** The holder's name, or `null` when the card is ANONYMOUS. */
    owner_name: string | null;
    balance: string;
    expires_at: string | null;
    status: 'issued' | 'active' | 'cancelled';
}

/**
 * The PROPS of the screen: the cards of the ACTIVE store, and its currency.
 */
export interface GiftCardsProps {
    gift_cards: GiftCardRow[];
    currency: PosCurrency;
}

/**
 * THE GIFT CARDS OF THE STORE: what each one grants, and who it belongs to.
 *
 * This screen exists because the gift cards were only in the TILL's dialog:
 * the passivity they are (the money of the store that is not its own until
 * the card is spent) could not be consulted from the backoffice, and the
 * person who supervises it had no way of seeing it.
 *
 * AND WHAT IT SHOWS:
 *
 *  - the CODE of the card (its credential);
 *  - the BALANCE, and it is the DERIVED one (the sum of the movements of the
 *    card's book), not the cache of the row: a copy that says the truth does
 *    not distinguish one thing from the other;
 *  - the EXPIRY and the STATE (issued, sold, cancelled);
 *  - and the HOLDER: a card can be ANONYMOUS, and an anonymous card does not
 *    name anyone.
 *
 * AND IT IS OF THE ACTIVE STORE: the cards of another store are not shown.
 */
export default function GiftCards({ gift_cards, currency }: GiftCardsProps) {
    const t = useTranslator();

    const etiqueta = (status: GiftCardRow['status']): string => {
        switch (status) {
            case 'issued':
                return t('giftcards.show.status_issued');
            case 'active':
                return t('giftcards.show.status_active');
            default:
                return t('giftcards.show.status_cancelled');
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('giftcards.cards.title'),
            href: '/tarjetas',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('giftcards.cards.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('giftcards.cards.title')}</CardTitle>
                        <CardDescription className="mt-1.5">{t('giftcards.cards.explained')}</CardDescription>
                    </CardHeader>

                    <CardContent>
                        {gift_cards.length === 0 ? (
                            <p className="text-muted-foreground text-sm" data-testid="giftcards-cards-empty">
                                {t('giftcards.cards.empty')}
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">{t('giftcards.show.card_code')}</th>
                                            <th className="px-2 py-2 text-right font-medium">{t('giftcards.show.card_balance')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('giftcards.index.expires_at')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('giftcards.show.card_status')}</th>
                                            <th className="px-2 py-2 text-left font-medium">{t('giftcards.cards.owner')}</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {gift_cards.map((row) => (
                                            <tr key={row.id} className="border-b last:border-0" data-testid={`giftcards-card-${row.card_no}`}>
                                                <td className="px-2 py-2 tabular-nums">{row.card_no}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(row.balance, currency)}
                                                </td>
                                                <td className="px-2 py-2 whitespace-nowrap">
                                                    {row.expires_at ?? t('giftcards.index.no_expiry')}
                                                </td>
                                                <td className="px-2 py-2">{etiqueta(row.status)}</td>
                                                <td className="px-2 py-2">
                                                    {row.owner_name ?? t('giftcards.cards.anonymous')}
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
        </AppLayout>
    );
}
