import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/api';
import { useTranslator } from '@/lib/i18n';
import { type PosCurrency, formatAmount } from '@/lib/pos';
import { useCallback, useState } from 'react';

/**
 * A CAMPAIGN of the listing, as the backend hands it over.
 *
 * Every amount is a DECIMAL STRING: the columns are `numeric(25,4)` and a
 * `float` is not money. The follow-up of a campaign is read with SUMS over
 * the book of its cards: how many were sold, how much money came in and how
 * much the promotion cost.
 */
export interface GiftCardCampaignRow {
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

/**
 * An EXPENSE CATEGORY that can carry a promotion: the ones that say in which
 * account it is charged.
 */
export interface PromotionCategory {
    id: number;
    code: string;
    name: string;
    account_code: string;
}

export interface GiftCardsIndexProps {
    campaigns: GiftCardCampaignRow[];
    promotion_categories: PromotionCategory[];
    currency: PosCurrency;
}

/**
 * The CAMPAIGNS of gift cards: the declared batches, and how each one is going.
 *
 * A campaign is a lot DECLARED by the business: how many cards, the balance
 * each one grants, the expiry and the category where its promotion is
 * charged. Declaring it EMITS the cards: one code each, on the sheet that
 * gets printed and cut.
 *
 * AND THE ONLY WRITING of this screen is the DECLARATION: the cards of a
 * campaign are sold at the till, and that is the sale of the gift card, with
 * its own permission.
 */
export default function GiftCardsIndex({ campaigns, promotion_categories, currency }: GiftCardsIndexProps) {
    const t = useTranslator();

    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const [name, setName] = useState('');
    const [cardCount, setCardCount] = useState('100');
    const [granted, setGranted] = useState('');
    const [expires, setExpires] = useState('');
    const [category, setCategory] = useState('');

    /**
     * DECLARES the campaign: the store declares the lot and the campaign
     * issues its cards.
     */
    const declarar = useCallback(async () => {
        setBusy(true);
        setError(null);
        setNotice(null);

        try {
            const campana = await postJson<{ name: string; codes: string[] }>('/campanas', {
                name,
                card_count: Number(cardCount),
                granted_amount: granted,
                expires_at: expires === '' ? null : expires,
                promotion_category_id: Number(category),
            });

            setNotice(t('giftcards.index.declared', { name: campana.name, cards: campana.codes.length }));

            setOpen(false);
            setName('');
            setGranted('');
            setExpires('');
        } catch (fallo) {
            setError(fallo instanceof Error ? fallo.message : String(fallo));
        } finally {
            setBusy(false);
        }
    }, [cardCount, category, expires, granted, name, t]);

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t('giftcards.index.title'),
            href: '/campanas',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('giftcards.index.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <Card>
                    <CardHeader className="flex-row items-start justify-between gap-3">
                        <div>
                            <CardTitle className="text-base">{t('giftcards.index.title')}</CardTitle>
                            <CardDescription className="mt-1.5">{t('giftcards.index.explained')}</CardDescription>
                        </div>

                        <Button onClick={() => setOpen(true)} data-testid="giftcards-declare-open">
                            {t('giftcards.index.declare')}
                        </Button>
                    </CardHeader>

                    {notice !== null && (
                        <CardContent>
                            <p className="text-sm" data-testid="giftcards-notice">
                                {notice}
                            </p>
                        </CardContent>
                    )}

                    {error !== null && (
                        <CardContent>
                            <p className="text-destructive text-sm" data-testid="giftcards-error">
                                {error}
                            </p>
                        </CardContent>
                    )}
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            {campaigns.length === 1
                                ? t('giftcards.index.count_one')
                                : t('giftcards.index.count_many')}
                        </CardTitle>
                    </CardHeader>

                    <CardContent>
                        {campaigns.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('giftcards.index.empty')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-2 py-2 text-left font-medium">
                                                {t('giftcards.index.name')}
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                {t('giftcards.index.sold')}
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                {t('giftcards.index.pending')}
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                {t('giftcards.index.money_in')}
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                {t('giftcards.index.promotion')}
                                            </th>
                                            <th className="px-2 py-2 text-left font-medium">
                                                {t('giftcards.index.expires_at')}
                                            </th>
                                            <th className="px-2 py-2 text-left font-medium">
                                                {t('giftcards.index.category')}
                                            </th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        {campaigns.map((row) => (
                                            <tr
                                                key={row.id}
                                                className="border-b last:border-0"
                                                data-testid={`giftcards-row-${row.id}`}
                                            >
                                                <td className="px-2 py-2">
                                                    <Link
                                                        href={`/campanas/${row.id}`}
                                                        className="underline underline-offset-4"
                                                        data-testid={`giftcards-name-${row.id}`}
                                                    >
                                                        {row.name}
                                                    </Link>
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {row.sold} / {row.cards}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">{row.pending}</td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(row.money_in, currency)}
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatAmount(row.promotion, currency)}
                                                </td>
                                                <td className="px-2 py-2 whitespace-nowrap">
                                                    {row.expires_at ?? t('giftcards.index.no_expiry')}
                                                </td>
                                                <td className="px-2 py-2">{row.promotion_category.name}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* THE DECLARATION: the lot the business declares. */}
                <Dialog open={open} onOpenChange={setOpen}>
                    <DialogContent className="max-w-md">
                        <DialogHeader>
                            <DialogTitle>{t('giftcards.index.declare')}</DialogTitle>
                            <DialogDescription>{t('giftcards.index.declare_explained')}</DialogDescription>
                        </DialogHeader>

                        <div className="space-y-2">
                            <div className="space-y-1">
                                <Label htmlFor="giftcards-name">{t('giftcards.index.form_name')}</Label>
                                <Input
                                    id="giftcards-name"
                                    value={name}
                                    onChange={(evento) => setName(evento.target.value)}
                                    data-testid="giftcards-form-name"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="giftcards-card-count">{t('giftcards.index.form_card_count')}</Label>
                                <Input
                                    id="giftcards-card-count"
                                    value={cardCount}
                                    onChange={(evento) => setCardCount(evento.target.value)}
                                    inputMode="numeric"
                                    data-testid="giftcards-form-card-count"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="giftcards-granted">{t('giftcards.index.form_granted')}</Label>
                                <Input
                                    id="giftcards-granted"
                                    value={granted}
                                    onChange={(evento) => setGranted(evento.target.value)}
                                    inputMode="decimal"
                                    data-testid="giftcards-form-granted"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="giftcards-expires">{t('giftcards.index.form_expires')}</Label>
                                <Input
                                    id="giftcards-expires"
                                    type="date"
                                    value={expires}
                                    onChange={(evento) => setExpires(evento.target.value)}
                                    data-testid="giftcards-form-expires"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="giftcards-category">{t('giftcards.index.form_category')}</Label>
                                <Select value={category} onValueChange={setCategory}>
                                    <SelectTrigger id="giftcards-category" className="w-full">
                                        <SelectValue placeholder={t('giftcards.index.form_category')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {promotion_categories.map((categoria) => (
                                            <SelectItem key={categoria.id} value={String(categoria.id)}>
                                                {categoria.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                onClick={declarar}
                                disabled={busy || name === '' || granted === '' || category === ''}
                                data-testid="giftcards-form-submit"
                            >
                                {t('giftcards.index.form_submit')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
