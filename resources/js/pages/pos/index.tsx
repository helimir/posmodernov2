import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import PosLayout from '@/layouts/pos-layout';
import { getJson, postJson } from '@/lib/api';
import { type CashDayState } from '@/lib/cash-day';
import { type FiscalStatus, fiscalLabel, fiscalVariant } from '@/lib/fiscal';
import { useTranslator } from '@/lib/i18n';
import { usePermissions } from '@/lib/permissions';
import { type PrintQueueStatus, printLabel, printReasonLabel, printVariant } from '@/lib/print';
import {
    type PosCurrency,
    addAmount,
    compareAmounts,
    formatAmount,
    formatPlainAmount,
    keypadAmount,
    multiplyAmount,
    subtractAmount,
} from '@/lib/pos';
import { Head, Link } from '@inertiajs/react';
import { ClipboardList, FileText, Gift, Loader2, Minus, Pause, Plus, ScrollText, Search, Trash2, UserRound, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

/**
 * The shape of the point-of-sale screen, as the backend hands it over.
 *
 * Every amount is a DECIMAL STRING: the columns are `numeric(25,4)` and a
 * `float` is not money.
 */
export interface PosStore {
    id: number;
    name: string;
    code_name: string | null;
    timezone: string;
}

export interface PosProduct {
    id: number;
    code: string;
    name: string;
    type: 'product' | 'service';
    sell_price: string;
    quantity_in_stock: string;
    unit_name: string | null;
}

export interface PosPaymentMethod {
    id: number;
    code: string;
    name: string;
    /**
     * The TYPE of the payment method: `cash`, `card`, `transfer` or `credit`.
     *
     * The type is what says if a payment is a CASH COLLECTION or a DEBT. It
     * is DATA of the row (`payment_methods.type`), not a name: the name is
     * how it is shown, the type is what it means.
     */
    type: string;
}

/**
 * A customer of the till: the one whose credit the sale is charged to.
 */
export interface PosCustomer {
    id: number;
    name: string;
    tax_id: string | null;
    balance: string;
    due: string;
}

/**
 * A HELD ORDER: the cart the customer left half way and the cashier set
 * aside.
 *
 * It is NOT a sale: it reserves no number, consumes no stock and writes no
 * entry. It is a purchase half way, SAVED.
 */
export interface PosHolding {
    id: number;
    reference_no: string | null;
    title: string | null;
    status: string;
    customer_id: number | null;
    customer_name: string | null;
    business_date: string;
    expires_on: string;
    created_at: string;
    items: number;
}

/**
 * A line of a held order, with the price FROZEN when it was set aside and
 * the price of the store right now.
 *
 * The two prices travel together because the cashier has to SEE the
 * difference before charging: charging an old price without saying so is the
 * cashier's problem, and the system has to show it to them.
 */
export interface PosHoldingLine {
    product_id: number;
    code: string;
    name: string;
    type: 'product' | 'service';
    quantity: string;
    unit_price: string;
    discount: string;
    current_unit_price: string | null;
    price_changed: boolean;
}

/**
 * What the server answers when a held order is resumed: the order, its lines
 * and whether any of them changed its price.
 */
export interface PosHoldingResume extends PosHolding {
    customer: PosCustomer | null;
    lines: PosHoldingLine[];
    price_changed: boolean;
}

/**
 * A QUOTATION: the document that is offered to the customer.
 *
 * It is NOT a sale: it reserves no fiscal number, consumes no stock and
 * writes no entry. It is a COMMERCIAL document with its own number, its own
 * series and its own validity date.
 */
export interface PosQuotation {
    id: number;
    reference_no: string;
    number: number;
    status: string;
    customer_id: number | null;
    customer_name: string | null;
    business_date: string;
    issued_at: string;
    valid_until: string;
    created_at: string;
    items: number;
    /**
     * Whether the offer expired: the validity date already passed.
     *
     * An expired quotation can still be charged (the committed price is
     * still the committed one), but the screen has to say so.
     */
    expired: boolean;
}

/**
 * A line of a quotation, with the price that was QUOTED.
 *
 * The price is the COMMITTED one: it is not the price of the store right
 * now, and it is not changed by anything that happens afterwards.
 */
export interface PosQuotationLine {
    product_id: number;
    code: string;
    name: string;
    type: 'product' | 'service';
    quantity: string;
    unit_price: string;
    discount: string;
}

/**
 * A quotation WITH its lines and its total: what the screen loads into the
 * cart.
 */
export interface PosQuotationDetail extends PosQuotation {
    lines: PosQuotationLine[];
    total: string;
    customer: PosCustomer | null;
}

/**
 * A GIFT CARD: the value the store holds and does not own yet.
 *
 * It is a LIABILITY of the store, not cash: the money went into the drawer
 * when the card was sold, and paying with it moves the liability, not the
 * cash.
 */
export interface PosGiftCard {
    id: number;
    card_no: string;
    store_id: number;
    customer_id: number | null;
    /** The money PAID for the card: the emission plus its top-ups. */
    value: string;
    /** The balance LEFT on the card: what it still covers. */
    balance: string;
    expires_at: string | null;
    status: string;
    created_at: string;
}

/**
 * The TYPE of the payment method that is DEBT: a payment with it is not a
 * cash collection, it is what the customer owes.
 */
const CREDIT_TYPE = 'credit';

/**
 * The TYPE of the payment method that is a GIFT CARD: a payment with it does
 * not bring money into the drawer, it extinguishes a liability of the store.
 */
const GIFT_CARD_TYPE = 'gift_card';

export interface PosIndexProps {
    store: PosStore;
    catalog: PosProduct[];
    payment_methods: PosPaymentMethod[];
    document_series_id: number | null;
    control_series_id: number | null;
    business_date: string;
    currency_code: string;
    currency: PosCurrency;
    catalog_page_size: number;
    /**
     * The STATE of the register of the day of the ACTIVE store.
     *
     * It is FINE: `not_opened` (the day that was NEVER opened), `open` (it
     * is open) or `closed` (it is closed). The server says it, because the
     * register is of the store and of the business date, and the till
     * operates where the store is active.
     *
     * AND THE THREE ARE NOT THE SAME THING: a day that was never opened can
     * still be opened, and a day that is closed cannot: reopening it is
     * another operation, with another permission. The notice has to say which
     * one it is, or it promises an action that cannot be done.
     */
    register_state: CashDayState;
    /**
     * Whether the user may OPEN the register of the day.
     *
     * The server says it (`cash_day.open`): the button of the browser is a
     * courtesy, and a link that leads nowhere is a trap.
     */
    can_open_register: boolean;
    /**
     * Whether the user may REOPEN a closed day.
     *
     * The server says it (`cash_day.reopen`): it is ANOTHER permission, and it
     * is not the cashier's. The notice does not offer the action to who
     * cannot do it.
     */
    can_reopen_register: boolean;
    /**
     * Whether the user may SET A CART ASIDE (hold it).
     *
     * The server says it (`pos.holding`): holding is an act of the counter,
     * DISTINCT from charging, and the button of the browser is a courtesy.
     */
    can_hold: boolean;
    /**
     * Whether the user may QUOTE the cart: issue a quotation for the
     * customer.
     *
     * The server says it (`quotation.create`): quoting is an act of the
     * counter, DISTINCT from charging, and the button of the browser is a
     * courtesy.
     */
    can_quote: boolean;
    /**
     * Whether the user may SEE the quotations of the store.
     *
     * The server says it (`quotation.read`).
     */
    can_read_quotations: boolean;
    /**
     * Whether the user may PAY with a gift card.
     *
     * The server says it (`gift_card.use`): paying with a card extinguishes a
     * liability of the store, and it is not the same power as selling one.
     */
    can_use_gift_cards: boolean;
    /**
     * Whether the user may SELL and top up gift cards.
     *
     * The server says it (`gift_card.sell`): both are the same act, putting
     * value into a card.
     */
    can_sell_gift_cards: boolean;
    /**
     * Whether the user may SEE the gift cards of the store.
     *
     * The server says it (`gift_card.read`).
     */
    can_read_gift_cards: boolean;
}

/**
 * The totals of the cart, as the ENGINE calculates them.
 *
 * The browser never adds the tax: it asks the server, and the server asks the
 * tax engine. A second copy of that arithmetic in the browser is a second
 * truth, and the two diverge.
 */
export interface PosBudget {
    subtotal: string;
    tax_total: string;
    discount: string;
    rounding_adjustment: string;
    grand_total: string;
}

/**
 * What the checkout answers once the sale is written.
 *
 * The `fiscal` field is the FISCAL STATUS of the sale: it says whether the
 * fiscal document was issued, failed (with its reason) or was not issued at
 * all. It is the contract of the 1.7 and it does not change.
 *
 * The `print` field is the STATE OF THE TICKET: it says whether the paper
 * went to the queue of the store or not, and why not. The cashier has to
 * see it: the printing is the only proof that the till handed something
 * over, and a ticket that did not go out has to be said before the client
 * walks away.
 */
export interface PosSale {
    sale_id: number;
    invoice_no: string;
    control_number: string | null;
    grand_total: string;
    status: string;
    change: string;
    fiscal: FiscalStatus;
    print: PrintQueueStatus;
    /**
     * The QUOTATION the sale comes from, when it comes from one.
     *
     * It is `null` for a sale of the counter. And it is what the screen
     * says: the price charged is the one of the quotation, and the notice
     * is "at the name of the quotation", not "the price changed".
     */
    quotation: { id: number; reference_no: string } | null;
}

/**
 * The answer of the RETRY of the fiscal issuance.
 */
interface PosFiscalRetry {
    fiscal: FiscalStatus;
}

/**
 * A line of the cart. The cart lives in the CLIENT: there is no table of
 * carts, and there will not be one.
 *
 * The product of a line is the LITTLE the cart needs: its id, its name and
 * its price. A line that comes from a HELD ORDER carries the price that was
 * frozen when the order was set aside, and that price is the one the cart
 * charges.
 */
interface CartProduct {
    id: number;
    code: string;
    name: string;
    type: 'product' | 'service';
    sell_price: string;
}

interface CartLine {
    product: CartProduct;
    quantity: string;
    discount: string;
}

/**
 * The line amount of the cart: price times quantity, minus the discount.
 *
 * It is trivial arithmetic and it carries NO tax: the tax with the rate in
 * force comes from the engine.
 */
function lineAmount(line: CartLine): string {
    return subtractAmount(multiplyAmount(line.product.sell_price, line.quantity), line.discount);
}

/**
 * The screen of the till.
 *
 * The catalog is on the LEFT, the cart on the RIGHT, and the payment panel
 * under the cart. Everything is a touch target: the buttons are big, the
 * keypad is numeric, and the physical keyboard works too.
 *
 * THE TOTAL IS NOT CALCULATED HERE: the screen asks the server for the
 * totals and shows what the tax engine says. While the answer is on its way
 * the screen shows the estimated subtotal, and if the answer fails the screen
 * says so and does NOT allow charging: charging without a total is charging
 * blind.
 */
export default function PosIndex({
    store,
    catalog,
    payment_methods,
    business_date,
    currency,
    register_state,
    can_open_register,
    can_reopen_register,
    can_hold: canHold,
    can_quote: canQuote,
    can_read_quotations: canReadQuotations,
    can_use_gift_cards: canUseGiftCards,
    can_sell_gift_cards: canSellGiftCards,
    can_read_gift_cards: canReadGiftCards,
}: PosIndexProps) {
    const { can } = usePermissions();
    const t = useTranslator();
    const [products, setProducts] = useState<PosProduct[]>(catalog);
    const [query, setQuery] = useState('');
    const [searching, setSearching] = useState(false);
    const [searchError, setSearchError] = useState<string | null>(null);

    const [cart, setCart] = useState<CartLine[]>([]);
    const [budget, setBudget] = useState<PosBudget | null>(null);
    const [budgetError, setBudgetError] = useState<string | null>(null);
    const [budgeting, setBudgeting] = useState(false);

    const [received, setReceived] = useState('');
    const [paymentMethodId, setPaymentMethodId] = useState<string>('');
    const [charging, setCharging] = useState(false);
    const [chargeError, setChargeError] = useState<string | null>(null);
    const [sale, setSale] = useState<PosSale | null>(null);
    const [retryingFiscal, setRetryingFiscal] = useState(false);
    const [fiscalError, setFiscalError] = useState<string | null>(null);

    // EL CLIENTE: el que compra a credito. Vive en la pantalla, no en el
    // servidor: el servidor solo recibe su id en el cobro.
    const [customer, setCustomer] = useState<PosCustomer | null>(null);
    const [customerOpen, setCustomerOpen] = useState(false);
    const [customerQuery, setCustomerQuery] = useState('');
    const [customerResults, setCustomerResults] = useState<PosCustomer[]>([]);
    const [customerSearching, setCustomerSearching] = useState(false);
    const [customerError, setCustomerError] = useState<string | null>(null);

    /**
     * EL PEDIDO EN ESPERA: el carrito que el cliente deja a medias.
     *
     * Y NO ES UNA VENTA: no reserva numero, no consume stock y no mueve la
     * caja. Es el carrito guardado con su cliente, y el precio de cada linea
     * CONGELADO en el momento de apartarlo.
     */
    const [holdings, setHoldings] = useState<PosHolding[]>([]);
    const [holdingsOpen, setHoldingsOpen] = useState(false);
    const [holdingsLoading, setHoldingsLoading] = useState(false);
    const [holdingsError, setHoldingsError] = useState<string | null>(null);
    const [holdOpen, setHoldOpen] = useState(false);
    const [holdNote, setHoldNote] = useState('');
    const [holdingBusy, setHoldingBusy] = useState(false);
    const [holdingNotice, setHoldingNotice] = useState<string | null>(null);
    /**
     * El pedido en espera que se ha RECUPERADO: el que avisa del precio.
     *
     * Y SE QUEDA HASTA QUE SE COBRA: el cajero tiene que ver el aviso del
     * precio antes de cobrar, no un aviso que se va solo.
     */
    const [resumed, setResumed] = useState<PosHoldingResume | null>(null);
    /**
     * El pedido en espera de donde viene el carrito.
     *
     * Y VIAJA CON EL COBRO: cuando la venta se cobra, el pedido se cierra. Sin
     * este dato, el pedido se quedaria abierto y se podria cobrar dos veces.
     */
    const [holdingId, setHoldingId] = useState<number | null>(null);

    /**
     * LA COTIZACION: el documento que se le ofrece al cliente.
     *
     * Y NO ES UN PEDIDO EN ESPERA: el pedido en espera es el CARRITO del
     * cajero (sin numero y con cliente opcional), y la cotizacion es un
     * DOCUMENTO para el cliente (con numero, con cliente y con fecha de
     * validez). Son dos cosas, y por eso dos caminos distintos al cobro.
     *
     * Y SUS PRECIOS SON UN COMPROMISO: cuando el carrito viene de una
     * cotizacion, el precio de cada linea es el COTIZADO, y la pantalla lo
     * dice. No dice "el precio cambio", porque aqui el precio no cambia: es
     * el comprometido.
     */
    const [quotations, setQuotations] = useState<PosQuotation[]>([]);
    const [quotationsOpen, setQuotationsOpen] = useState(false);
    const [quotationsLoading, setQuotationsLoading] = useState(false);
    const [quotationsError, setQuotationsError] = useState<string | null>(null);
    const [quoteOpen, setQuoteOpen] = useState(false);
    const [quoteValidUntil, setQuoteValidUntil] = useState(business_date);
    const [quotationBusy, setQuotationBusy] = useState(false);
    const [quotationNotice, setQuotationNotice] = useState<string | null>(null);
    /**
     * La cotizacion de la que viene el carrito.
     *
     * Y VIAJA CON EL COBRO: cuando la venta se cobra, la cotizacion se
     * cierra. Sin este dato, la oferta se quedaria abierta y se podria cobrar
     * dos veces.
     */
    const [quotationId, setQuotationId] = useState<number | null>(null);
    /**
     * The quotation loaded into the cart, with its number and its expiry.
     */
    const [loadedQuotation, setLoadedQuotation] = useState<PosQuotation | null>(null);

    /**
     * THE GIFT CARDS: the value the store holds and does not own yet.
     *
     * And they are their OWN book: the balance of a card is not the credit of
     * its holder.
     */
    const [giftCards, setGiftCards] = useState<PosGiftCard[]>([]);
    const [giftCardsOpen, setGiftCardsOpen] = useState(false);
    const [giftCardsLoading, setGiftCardsLoading] = useState(false);
    const [giftCardsError, setGiftCardsError] = useState<string | null>(null);
    const [giftCardBusy, setGiftCardBusy] = useState(false);
    const [giftCardNotice, setGiftCardNotice] = useState<string | null>(null);
    /**
     * The card being SOLD: the price the customer pays and the value the card
     * is granted. The difference between the two is the PROMOTION, and it is
     * a marketing expense of the store.
     */
    const [giftCardSellOpen, setGiftCardSellOpen] = useState(false);
    const [giftCardPaid, setGiftCardPaid] = useState('');
    const [giftCardGranted, setGiftCardGranted] = useState('');
    const [giftCardExpiry, setGiftCardExpiry] = useState('');
    /**
     * The card being TOPPED UP, and the amount to add.
     */
    const [giftCardTopUpNo, setGiftCardTopUpNo] = useState<string | null>(null);
    const [giftCardTopUpAmount, setGiftCardTopUpAmount] = useState('');
    /**
     * The card being CANCELLED, and the reason of the cancellation.
     */
    const [giftCardCancelNo, setGiftCardCancelNo] = useState<string | null>(null);
    const [giftCardCancelReason, setGiftCardCancelReason] = useState('');
    /**
     * The NUMBER of the card that pays: it is the card's credential, and
     * without it there is nothing to charge.
     */
    const [giftCardNumber, setGiftCardNumber] = useState('');
    /**
     * The AMOUNT that the card covers: what it pays of the sale.
     *
     * And it is a TEXT, not the keypad: the keypad counts money, and a card
     * is not money (it is a liability of the store that moves).
     */
    const [giftCardAmount, setGiftCardAmount] = useState('');

    const firstSearch = useRef(true);

    /**
     * The lines of the cart, as the server expects them.
     */
    const lines = useMemo(
        () =>
            cart.map((line) => ({
                product_id: line.product.id,
                quantity: line.quantity,
                unit_price: line.product.sell_price,
                discount: line.discount,
            })),
        [cart],
    );

    /**
     * The ESTIMATED subtotal: the sum of the line amounts, without tax.
     *
     * It is what the screen shows while the engine has not answered yet.
     */
    const estimatedSubtotal = useMemo(() => cart.reduce((total, line) => addAmount(total, lineAmount(line)), '0.0000'), [cart]);

    /**
     * The SEARCH: the catalog is replaced by what the server finds.
     */
    useEffect(() => {
        if (firstSearch.current) {
            firstSearch.current = false;

            return;
        }

        let cancelled = false;

        const timer = setTimeout(async () => {
            setSearching(true);
            setSearchError(null);

            try {
                const data = await getJson<{ products?: PosProduct[] }>(`/caja/productos?q=${encodeURIComponent(query)}`);

                if (!cancelled) {
                    setProducts(data.products ?? []);
                }
            } catch (error) {
                if (!cancelled) {
                    setSearchError((error as Error).message);
                }
            } finally {
                if (!cancelled) {
                    setSearching(false);
                }
            }
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [query]);

    /**
     * The CUSTOMER SEARCH: the selector asks the server who has a sheet in
     * this store, and the server answers with their derived balance.
     *
     * It is the SAME search of the customers screen, against the API of the
     * till: by NAME (as a prefix) or by DOCUMENT (exact). With an empty term
     * it brings the first page of the customers of the store, so the selector
     * opens with something to read.
     */
    useEffect(() => {
        if (!customerOpen) {
            return;
        }

        let cancelled = false;

        const timer = setTimeout(async () => {
            setCustomerSearching(true);
            setCustomerError(null);

            try {
                const data = await getJson<{ customers?: PosCustomer[] }>(
                    `/api/caja/clientes?q=${encodeURIComponent(customerQuery)}`,
                );

                if (!cancelled) {
                    setCustomerResults(data.customers ?? []);
                }
            } catch (error) {
                if (!cancelled) {
                    setCustomerError((error as Error).message);
                }
            } finally {
                if (!cancelled) {
                    setCustomerSearching(false);
                }
            }
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [customerQuery, customerOpen]);

    /**
     * The TOTALS: the server asks the tax engine and answers.
     *
     * The request is DEBOUNCED: the cashier adds products one after another,
     * and the engine does not have to answer every keystroke.
     */
    useEffect(() => {
        if (cart.length === 0) {
            setBudget(null);
            setBudgetError(null);

            return;
        }

        let cancelled = false;

        const timer = setTimeout(async () => {
            setBudgeting(true);

            try {
                const totals = await postJson<PosBudget>('/caja/presupuesto', { lines });

                if (!cancelled) {
                    setBudget(totals);
                    setBudgetError(null);
                }
            } catch (error) {
                if (!cancelled) {
                    setBudget(null);
                    setBudgetError((error as Error).message);
                }
            } finally {
                if (!cancelled) {
                    setBudgeting(false);
                }
            }
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [lines, cart.length]);

    /**
     * Adds a product to the cart, or adds one more unit of it.
     */
    const addToCart = useCallback((product: PosProduct) => {
        setCart((current) => {
            const existing = current.find((line) => line.product.id === product.id);

            if (existing) {
                return current.map((line) => (line.product.id === product.id ? { ...line, quantity: addAmount(line.quantity, '1') } : line));
            }

            return [...current, { product, quantity: '1', discount: '0.0000' }];
        });

        setChargeError(null);
    }, []);

    /**
     * Changes the quantity of a line. A quantity that is not a number is
     * ignored: the line keeps the quantity it had.
     */
    const changeQuantity = useCallback((productId: number, value: string) => {
        setCart((current) => current.map((line) => (line.product.id === productId ? { ...line, quantity: value } : line)));
    }, []);

    /**
     * Changes the discount of a line.
     */
    const changeDiscount = useCallback((productId: number, value: string) => {
        setCart((current) => current.map((line) => (line.product.id === productId ? { ...line, discount: value } : line)));
    }, []);

    /**
     * Removes a line from the cart.
     */
    const removeLine = useCallback((productId: number) => {
        setCart((current) => current.filter((line) => line.product.id !== productId));
    }, []);

    /**
     * Empties the cart.
     *
     * The CUSTOMER goes with it: el cliente pertenece a la venta, y la
     * siguiente venta es de otro cliente.
     */
    const clearCart = useCallback(() => {
        setCart([]);
        setReceived('');
        setChargeError(null);
        setCustomer(null);
        // El PEDIDO EN ESPERA del carrito deja de estar delante del cajero:
        // si el carrito se vacia, el pedido vuelve a la lista (sigue vivo:
        // recuperar NO borra el pedido).
        setHoldingId(null);
        setResumed(null);
        setHoldingNotice(null);
        // Y LA COTIZACION del carrito deja de estar delante del cajero: si el
        // carrito se vacia, la oferta vuelve a la lista (sigue viva: una
        // cotizacion no se borra por vaciar el carrito).
        setQuotationId(null);
        setLoadedQuotation(null);
        setQuotationNotice(null);
    }, []);

    /**
     * LOS PEDIDOS EN ESPERA de la tienda: los que se pueden recuperar.
     *
     * Y SOLO LOS DE LA TIENDA ACTIVA: el servidor los filtra, y un pedido de
     * otra tienda no sale ni aunque se sepa su numero.
     */
    const loadHoldings = useCallback(async () => {
        setHoldingsLoading(true);
        setHoldingsError(null);

        try {
            const data = await getJson<{ holdings?: PosHolding[] }>('/caja/apartados');

            setHoldings(data.holdings ?? []);
        } catch (error) {
            setHoldingsError((error as Error).message);
        } finally {
            setHoldingsLoading(false);
        }
    }, []);

    /**
     * Abre la lista de los pedidos en espera.
     */
    const openHoldings = useCallback(() => {
        setHoldingsOpen(true);
        setHoldingsError(null);

        void loadHoldings();
    }, [loadHoldings]);

    /**
     * APARTA el carrito: lo guarda con su cliente y con el precio de ahora.
     *
     * Y NO ES VENDER: no hay venta, ni documento, ni stock que se mueva, ni
     * caja que se toque. El carrito se queda guardado y el mostrador sigue
     * libre para el siguiente cliente.
     */
    const holdTheCart = useCallback(async () => {
        if (cart.length === 0) {
            return;
        }

        setHoldingBusy(true);
        setHoldingsError(null);

        try {
            const pedido: Record<string, unknown> = {
                customer_id: customer?.id ?? null,
                title: holdNote.trim() === '' ? null : holdNote.trim(),
                lines,
            };

            // Si el carrito viene de un pedido RECUPERADO, ese pedido es el que
            // se vuelve a apartar: una compra a medias tiene UN pedido, no dos.
            if (holdingId !== null) {
                pedido.holding_id = holdingId;
            }

            const respuesta = await postJson<PosHolding>('/caja/apartados', pedido);

            clearCart();

            setHoldingNotice(t('pos.holding.held_notice', { reference: respuesta.reference_no ?? '' }));
            setHoldOpen(false);
            setHoldNote('');

            await loadHoldings();
        } catch (error) {
            setHoldingsError((error as Error).message);
        } finally {
            setHoldingBusy(false);
        }
    }, [cart.length, clearCart, customer, holdNote, holdingId, lines, loadHoldings, t]);

    /**
     * RECUPERA un pedido en espera: carga el carrito en la caja.
     *
     * Y EL CARRITO TRAE EL PRECIO CONGELADO: la linea del carrito lleva el
     * precio del momento de apartar, y ese es el que se cobra. Y si el precio
     * de la tienda es otro, la pantalla lo AVISA antes de cobrar.
     */
    const resumeHolding = useCallback(
        async (id: number) => {
            setHoldingBusy(true);
            setHoldingsError(null);

            try {
                const respuesta = await postJson<PosHoldingResume>(`/caja/apartados/${id}/recuperar`, {});

                setCart(
                    respuesta.lines.map((linea) => ({
                        product: {
                            id: linea.product_id,
                            code: linea.code,
                            name: linea.name,
                            type: linea.type,
                            // El PRECIO CONGELADO: el del momento de apartar.
                            sell_price: linea.unit_price,
                        },
                        quantity: linea.quantity,
                        discount: linea.discount,
                    })),
                );

                setCustomer(respuesta.customer);
                setHoldingId(respuesta.id);
                setResumed(respuesta);
                setHoldingsOpen(false);
                setHoldingNotice(t('pos.holding.resumed_notice', { reference: respuesta.reference_no ?? '' }));
            } catch (error) {
                setHoldingsError((error as Error).message);
            } finally {
                setHoldingBusy(false);
            }
        },
        [t],
    );

    /**
     * DESCARTA un pedido en espera: el cliente se lo lleva sin comprar.
     */
    const discardHolding = useCallback(
        async (id: number) => {
            if (!window.confirm(t('pos.holding.discard_confirm'))) {
                return;
            }

            setHoldingBusy(true);
            setHoldingsError(null);

            try {
                const respuesta = await postJson<PosHolding>(`/caja/apartados/${id}/descartar`, {});

                setHoldingNotice(t('pos.holding.discarded_notice', { reference: respuesta.reference_no ?? '' }));

                await loadHoldings();
            } catch (error) {
                setHoldingsError((error as Error).message);
            } finally {
                setHoldingBusy(false);
            }
        },
        [loadHoldings, t],
    );

    /**
     * LAS COTIZACIONES de la tienda: las que todavia no son ventas.
     *
     * Y SOLO LAS DE LA TIENDA ACTIVA: el servidor las filtra, y una oferta de
     * otra tienda no sale ni aunque se sepa su numero.
     */
    const loadQuotations = useCallback(async () => {
        setQuotationsLoading(true);
        setQuotationsError(null);

        try {
            const data = await getJson<{ quotations?: PosQuotation[] }>('/caja/cotizaciones');

            setQuotations(data.quotations ?? []);
        } catch (error) {
            setQuotationsError((error as Error).message);
        } finally {
            setQuotationsLoading(false);
        }
    }, []);

    /**
     * Abre la lista de las cotizaciones.
     */
    const openQuotations = useCallback(() => {
        setQuotationsOpen(true);
        setQuotationsError(null);

        void loadQuotations();
    }, [loadQuotations]);

    /**
     * COTIZA el carrito: la oferta, con su numero y su fecha de validez.
     *
     * Y NO ES VENDER: no hay venta, ni documento fiscal, ni stock que se
     * mueva, ni caja que se toque. El carrito se queda guardado como una
     * oferta, y el mostrador sigue libre para el siguiente cliente.
     */
    const quoteTheCart = useCallback(async () => {
        if (cart.length === 0) {
            setQuotationsError(t('pos.quotation.needs_cart'));

            return;
        }

        if (customer === null) {
            setQuotationsError(t('pos.quotation.needs_customer'));

            return;
        }

        setQuotationBusy(true);
        setQuotationsError(null);

        try {
            const respuesta = await postJson<PosQuotation>('/caja/cotizaciones', {
                customer_id: customer.id,
                valid_until: quoteValidUntil,
                lines,
            });

            clearCart();

            setQuotationNotice(t('pos.quotation.issued_notice', { reference: respuesta.reference_no, date: respuesta.valid_until }));
            setQuoteOpen(false);

            await loadQuotations();
        } catch (error) {
            setQuotationsError((error as Error).message);
        } finally {
            setQuotationBusy(false);
        }
    }, [cart.length, clearCart, customer, loadQuotations, lines, quoteValidUntil, t]);

    /**
     * CARGA una cotizacion en el carrito: sus lineas, con su precio
     * COMPROMETIDO.
     *
     * Y EL PRECIO NO ES EL DE CATALOGO: el de la cotizacion es el que se
     * cobra, y por eso la pantalla lo dice. No dice "el precio cambio",
     * porque aqui el precio no cambia: es el comprometido.
     */
    const loadQuotation = useCallback(
        async (id: number) => {
            setQuotationBusy(true);
            setQuotationsError(null);

            try {
                const respuesta = await getJson<PosQuotationDetail>(`/caja/cotizaciones/${id}`);

                setCart(
                    respuesta.lines.map((linea) => ({
                        product: {
                            id: linea.product_id,
                            code: linea.code,
                            name: linea.name,
                            type: linea.type,
                            // El PRECIO COTIZADO: el comprometido.
                            sell_price: linea.unit_price,
                        },
                        quantity: linea.quantity,
                        discount: linea.discount,
                    })),
                );

                setQuotationId(respuesta.id);
                setLoadedQuotation(respuesta);
                setCustomer(respuesta.customer);
                setQuotationsOpen(false);
                setQuotationNotice(t('pos.quotation.prices_notice', { reference: respuesta.reference_no }));
            } catch (error) {
                setQuotationsError((error as Error).message);
            } finally {
                setQuotationBusy(false);
            }
        },
        [t],
    );

    /**
     * THE GIFT CARDS of the store: the ones of the ACTIVE store, with their
     * derived balance.
     */
    const loadGiftCards = useCallback(async () => {
        setGiftCardsLoading(true);
        setGiftCardsError(null);

        try {
            const data = await getJson<{ gift_cards?: PosGiftCard[] }>('/caja/tarjetas');

            setGiftCards(data.gift_cards ?? []);
        } catch (error) {
            setGiftCardsError((error as Error).message);
        } finally {
            setGiftCardsLoading(false);
        }
    }, []);

    /**
     * Opens the list of the gift cards.
     */
    const openGiftCards = useCallback(() => {
        setGiftCardsOpen(true);
        setGiftCardsError(null);

        void loadGiftCards();
    }, [loadGiftCards]);

    /**
     * SELLS a gift card: the customer pays the price and the card is granted
     * the value.
     *
     * And the money goes into the drawer: selling a card is a sale.
     */
    const sellGiftCard = useCallback(async () => {
        setGiftCardBusy(true);
        setGiftCardsError(null);

        try {
            const respuesta = await postJson<PosGiftCard>('/caja/tarjetas', {
                paid_amount: giftCardPaid,
                granted_amount: giftCardGranted === '' ? giftCardPaid : giftCardGranted,
                expires_at: giftCardExpiry === '' ? null : giftCardExpiry,
            });

            setGiftCardNotice(t('pos.gift_card.sold_notice', { card: respuesta.card_no, balance: respuesta.balance }));
            setGiftCardSellOpen(false);
            setGiftCardPaid('');
            setGiftCardGranted('');

            await loadGiftCards();
        } catch (error) {
            setGiftCardsError((error as Error).message);
        } finally {
            setGiftCardBusy(false);
        }
    }, [giftCardExpiry, giftCardGranted, giftCardPaid, loadGiftCards, t]);

    /**
     * TAGS UP a gift card: more value for the same card.
     */
    const topUpGiftCard = useCallback(async () => {
        if (giftCardTopUpNo === null) {
            return;
        }

        setGiftCardBusy(true);
        setGiftCardsError(null);

        try {
            const respuesta = await postJson<PosGiftCard>(`/caja/tarjetas/${encodeURIComponent(giftCardTopUpNo)}/recargar`, {
                paid_amount: giftCardTopUpAmount,
                granted_amount: giftCardTopUpAmount,
            });

            setGiftCardNotice(t('pos.gift_card.topped_notice', { card: respuesta.card_no, balance: respuesta.balance }));
            setGiftCardTopUpNo(null);
            setGiftCardTopUpAmount('');

            await loadGiftCards();
        } catch (error) {
            setGiftCardsError((error as Error).message);
        } finally {
            setGiftCardBusy(false);
        }
    }, [giftCardTopUpAmount, giftCardTopUpNo, loadGiftCards, t]);

    /**
     * CANCELS a gift card: it is not deleted, and the destination of its
     * balance is written.
     */
    const cancelGiftCard = useCallback(async () => {
        if (giftCardCancelNo === null) {
            return;
        }

        setGiftCardBusy(true);
        setGiftCardsError(null);

        try {
            const respuesta = await postJson<PosGiftCard>(`/caja/tarjetas/${encodeURIComponent(giftCardCancelNo)}/cancelar`, {
                reason: giftCardCancelReason,
            });

            setGiftCardNotice(t('pos.gift_card.cancelled_notice', { card: respuesta.card_no }));
            setGiftCardCancelNo(null);
            setGiftCardCancelReason('');

            await loadGiftCards();
        } catch (error) {
            setGiftCardsError((error as Error).message);
        } finally {
            setGiftCardBusy(false);
        }
    }, [giftCardCancelNo, giftCardCancelReason, loadGiftCards, t]);

    /**
     * The digits of the keypad: the amount the customer hands over.
     */
    const receivedAmount = useMemo(() => keypadAmount(received, currency), [received, currency]);
    /**
     * The CREDIT MODE: the chosen payment method is of type `credit`.
     *
     * A payment with a method of that type is not a cash collection: it is
     * DEBT. So there is no money to count: the whole total goes on the
     * account of the customer, and the button says so.
     */
    const creditMode = useMemo(
        () => payment_methods.find((method) => String(method.id) === paymentMethodId)?.type === CREDIT_TYPE,
        [payment_methods, paymentMethodId],
    );
    /**
     * The GIFT CARD MODE: the chosen payment method is of type `gift_card`.
     *
     * And a gift card is not cash either: the money of the card went into
     * the drawer when the card was SOLD, so paying with it moves a liability
     * of the store and leaves the drawer alone. And a card does not give
     * change: what it covers is what it covers.
     */
    const giftCardMode = useMemo(
        () => payment_methods.find((method) => String(method.id) === paymentMethodId)?.type === GIFT_CARD_TYPE,
        [payment_methods, paymentMethodId],
    );

    /**
     * The AMOUNT that is charged: the total when it is credit, and what the
     * customer hands over when it is not.
     *
     * And a GIFT CARD covers what it covers: the amount is what the cashier
     * types, and the server says no if it is more than what is left to charge
     * (a card does not give change).
     */
    const chargedAmount = useMemo(() => {
        if (creditMode) {
            return budget?.grand_total ?? '0.0000';
        }

        if (giftCardMode) {
            return giftCardAmount === '' ? '0.0000' : giftCardAmount;
        }

        return receivedAmount;
    }, [budget, creditMode, giftCardAmount, giftCardMode, receivedAmount]);

    /**
     * The CHANGE: what is left after paying the total.
     *
     * And a GIFT CARD GIVES NO CHANGE: the change of a card would be cash of
     * the drawer, and the money of the card is already in it.
     */
    const change = useMemo(() => {
        if (!budget || giftCardMode) {
            return '0.0000';
        }

        return subtractAmount(receivedAmount, budget.grand_total);
    }, [giftCardMode, receivedAmount, budget]);

    /**
     * The physical keyboard: the same keys as the on-screen keypad.
     *
     * In CREDIT MODE the keypad is off: there is no money to count, the
     * whole total goes to the account of the customer. And in GIFT CARD MODE
     * it is off too: the card is not money, and the amount it covers is
     * written in its own field.
     */
    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            const target = event.target;

            if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) {
                return;
            }

            if (creditMode || giftCardMode) {
                return;
            }

            if (/^[0-9]$/.test(event.key)) {
                setReceived((current) => (current + event.key).slice(0, 12));

                return;
            }

            if (event.key === 'Backspace') {
                setReceived((current) => current.slice(0, -1));

                return;
            }

            if (event.key === 'Escape') {
                setReceived('');
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [creditMode, giftCardMode]);

    /**
     * The PAYMENT METHOD changes.
     *
     * In CREDIT MODE there is no money to count, so the keypad starts from
     * zero: the digits that were typed for another method are not money. And
     * in GIFT CARD MODE the card starts from zero too: the number of the card
     * and the amount it covers are its own, and the digits of another method
     * are not the card.
     */
    const changePaymentMethod = useCallback(
        (methodId: string) => {
            setPaymentMethodId(methodId);

            const tipo = payment_methods.find((method) => String(method.id) === methodId)?.type;

            if (tipo === CREDIT_TYPE) {
                setReceived('');
            }

            if (tipo === GIFT_CARD_TYPE) {
                setReceived('');
                setGiftCardNumber('');
                setGiftCardAmount('');
            }
        },
        [payment_methods],
    );

    /**
     * Charges the cart: the server writes the sale and answers with the
     * document number, the control number, the total and the change.
     *
     * The CUSTOMER travels with the sale when there is one: es el destino de
     * la deuda cuando el pago es a credito.
     */
    const charge = useCallback(async () => {
        if (!budget || cart.length === 0) {
            setChargeError(t('pos.charge.no_total'));

            return;
        }

        if (paymentMethodId === '') {
            setChargeError(t('pos.charge.no_method'));

            return;
        }

        // UNA TARJETA DE REGALO SIN NUMERO no se cobra: el numero de la
        // tarjeta es su credencial, y sin el no hay nada que cobrar.
        if (giftCardMode && giftCardNumber.trim() === '') {
            setChargeError(t('pos.payment.gift_card_missing'));

            return;
        }

        setCharging(true);
        setChargeError(null);

        try {
            // El PEDIDO EN ESPERA viaja con la venta cuando la venta viene de
            // un carrito recuperado: al cobrarse, el pedido se cierra. Sin
            // este dato, el pedido se quedaria abierto y se podria cobrar dos
            // veces.
            const pedido: Record<string, unknown> = {
                customer_id: customer?.id ?? null,
                lines,
                payments: [
                    {
                        payment_method_id: Number(paymentMethodId),
                        amount: chargedAmount,
                    },
                ],
            };

            // Y EL NUMERO DE LA TARJETA, en el pago que la usa.
            if (giftCardMode) {
                const pago = pedido.payments as Array<Record<string, unknown>>;

                pago[0].gift_card_no = giftCardNumber.trim();
            }

            if (holdingId !== null) {
                pedido.holding_id = holdingId;
            }

            // Y LA COTIZACION: cuando el carrito viene de una oferta, la venta
            // sale de ella, con su precio comprometido. El servidor toma las
            // lineas de la cotizacion (no las del navegador) y cierra la
            // oferta con la venta.
            if (quotationId !== null) {
                pedido.quotation_id = quotationId;
            }

            const result = await postJson<PosSale>('/caja/cobrar', pedido);

            setSale(result);
        } catch (error) {
            setChargeError((error as Error).message);
        } finally {
            setCharging(false);
        }
    }, [
        budget,
        cart.length,
        chargedAmount,
        customer,
        giftCardMode,
        giftCardNumber,
        holdingId,
        lines,
        paymentMethodId,
        quotationId,
        t,
    ]);

    /**
     * The RETRY of the fiscal issuance, right there in the till.
     *
     * The cashier sees the failure without leaving the till: the retry
     * REUSES the reservation and does not burn numbers, and a retry that
     * fails leaves the sale alone.
     */
    const retryFiscalIssuance = useCallback(async () => {
        if (sale === null) {
            return;
        }

        setRetryingFiscal(true);
        setFiscalError(null);

        try {
            const resultado = await postJson<PosFiscalRetry>(`/ventas/${sale.sale_id}/emision`, {});

            setSale({ ...sale, fiscal: resultado.fiscal });
        } catch (error) {
            setFiscalError((error as Error).message);
        } finally {
            setRetryingFiscal(false);
        }
    }, [sale]);

    /**
     * Closes the summary and empties the cart: the next customer starts from
     * an empty till.
     */
    const closeSummary = useCallback(() => {
        setSale(null);
        setFiscalError(null);
        clearCart();
    }, [clearCart]);

    const canCharge = budget !== null && budgetError === null && cart.length > 0 && !charging;
    const shortPayment = !creditMode && budget !== null && compareAmounts(receivedAmount, budget.grand_total) < 0;

    return (
        <PosLayout storeName={store.name} businessDate={business_date}>
            <Head title={t('pos.title')} />

            <div className="grid min-h-0 flex-1 grid-cols-1 overflow-hidden lg:grid-cols-12">
                {/* THE CATALOG: on the left, the products of the store. */}
                <section className="flex min-h-0 flex-col border-b lg:col-span-7 lg:border-r lg:border-b-0">
                    <div className="shrink-0 p-3">
                        <div className="relative">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <Input
                                data-testid="pos-search"
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder={t('pos.search_placeholder')}
                                autoComplete="off"
                                autoFocus
                                className="h-11 pl-9 text-base"
                            />
                        </div>

                        {searchError !== null && <p className="text-destructive mt-2 text-sm">{searchError}</p>}
                    </div>

                    <div className="min-h-0 flex-1 overflow-y-auto px-3 pb-3">
                        {products.length === 0 ? (
                            <p className="text-muted-foreground py-10 text-center text-sm">
                                {searching ? t('common.searching') : t('pos.no_products')}
                            </p>
                        ) : (
                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                                {products.map((product) => (
                                    <button
                                        key={product.id}
                                        type="button"
                                        // EL IDENTIFICADOR del producto: lo
                                        // que el E2E usa para añadirlo al
                                        // carrito. El CODIGO es dato (no
                                        // copy), y el copy de la pantalla
                                        // esta en el catalogo: un selector
                                        // por texto se rompe con el idioma.
                                        data-testid={`pos-product-${product.code}`}
                                        onClick={() => addToCart(product)}
                                        className="bg-card hover:border-primary hover:bg-accent flex min-h-28 flex-col justify-between gap-2 rounded-lg border p-3 text-left transition-colors"
                                    >
                                        <span className="line-clamp-2 font-medium">{product.name}</span>

                                        <span className="text-muted-foreground text-xs">{product.code}</span>

                                        <span className="flex items-end justify-between gap-2">
                                            <span className="text-lg font-semibold tabular-nums">{formatAmount(product.sell_price, currency)}</span>

                                            <span className="text-muted-foreground text-xs tabular-nums">
                                                {product.type === 'service'
                                                    ? t('pos.service')
                                                    : t('pos.in_stock', { amount: formatPlainAmount(product.quantity_in_stock, currency) })}
                                            </span>
                                        </span>
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                </section>

                {/* THE CART: on the right, the lines and the payment. */}
                <section className="flex min-h-0 flex-col lg:col-span-5">
                    <div data-testid="pos-cart" className="flex min-h-0 flex-1 flex-col overflow-y-auto">
                        <div className="flex items-center justify-between gap-2 px-3 pt-3">
                            <div className="flex items-center gap-2">
                                <h2 className="font-semibold">{t('pos.cart.title')}</h2>

                                {/*
                                  EL PEDIDO EN ESPERA: dos botones del
                                  mostrador. APARTAR guarda el carrito con el
                                  precio de ahora, y PEDIDOS EN ESPERA abre los
                                  que hay guardados.

                                  Y LOS DOS SOLO SALEN si el usuario puede
                                  apartar: el permiso lo dice el servidor, y
                                  un boton que devuelve un 403 es una trampa.
                                */}
                                {canHold && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setHoldOpen(true)}
                                        disabled={cart.length === 0}
                                        data-testid="pos-hold"
                                    >
                                        <Pause />
                                        {t('pos.holding.hold_button')}
                                    </Button>
                                )}

                                {/*
                                  LA COTIZACION: el documento que se le ofrece
                                  al cliente. Sale SOLO si el usuario puede
                                  cotizar: el permiso lo dice el servidor, y un
                                  boton que devuelve un 403 es una trampa.
                                */}
                                {canQuote && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setQuoteOpen(true)}
                                        disabled={cart.length === 0}
                                        data-testid="pos-quote"
                                    >
                                        <FileText />
                                        {t('pos.quotation.quote_button')}
                                    </Button>
                                )}
                            </div>

                            <div className="flex items-center gap-1">
                                {canHold && (
                                    <Button variant="outline" size="sm" onClick={openHoldings} data-testid="pos-holdings-open">
                                        <ClipboardList />
                                        {t('pos.holding.button')}
                                    </Button>
                                )}

                                {canReadQuotations && (
                                    <Button variant="outline" size="sm" onClick={openQuotations} data-testid="pos-quotations-open">
                                        <ScrollText />
                                        {t('pos.quotation.button')}
                                    </Button>
                                )}

                                {/*
                                  LAS TARJETAS DE REGALO: el valor que la
                                  tienda tiene en la gaveta y que no es suyo
                                  hasta que la tarjeta se gaste. El boton sale
                                  si el usuario puede venderlas o verlas: el
                                  permiso lo dice el servidor.
                                */}
                                {(canSellGiftCards || canReadGiftCards) && (
                                    <Button variant="outline" size="sm" onClick={openGiftCards} data-testid="pos-gift-cards-open">
                                        <Gift />
                                        {t('pos.gift_card.button')}
                                    </Button>
                                )}

                                <Button variant="ghost" size="sm" onClick={clearCart} disabled={cart.length === 0}>
                                    <Trash2 />
                                    {t('pos.cart.clear')}
                                </Button>
                            </div>
                        </div>

                        {/*
                          EL AVISO DEL PEDIDO EN ESPERA: lo que acaba de pasar
                          (se aparto, se recupero, se descarto) y, si el
                          precio de la tienda ya no es el congelado, el
                          AVISO DEL PRECIO.

                          Y EL AVISO DEL PRECIO SE QUEDA HASTA QUE SE COBRA: el
                          cajero tiene que verlo ANTES de cobrar, y un aviso
                          que se va solo es un aviso que no se ve.
                        */}
                        {(holdingNotice !== null || (resumed !== null && resumed.price_changed)) && (
                            <div
                                data-testid="pos-holding-notice"
                                className="border-primary/40 bg-primary/10 mx-3 mt-2 rounded-md border px-3 py-2 text-sm"
                            >
                                {holdingNotice !== null && <p>{holdingNotice}</p>}

                                {resumed !== null && resumed.price_changed && (
                                    <>
                                        <p className="font-medium">{t('pos.holding.price_changed_title')}</p>

                                        <ul className="list-inside list-disc">
                                            {resumed.lines
                                                .filter((linea) => linea.price_changed)
                                                .map((linea) => (
                                                    <li key={linea.product_id}>
                                                        {linea.current_unit_price === null
                                                            ? t('pos.holding.price_not_sold_line', {
                                                                  product: linea.name,
                                                                  was: formatAmount(linea.unit_price, currency),
                                                              })
                                                            : t('pos.holding.price_changed_line', {
                                                                  product: linea.name,
                                                                  was: formatAmount(linea.unit_price, currency),
                                                                  now: formatAmount(linea.current_unit_price, currency),
                                                              })}
                                                    </li>
                                                ))}
                                        </ul>
                                    </>
                                )}
                            </div>
                        )}

                        {/*
                          EL AVISO DE LA COTIZACION: de que cotizacion son
                          los precios del carrito, y si la oferta ya CADUCO.

                          Y NO ES EL AVISO DEL PEDIDO EN ESPERA: aqui el precio
                          no "cambio", porque el precio de una cotizacion es
                          el COMPROMETIDO y se cobra tal cual. Lo que se dice
                          es de que cotizacion son.
                        */}
                        {(quotationNotice !== null || (loadedQuotation !== null && loadedQuotation.expired)) && (
                            <div
                                data-testid="pos-quotation-notice"
                                className="border-primary/40 bg-primary/10 mx-3 mt-2 rounded-md border px-3 py-2 text-sm"
                            >
                                {quotationNotice !== null && <p>{quotationNotice}</p>}

                                {loadedQuotation !== null && loadedQuotation.expired && (
                                    <p>
                                        {t('pos.quotation.expired_notice', {
                                            reference: loadedQuotation.reference_no,
                                            date: loadedQuotation.valid_until,
                                        })}
                                    </p>
                                )}
                            </div>
                        )}

                        <div className="flex-1 px-3 py-2">
                            {/*
                              LOS PRECIOS DE UNA COTIZACION SON UN COMPROMISO: la
                              pantalla no los deja cambiar, porque lo que se
                              cobra es lo cotizado.
                            */}
                            {quotationId !== null && (
                                <p data-testid="pos-quotation-locked" className="text-muted-foreground pb-2 text-xs">
                                    {t('pos.quotation.prices_locked')}
                                </p>
                            )}
                            {cart.length === 0 ? (
                                <p className="text-muted-foreground py-10 text-center text-sm">{t('pos.cart.empty')}</p>
                            ) : (
                                <div className="flex flex-col gap-2">
                                    {cart.map((line) => (
                                        <div key={line.product.id} data-testid="pos-cart-line" className="bg-card rounded-lg border p-2">
                                            <div className="flex items-start justify-between gap-2">
                                                <span className="font-medium">{line.product.name}</span>

                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() => removeLine(line.product.id)}
                                                    aria-label={t('pos.cart.remove', { name: line.product.name })}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>

                                            <div className="mt-1 flex items-center gap-2 text-sm">
                                                <span className="text-muted-foreground tabular-nums">
                                                    {formatAmount(line.product.sell_price, currency)}
                                                </span>

                                                <div className="flex items-center gap-1">
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        onClick={() => changeQuantity(line.product.id, subtractAmount(line.quantity, '1'))}
                                                        aria-label={t('pos.cart.one_unit_less')}
                                                        disabled={quotationId !== null}
                                                    >
                                                        <Minus />
                                                    </Button>

                                                    <Input
                                                        value={line.quantity}
                                                        onChange={(event) => changeQuantity(line.product.id, event.target.value)}
                                                        inputMode="decimal"
                                                        aria-label={t('pos.cart.quantity')}
                                                        disabled={quotationId !== null}
                                                        className="h-9 w-16 text-center tabular-nums"
                                                    />

                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        onClick={() => changeQuantity(line.product.id, addAmount(line.quantity, '1'))}
                                                        aria-label={t('pos.cart.one_unit_more')}
                                                        disabled={quotationId !== null}
                                                    >
                                                        <Plus />
                                                    </Button>
                                                </div>

                                                <div className="flex items-center gap-1">
                                                    <span className="text-muted-foreground text-xs">{t('pos.cart.discount_short')}</span>
                                                    <Input
                                                        value={line.discount}
                                                        onChange={(event) => changeDiscount(line.product.id, event.target.value)}
                                                        inputMode="decimal"
                                                        aria-label={t('pos.cart.discount')}
                                                        disabled={quotationId !== null}
                                                        className="h-9 w-20 text-right tabular-nums"
                                                    />
                                                </div>

                                                <span className="ml-auto font-semibold tabular-nums">{formatAmount(lineAmount(line), currency)}</span>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* THE TOTALS: the engine answers, the screen shows. */}
                        <div className="shrink-0 border-t px-3 py-2">
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-muted-foreground">{t('pos.totals.subtotal')}</span>
                                <span className="tabular-nums">{formatAmount(budget?.subtotal ?? estimatedSubtotal, currency)}</span>
                            </div>

                            {budget !== null && compareAmounts(budget.discount, '0') !== 0 && (
                                <div className="flex items-center justify-between text-sm">
                                    <span className="text-muted-foreground">{t('pos.totals.discount_applied')}</span>
                                    <span className="tabular-nums">-{formatPlainAmount(budget.discount, currency)}</span>
                                </div>
                            )}

                            <div className="flex items-center justify-between text-sm">
                                <span className="text-muted-foreground">{t('pos.totals.tax')}</span>
                                <span className="tabular-nums">{budget === null ? '—' : formatAmount(budget.tax_total, currency)}</span>
                            </div>

                            {budget !== null && compareAmounts(budget.rounding_adjustment, '0') !== 0 && (
                                <div className="flex items-center justify-between text-sm">
                                    <span className="text-muted-foreground">{t('pos.totals.rounding_adjustment')}</span>
                                    <span className="tabular-nums">{formatAmount(budget.rounding_adjustment, currency)}</span>
                                </div>
                            )}

                            <div className="mt-1 flex items-center justify-between border-t pt-1 text-lg font-semibold">
                                <span className="flex items-center gap-2">
                                    {t('pos.totals.total')}
                                    {budgeting && <Loader2 className="text-muted-foreground size-4 animate-spin" />}
                                </span>
                                <span data-testid="pos-total" className="tabular-nums">
                                    {budget === null ? '—' : formatAmount(budget.grand_total, currency)}
                                </span>
                            </div>

                            {budgetError !== null && (
                                <p className="bg-destructive/10 text-destructive mt-2 rounded-md px-2 py-1 text-sm">
                                    {t('pos.totals.error', { error: budgetError })}
                                </p>
                            )}
                        </div>
                    </div>

                    {/* THE PAYMENT: the amount to charge, the amount received and the change. */}
                    <div className="bg-muted/30 shrink-0 border-t p-3">
                        {/*
                          LA CAJA DEL DIA: el aviso va ANTES de cobrar.

                          Y EL AVISO DICE LO QUE ES: el estado de la caja del
                          dia son TRES, no dos. El dia que NUNCA se abrio NO es
                          el dia que YA se cerro: el primero se puede abrir, y
                          el segundo no (reabrirlo es `cash_day.reopen`, que
                          es OTRO permiso). En los dos casos el aviso sale,
                          pero cada uno dice lo suyo.

                          Y LA ACCION SOLO SE OFRECE A QUIEN PUEDE HACERLA: un
                          enlace que no lleva a ningun sitio es una trampa, y
                          un aviso que promete una accion que no se puede hacer
                          tambien.

                          Los TRES datos los dice el SERVIDOR (los props de la
                          pagina): el estado es del dominio (la caja es por
                          tienda y por fecha de negocio) y los permisos son del
                          catalogo de permisos. El boton del navegador es una
                          cortesia; la ley esta en el servidor.
                        */}
                        {register_state !== 'open' && (
                            <div
                                data-testid="pos-register-notice"
                                data-register-state={register_state}
                                className="border-destructive/40 bg-destructive/10 text-destructive mb-3 rounded-md border px-3 py-2 text-sm"
                            >
                                {register_state === 'not_opened' ? (
                                    <>
                                        <span>{t('pos.register.not_opened_notice')}</span>

                                        {can_open_register && (
                                            <Link href="/caja/dia" data-testid="pos-open-register" className="ml-1 font-medium underline">
                                                {t('pos.register.open_link')}
                                            </Link>
                                        )}
                                    </>
                                ) : (
                                    <>
                                        <span>{t('pos.register.closed_notice')}</span>{' '}
                                        <span>{t('pos.register.closed_cannot_open')}</span>{' '}
                                        <span>{t('pos.register.closed_reopen_permission')}</span>

                                        {can_reopen_register && (
                                            <Link href="/caja/dia" data-testid="pos-reopen-register" className="ml-1 font-medium underline">
                                                {t('pos.register.reopen_link')}
                                            </Link>
                                        )}
                                    </>
                                )}
                            </div>
                        )}

                        {/* THE CUSTOMER: who buys on credit. */}
                        <div className="mb-3 flex items-center justify-between gap-3">
                            {customer === null ? (
                                <span className="text-muted-foreground text-sm">{t('pos.customer.none')}</span>
                            ) : (
                                <span className="text-sm">
                                    <span className="font-medium">{customer.name}</span>
                                    {customer.tax_id && <span className="text-muted-foreground ml-2">{customer.tax_id}</span>}
                                    <span className="text-muted-foreground ml-2">
                                        {t('pos.customer.due', { amount: formatAmount(customer.due, currency) })}
                                    </span>
                                </span>
                            )}

                            {customer !== null && (
                                <Button type="button" variant="ghost" size="sm" onClick={() => setCustomer(null)}>
                                    <X />
                                    {t('pos.customer.remove')}
                                </Button>
                            )}
                        </div>

                        <div className="flex flex-col gap-3 sm:flex-row">
                            <div className="flex-1 space-y-2">
                                <div className="bg-card rounded-lg border p-3">
                                    <span className="text-muted-foreground text-xs uppercase">{t('pos.payment.to_charge')}</span>
                                    <div className="text-3xl font-semibold tabular-nums">
                                        {budget === null ? '—' : formatAmount(budget.grand_total, currency)}
                                    </div>
                                </div>

                                <div className="bg-card rounded-lg border p-3">
                                    <span className="text-muted-foreground text-xs uppercase">
                                        {creditMode
                                            ? t('pos.payment.on_credit')
                                            : giftCardMode
                                              ? t('pos.payment.gift_card_covers')
                                              : t('pos.payment.received')}
                                    </span>
                                    <div data-testid="pos-received" className="text-3xl font-semibold tabular-nums">
                                        {creditMode
                                            ? budget === null
                                                ? '—'
                                                : formatAmount(budget.grand_total, currency)
                                            : giftCardMode
                                              ? giftCardAmount === ''
                                                  ? '—'
                                                  : formatAmount(giftCardAmount, currency)
                                              : formatAmount(receivedAmount, currency)}
                                    </div>

                                    {creditMode && (
                                        <p className="text-muted-foreground text-xs">{t('pos.payment.credit_note')}</p>
                                    )}

                                {giftCardMode && canUseGiftCards && (
                                        <p className="text-muted-foreground text-xs">{t('pos.payment.gift_card_note')}</p>
                                    )}
                                </div>

                                <div className="bg-card rounded-lg border p-3">
                                    <span className="text-muted-foreground text-xs uppercase">{t('pos.payment.change')}</span>
                                    <div className={`text-3xl font-semibold tabular-nums ${shortPayment ? 'text-destructive' : ''}`}>
                                        {budget === null ? '—' : formatAmount(change, currency)}
                                    </div>

                                    {shortPayment && <p className="text-destructive text-sm">{t('pos.payment.short')}</p>}
                                </div>

                                <div className="flex items-center gap-2">
                                    <Select value={paymentMethodId} onValueChange={changePaymentMethod}>
                                        <SelectTrigger data-testid="pos-payment-method" className="h-11 flex-1">
                                            <SelectValue placeholder={t('pos.payment.method_placeholder')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {payment_methods.map((method) => (
                                                <SelectItem key={method.id} value={String(method.id)} data-testid={`pos-payment-option-${method.id}`}>
                                                    {method.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>

                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-11"
                                        onClick={() => setCustomerOpen(true)}
                                        data-testid="pos-customer-open"
                                    >
                                        <UserRound />
                                        {t('pos.customer.button')}
                                    </Button>
                                </div>

                                {/*
                                  LA TARJETA DE REGALO: su NUMERO (su
                                  credencial) y lo que COBRE de la venta. Y el
                                  keypad se apaga: una tarjeta no es dinero que
                                  se cuente, es un pasivo de la tienda que se
                                  mueve.
                                */}
                                {giftCardMode && (
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        <div className="space-y-1">
                                            <label htmlFor="pos-gift-card-no" className="text-xs font-medium">
                                                {t('pos.payment.gift_card_no')}
                                            </label>

                                            <Input
                                                id="pos-gift-card-no"
                                                value={giftCardNumber}
                                                onChange={(event) => setGiftCardNumber(event.target.value.toUpperCase())}
                                                aria-label={t('pos.payment.gift_card_no')}
                                                autoComplete="off"
                                                data-testid="pos-gift-card-no"
                                                className="h-11"
                                            />
                                        </div>

                                        <div className="space-y-1">
                                            <label htmlFor="pos-gift-card-amount" className="text-xs font-medium">
                                                {t('pos.payment.gift_card_covers')}
                                            </label>

                                            <Input
                                                id="pos-gift-card-amount"
                                                value={giftCardAmount}
                                                onChange={(event) => setGiftCardAmount(event.target.value)}
                                                inputMode="decimal"
                                                data-testid="pos-gift-card-amount"
                                                className="h-11 text-right tabular-nums"
                                            />
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div className="grid w-full shrink-0 grid-cols-3 gap-2 sm:w-64">
                                {['7', '8', '9', '4', '5', '6', '1', '2', '3'].map((digit) => (
                                    <Button
                                        key={digit}
                                        type="button"
                                        variant="outline"
                                        className="h-14 text-xl"
                                        disabled={creditMode || giftCardMode}
                                        onClick={() => setReceived((current) => (current + digit).slice(0, 12))}
                                    >
                                        {digit}
                                    </Button>
                                ))}

                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-14 text-xl"
                                    disabled={creditMode || giftCardMode}
                                    onClick={() => setReceived((current) => (current + '00').slice(0, 12))}
                                >
                                    00
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-14 text-xl"
                                    disabled={creditMode || giftCardMode}
                                    onClick={() => setReceived('')}
                                >
                                    C
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-14 text-xl"
                                    disabled={creditMode || giftCardMode}
                                    onClick={() => setReceived((current) => current.slice(0, -1))}
                                >
                                    ⌫
                                </Button>

                                {can('sales.create') && (
                                    <Button type="button" data-testid="pos-charge" className="col-span-3 h-16 text-lg" onClick={charge} disabled={!canCharge}>
                                        {charging ? <Loader2 className="animate-spin" /> : null}
                                        {creditMode ? t('pos.payment.charge_on_credit') : t('pos.payment.charge')}
                                    </Button>
                                )}
                            </div>
                        </div>

                        {chargeError !== null && (
                            <p data-testid="pos-charge-error" className="bg-destructive/10 text-destructive mt-2 rounded-md px-2 py-1 text-sm">
                                {chargeError}
                            </p>
                        )}
                    </div>
                </section>
            </div>

            {/* THE CUSTOMER SELECTOR: who buys on credit. */}
            <Dialog open={customerOpen} onOpenChange={setCustomerOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('pos.customer.title')}</DialogTitle>
                        <DialogDescription>{t('pos.customer.description')}</DialogDescription>
                    </DialogHeader>

                    <div className="relative">
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={customerQuery}
                            onChange={(event) => setCustomerQuery(event.target.value)}
                            placeholder={t('pos.customer.search_placeholder')}
                            aria-label={t('pos.customer.search_placeholder')}
                            autoComplete="off"
                            autoFocus
                            className="pl-9"
                            data-testid="pos-customer-search"
                        />
                    </div>

                    {customerError !== null && <p className="text-destructive text-sm">{customerError}</p>}

                    <div className="max-h-80 overflow-y-auto">
                        {customerSearching && <p className="text-muted-foreground py-4 text-center text-sm">{t('common.searching')}</p>}

                        {!customerSearching && customerResults.length === 0 && (
                            <p className="text-muted-foreground py-4 text-center text-sm">{t('pos.customer.not_found')}</p>
                        )}

                        {customerResults.map((result) => (
                            <div key={result.id} className="flex items-center justify-between gap-3 border-b py-2 last:border-0">
                                <div>
                                    <span className="font-medium">{result.name}</span>
                                    {result.tax_id && <span className="text-muted-foreground ml-2 text-sm">{result.tax_id}</span>}
                                    <span className="text-muted-foreground block text-sm">
                                        {t('pos.customer.due', { amount: formatAmount(result.due, currency) })}
                                    </span>
                                </div>

                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => {
                                        setCustomer(result);
                                        setCustomerOpen(false);
                                    }}
                                    data-testid={`pos-customer-choose-${result.id}`}
                                >
                                    {t('pos.customer.choose')}
                                </Button>
                            </div>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>

            {/* THE HELD ORDERS: the carts the counter set aside. */}
            <Dialog open={holdingsOpen} onOpenChange={setHoldingsOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('pos.holding.list_title')}</DialogTitle>
                        <DialogDescription>{t('pos.holding.list_description')}</DialogDescription>
                    </DialogHeader>

                    {holdingsError !== null && (
                        <p data-testid="pos-holdings-error" className="text-destructive text-sm">
                            {holdingsError}
                        </p>
                    )}

                    <div className="max-h-80 overflow-y-auto">
                        {holdingsLoading && <p className="text-muted-foreground py-4 text-center text-sm">{t('common.searching')}</p>}

                        {!holdingsLoading && holdings.length === 0 && (
                            <p className="text-muted-foreground py-4 text-center text-sm">{t('pos.holding.empty')}</p>
                        )}

                        {holdings.map((holding) => (
                            <div key={holding.id} className="flex items-center justify-between gap-3 border-b py-2 last:border-0">
                                <div>
                                    <span className="font-medium">{holding.title ?? holding.reference_no}</span>

                                    <span className="text-muted-foreground ml-2">
                                        <Badge variant={holding.status === 'resumed' ? 'secondary' : 'default'}>
                                            {holding.status === 'resumed' ? t('pos.holding.status_resumed') : t('pos.holding.status_held')}
                                        </Badge>
                                    </span>

                                    <span className="text-muted-foreground block text-sm">
                                        {t('pos.holding.reference')}: {holding.reference_no}
                                    </span>

                                    <span className="text-muted-foreground block text-sm">
                                        {holding.customer_name ?? t('pos.holding.no_customer')} ·{' '}
                                        {t('pos.holding.lines_count', { count: holding.items })} ·{' '}
                                        {t('pos.holding.expires_on', { date: holding.expires_on })}
                                    </span>
                                </div>

                                <div className="flex items-center gap-1">
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => resumeHolding(holding.id)}
                                        disabled={holdingBusy}
                                        data-testid={`pos-holding-resume-${holding.id}`}
                                    >
                                        {t('pos.holding.resume')}
                                    </Button>

                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => discardHolding(holding.id)}
                                        disabled={holdingBusy}
                                        aria-label={t('pos.holding.discard')}
                                        data-testid={`pos-holding-discard-${holding.id}`}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>

            {/* THE HELD CART: the note the cashier writes before setting it aside. */}
            <Dialog open={holdOpen} onOpenChange={setHoldOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('pos.holding.hold_title')}</DialogTitle>
                        <DialogDescription>{t('pos.holding.hold_description')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2">
                        <label htmlFor="pos-hold-note" className="text-sm font-medium">
                            {t('pos.holding.note_label')}
                        </label>

                        <Input
                            id="pos-hold-note"
                            value={holdNote}
                            onChange={(event) => setHoldNote(event.target.value)}
                            placeholder={t('pos.holding.note_placeholder')}
                            maxLength={255}
                            data-testid="pos-hold-note"
                        />
                    </div>

                    {holdingsError !== null && (
                        <p data-testid="pos-hold-error" className="text-destructive text-sm">
                            {holdingsError}
                        </p>
                    )}

                    <DialogFooter>
                        <Button onClick={holdTheCart} disabled={holdingBusy} data-testid="pos-hold-confirm">
                            {t('pos.holding.confirm_hold')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* THE QUOTATIONS: the offers of this store. */}
            <Dialog open={quotationsOpen} onOpenChange={setQuotationsOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('pos.quotation.list_title')}</DialogTitle>
                        <DialogDescription>{t('pos.quotation.list_description')}</DialogDescription>
                    </DialogHeader>

                    {quotationsError !== null && (
                        <p data-testid="pos-quotations-error" className="text-destructive text-sm">
                            {quotationsError}
                        </p>
                    )}

                    <div className="max-h-80 overflow-y-auto">
                        {quotationsLoading && <p className="text-muted-foreground py-4 text-center text-sm">{t('common.searching')}</p>}

                        {!quotationsLoading && quotations.length === 0 && (
                            <p className="text-muted-foreground py-4 text-center text-sm">{t('pos.quotation.empty')}</p>
                        )}

                        {quotations.map((quotation) => (
                            <div key={quotation.id} className="flex items-center justify-between gap-3 border-b py-2 last:border-0">
                                <div>
                                    <span className="font-medium">{quotation.reference_no}</span>

                                    <span className="text-muted-foreground ml-2">
                                        <Badge variant={quotation.expired ? 'secondary' : 'default'}>
                                            {quotation.expired ? t('pos.quotation.status_expired') : t('pos.quotation.status_issued')}
                                        </Badge>
                                    </span>

                                    <span className="text-muted-foreground block text-sm">
                                        {t('pos.quotation.reference')}: {quotation.reference_no}
                                    </span>

                                    <span className="text-muted-foreground block text-sm">
                                        {quotation.customer_name ?? t('pos.quotation.no_customer')} ·{' '}
                                        {t('pos.quotation.lines_count', { count: quotation.items })} ·{' '}
                                        {t('pos.quotation.valid_until', { date: quotation.valid_until })}
                                    </span>
                                </div>

                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => loadQuotation(quotation.id)}
                                    disabled={quotationBusy}
                                    data-testid={`pos-quotation-load-${quotation.id}`}
                                >
                                    {t('pos.quotation.load')}
                                </Button>
                            </div>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>

            {/* THE QUOTATION: the validity date that the cashier declares. */}
            <Dialog open={quoteOpen} onOpenChange={setQuoteOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('pos.quotation.issue_title')}</DialogTitle>
                        <DialogDescription>{t('pos.quotation.issue_description')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2">
                        <label htmlFor="pos-quote-validity" className="text-sm font-medium">
                            {t('pos.quotation.valid_until_label')}
                        </label>

                        <Input
                            id="pos-quote-validity"
                            type="date"
                            value={quoteValidUntil}
                            onChange={(event) => setQuoteValidUntil(event.target.value)}
                            data-testid="pos-quote-validity"
                        />
                    </div>

                    {quotationsError !== null && (
                        <p data-testid="pos-quote-error" className="text-destructive text-sm">
                            {quotationsError}
                        </p>
                    )}

                    <DialogFooter>
                        <Button onClick={quoteTheCart} disabled={quotationBusy} data-testid="pos-quote-confirm">
                            {t('pos.quotation.issue_confirm')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* THE GIFT CARDS: the value the store holds and does not own yet. */}
            <Dialog open={giftCardsOpen} onOpenChange={setGiftCardsOpen}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('pos.gift_card.list_title')}</DialogTitle>
                        <DialogDescription>{t('pos.gift_card.list_description')}</DialogDescription>
                    </DialogHeader>

                    {giftCardNotice !== null && (
                        <p data-testid="pos-gift-card-notice" className="border-primary/40 bg-primary/10 rounded-md border px-3 py-2 text-sm">
                            {giftCardNotice}
                        </p>
                    )}

                    {giftCardsError !== null && (
                        <p data-testid="pos-gift-cards-error" className="text-destructive text-sm">
                            {giftCardsError}
                        </p>
                    )}

                    <div className="max-h-80 overflow-y-auto">
                        {giftCardsLoading && <p className="text-muted-foreground py-4 text-center text-sm">{t('common.searching')}</p>}

                        {!giftCardsLoading && giftCards.length === 0 && (
                            <p className="text-muted-foreground py-4 text-center text-sm">{t('pos.gift_card.empty')}</p>
                        )}

                        {giftCards.map((card) => (
                            <div key={card.id} className="flex items-center justify-between gap-3 border-b py-2 last:border-0">
                                <div>
                                    <span className="font-medium">{card.card_no}</span>

                                    <span className="text-muted-foreground ml-2">
                                        <Badge variant={card.status === 'cancelled' ? 'secondary' : 'default'}>
                                            {card.status === 'cancelled'
                                                ? t('pos.gift_card.status_cancelled')
                                                : t('pos.gift_card.status_active')}
                                        </Badge>
                                    </span>

                                    <span className="text-muted-foreground block text-sm">
                                        {t('pos.gift_card.balance')}: {formatAmount(card.balance, currency)} ·{' '}
                                        {t('pos.gift_card.paid')}: {formatAmount(card.value, currency)}
                                    </span>

                                    <span className="text-muted-foreground block text-sm">
                                        {card.expires_at === null
                                            ? t('pos.gift_card.no_expiry')
                                            : t('pos.gift_card.expires_at', { date: card.expires_at })}
                                    </span>
                                </div>

                                <div className="flex items-center gap-1">
                                    {/*
                                        EL PAPEL DEL SALDO: el documento que el
                                        cliente se lleva. Se abre en otra
                                        pestana (el papel se imprime desde el
                                        navegador, como el comprobante fiscal),
                                        y por eso NO es un `Link` de Inertia.
                                    */}
                                    {canReadGiftCards && (
                                        <a
                                            href={`/caja/tarjetas/${encodeURIComponent(card.card_no)}/papel`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="border-border inline-flex items-center rounded-md border px-2 py-1 text-xs"
                                            data-testid={`pos-gift-card-print-${card.card_no}`}
                                        >
                                            {t('pos.gift_card.print')}
                                        </a>
                                    )}

                                    {canSellGiftCards && card.status !== 'cancelled' && (
                                        <>
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() => {
                                                    setGiftCardTopUpNo(card.card_no);
                                                    setGiftCardTopUpAmount('');
                                                }}
                                                disabled={giftCardBusy}
                                                data-testid={`pos-gift-card-topup-${card.card_no}`}
                                            >
                                                {t('pos.gift_card.topup')}
                                            </Button>

                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => {
                                                    setGiftCardCancelNo(card.card_no);
                                                    setGiftCardCancelReason('');
                                                }}
                                                disabled={giftCardBusy}
                                                data-testid={`pos-gift-card-cancel-${card.card_no}`}
                                            >
                                                {t('pos.gift_card.cancel')}
                                            </Button>
                                        </>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>

                    {canSellGiftCards && (
                        <DialogFooter>
                            <Button
                                onClick={() => setGiftCardSellOpen(true)}
                                disabled={giftCardBusy}
                                data-testid="pos-gift-card-sell-open"
                            >
                                {t('pos.gift_card.sell')}
                            </Button>
                        </DialogFooter>
                    )}
                </DialogContent>
            </Dialog>

            {/* THE SALE of a gift card: the price and the value granted. */}
            <Dialog open={giftCardSellOpen} onOpenChange={setGiftCardSellOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('pos.gift_card.sell_title')}</DialogTitle>
                        <DialogDescription>{t('pos.gift_card.sell_description')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2">
                        <div className="space-y-1">
                            <label htmlFor="pos-gift-card-paid" className="text-sm font-medium">
                                {t('pos.gift_card.paid_amount')}
                            </label>

                            <Input
                                id="pos-gift-card-paid"
                                value={giftCardPaid}
                                onChange={(event) => setGiftCardPaid(event.target.value)}
                                inputMode="decimal"
                                data-testid="pos-gift-card-paid"
                            />
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="pos-gift-card-granted" className="text-sm font-medium">
                                {t('pos.gift_card.granted_amount')}
                            </label>

                            <Input
                                id="pos-gift-card-granted"
                                value={giftCardGranted}
                                onChange={(event) => setGiftCardGranted(event.target.value)}
                                inputMode="decimal"
                                data-testid="pos-gift-card-granted"
                            />
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="pos-gift-card-expiry" className="text-sm font-medium">
                                {t('pos.gift_card.expires_label')}
                            </label>

                            <Input
                                id="pos-gift-card-expiry"
                                type="date"
                                value={giftCardExpiry}
                                onChange={(event) => setGiftCardExpiry(event.target.value)}
                                data-testid="pos-gift-card-expiry"
                            />
                        </div>
                    </div>

                    {giftCardsError !== null && (
                        <p data-testid="pos-gift-card-sell-error" className="text-destructive text-sm">
                            {giftCardsError}
                        </p>
                    )}

                    <DialogFooter>
                        <Button onClick={sellGiftCard} disabled={giftCardBusy} data-testid="pos-gift-card-sell-confirm">
                            {t('pos.gift_card.sell_confirm')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* THE TOP UP of a gift card: more value for the same card. */}
            <Dialog open={giftCardTopUpNo !== null} onOpenChange={(open) => !open && setGiftCardTopUpNo(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('pos.gift_card.topup_title')}</DialogTitle>
                        <DialogDescription>{t('pos.gift_card.topup_description', { card: giftCardTopUpNo ?? '' })}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-1">
                        <label htmlFor="pos-gift-card-topup-amount" className="text-sm font-medium">
                            {t('pos.gift_card.topup_amount')}
                        </label>

                        <Input
                            id="pos-gift-card-topup-amount"
                            value={giftCardTopUpAmount}
                            onChange={(event) => setGiftCardTopUpAmount(event.target.value)}
                            inputMode="decimal"
                            data-testid="pos-gift-card-topup-amount"
                        />
                    </div>

                    {giftCardsError !== null && (
                        <p data-testid="pos-gift-card-topup-error" className="text-destructive text-sm">
                            {giftCardsError}
                        </p>
                    )}

                    <DialogFooter>
                        <Button onClick={topUpGiftCard} disabled={giftCardBusy} data-testid="pos-gift-card-topup-confirm">
                            {t('pos.gift_card.topup_confirm')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* THE CANCELLATION of a gift card: it is not deleted. */}
            <Dialog open={giftCardCancelNo !== null} onOpenChange={(open) => !open && setGiftCardCancelNo(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('pos.gift_card.cancel_title')}</DialogTitle>
                        <DialogDescription>{t('pos.gift_card.cancel_description', { card: giftCardCancelNo ?? '' })}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-1">
                        <label htmlFor="pos-gift-card-cancel-reason" className="text-sm font-medium">
                            {t('pos.gift_card.cancel_reason')}
                        </label>

                        <Input
                            id="pos-gift-card-cancel-reason"
                            value={giftCardCancelReason}
                            onChange={(event) => setGiftCardCancelReason(event.target.value)}
                            maxLength={500}
                            data-testid="pos-gift-card-cancel-reason"
                        />
                    </div>

                    {giftCardsError !== null && (
                        <p data-testid="pos-gift-card-cancel-error" className="text-destructive text-sm">
                            {giftCardsError}
                        </p>
                    )}

                    <DialogFooter>
                        <Button onClick={cancelGiftCard} disabled={giftCardBusy} data-testid="pos-gift-card-cancel-confirm">
                            {t('pos.gift_card.cancel_confirm')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* THE SUMMARY: what was sold, and the way out. */}
            <Dialog open={sale !== null} onOpenChange={(open) => !open && closeSummary()}>
                <DialogContent data-testid="pos-summary" className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('pos.summary.title')}</DialogTitle>
                        <DialogDescription>{t('pos.summary.description')}</DialogDescription>
                    </DialogHeader>

                    {sale !== null && (
                        <>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                <dt className="text-muted-foreground">{t('pos.summary.document')}</dt>
                                <dd data-testid="pos-summary-document" className="font-medium">
                                    {sale.invoice_no}
                                </dd>

                                <dt className="text-muted-foreground">{t('pos.summary.control_number')}</dt>
                                <dd className="font-medium">{sale.control_number ?? '—'}</dd>

                                <dt className="text-muted-foreground">{t('pos.summary.total')}</dt>
                                <dd className="font-medium tabular-nums">{formatAmount(sale.grand_total, currency)}</dd>

                                <dt className="text-muted-foreground">{t('pos.summary.change')}</dt>
                                <dd className="font-medium tabular-nums">{formatAmount(sale.change, currency)}</dd>

                                <dt className="text-muted-foreground">{t('pos.summary.status')}</dt>
                                <dd>
                                    <Badge variant={sale.status === 'paid' ? 'default' : 'secondary'}>{sale.status}</Badge>
                                </dd>

                                <dt className="text-muted-foreground">{t('pos.summary.fiscal_status')}</dt>
                                <dd>
                                    {/*
                                      EL ESTADO FISCAL, en un atributo: la
                                      etiqueta sale del catalogo y su texto
                                      depende del idioma, y el E2E necesita
                                      afirmar el ESTADO (emitido), no la
                                      palabra que lo nombra.
                                    */}
                                    <Badge data-testid="pos-summary-fiscal" data-fiscal-status={sale.fiscal.status} variant={fiscalVariant(sale.fiscal.status)}>
                                        {fiscalLabel(sale.fiscal.status, t)}
                                    </Badge>

                                    {sale.fiscal.control_number && (
                                        <span data-testid="pos-summary-control" className="text-muted-foreground ml-2 text-xs tabular-nums">
                                            {sale.fiscal.control_number}
                                        </span>
                                    )}
                                </dd>

                                {sale.fiscal.message && (
                                    <>
                                        <dt className="text-muted-foreground">{t('pos.summary.fiscal_message')}</dt>
                                        <dd className="text-destructive">{sale.fiscal.message}</dd>
                                    </>
                                )}

                                {/*
                                  EL TICKET: el estado del papel. El cobro ya lo
                                  dice, y la caja lo ENSENA: un ticket que no
                                  salio tiene que saberlo el cajero antes de que
                                  el cliente se vaya.
                                */}
                                <dt className="text-muted-foreground">{t('pos.summary.ticket')}</dt>
                                <dd>
                                    <Badge variant={printVariant(sale.print.status)}>{printLabel(sale.print.status, t)}</Badge>

                                    {sale.print.job_id !== null && (
                                        <span className="text-muted-foreground ml-2 text-xs tabular-nums">
                                            {t('pos.summary.job', { id: sale.print.job_id })}
                                        </span>
                                    )}
                                </dd>

                                {sale.print.reason !== null && (
                                    <>
                                        <dt className="text-muted-foreground">{t('pos.summary.ticket_reason')}</dt>
                                        <dd className="text-destructive">{printReasonLabel(sale.print.reason, t) ?? sale.print.reason}</dd>
                                    </>
                                )}

                                {sale.print.message !== null && (
                                    <>
                                        <dt className="text-muted-foreground">{t('pos.summary.ticket_message')}</dt>
                                        <dd className="text-destructive">{sale.print.message}</dd>
                                    </>
                                )}
                            </dl>

                            {/*
                              LA COTIZACION DE ORIGEN: el aviso al cajero es
                              "a nombre de la cotizacion", y no "el precio
                              cambio". Los precios de una cotizacion son los
                              comprometidos, y por eso se cobran tal cual.
                            */}
                            {sale.quotation !== null && (
                                <p data-testid="pos-summary-quotation" className="mt-2 text-sm">
                                    {t('pos.quotation.charged_from', { reference: sale.quotation.reference_no })}
                                </p>
                            )}

                            {/*
                              EL PAPEL, DESPUES: el estado real del ticket
                              esta en la cola de trabajos, y la cola general
                              esta detras de `printing.read`, que el cajero no
                              tiene: un enlace ahi le daria un 403.

                              El cajero tiene SU pantalla, con SUS tickets, y
                              el enlace va ahi. La cola general se queda para
                              quien la puede abrir.
                            */}
                            {can('printing.own') && (
                                <p className="mt-2 text-sm">
                                    <a href="/impresion/mis-trabajos" target="_blank" rel="noreferrer" className="underline">
                                        {t('pos.summary.see_your_tickets')}
                                    </a>
                                </p>
                            )}

                            {can('printing.read') && (
                                <p className="mt-2 text-sm">
                                    <a href="/impresion/trabajos" target="_blank" rel="noreferrer" className="underline">
                                        {t('pos.summary.see_print_queue')}
                                    </a>
                                </p>
                            )}
                        </>
                    )}

                    {fiscalError && <p className="text-destructive mt-2 text-sm">{fiscalError}</p>}

                    <DialogFooter>
                        {sale !== null && sale.fiscal.status === 'failed' && can('sales.fiscal_retry') && (
                            <Button variant="outline" onClick={retryFiscalIssuance} disabled={retryingFiscal}>
                                {retryingFiscal ? t('common.retrying') : t('pos.summary.retry_issuance')}
                            </Button>
                        )}

                        <Button onClick={closeSummary}>{t('pos.summary.close')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </PosLayout>
    );
}
