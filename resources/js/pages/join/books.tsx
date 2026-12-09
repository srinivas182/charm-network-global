import AddressFields from '@/components/cng/address-fields';
import CardFields, { type CardFieldsHandle } from '@/components/cng/card-fields';
import JoinLayout from '@/components/cng/join-layout';
import OrderSummary from '@/components/cng/order-summary';
import { useQuote } from '@/components/cng/use-quote';
import { Button } from '@/components/ui/button';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Prices, type SponsorSummary } from '@/types';
import { emptyAddress } from '@/types/commerce';
import { router } from '@inertiajs/react';
import { Check, LoaderCircle, Repeat, ShoppingBag } from 'lucide-react';
import { type FormEventHandler, useRef, useState } from 'react';

interface Props {
    sponsor: SponsorSummary;
    prices: Prices;
    annualPlan: 'lump_sum' | 'instalments';
    name: string;
    tokenizationKey: string | null;
    paymentsReady: boolean;
    checkoutKey: string;
}

/** D1 · Step 4 — first Books Package, shipping address, card and order summary. */
export default function JoinBooks({ sponsor, prices, annualPlan, name, tokenizationKey, paymentsReady, checkoutKey }: Props) {
    const [autoship, setAutoship] = useState(true);
    const [address, setAddress] = useState(emptyAddress(name));
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [key, setKey] = useState(checkoutKey);
    const card = useRef<CardFieldsHandle>(null);
    const { quote, loading, error: quoteError } = useQuote('/join/books/quote', address);

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const result = await card.current!.tokenize();
            router.post(
                '/join/books/pay',
                { ship_to: address, card: result, autoship, checkout_key: key },
                {
                    onError: (errs) => {
                        setErrors(errs);
                        setKey(crypto.randomUUID()); // a declined attempt is final; the next try is a new checkout
                    },
                    onFinish: () => setProcessing(false),
                },
            );
        } catch (err) {
            setErrors({ card: err instanceof Error ? err.message : 'Please check your card details.' });
            setProcessing(false);
        }
    };

    const options = [
        {
            value: true,
            icon: Repeat,
            title: 'Monthly auto-ship',
            badge: 'Recommended',
            points: ['Keeps you active every cycle', 'Unlocks clothing earnings', 'Skip a month or cancel any time'],
        },
        {
            value: false,
            icon: ShoppingBag,
            title: 'One-time purchase',
            badge: null,
            points: ['Active for this cycle', 'Books earnings only', 'Buy again each cycle to stay active'],
        },
    ];

    return (
        <JoinLayout
            step={4}
            title="Your first Books Package"
            description={`One book, ${formatCents(prices.books_cents)}. Every member needs one Books purchase in each 30-day cycle to stay active.`}
            sponsor={sponsor}
            aside={
                <div className="bg-card grid gap-3 rounded-xl border p-5">
                    <p className="font-semibold">Order summary</p>
                    <OrderSummary
                        quote={quote}
                        loading={loading}
                        note={
                            autoship
                                ? `Then ${formatCents(prices.books_cents)} + shipping and tax every 30 days, starting on day 1 of your next cycle.`
                                : undefined
                        }
                    />
                    <p className="text-muted-foreground text-xs">
                        {annualPlan === 'instalments'
                            ? `Then ${prices.instalments} membership instalments of ${formatCents(prices.instalment_cents)}, one each month, taken from your commissions first.`
                            : 'Your membership is paid for the year.'}{' '}
                        You can cancel within 3 business days for a full refund.
                    </p>
                </div>
            }
        >
            <form onSubmit={submit} className="grid gap-6">
                <fieldset className="grid gap-3 sm:grid-cols-2">
                    <legend className="mb-2 text-sm font-semibold">How would you like to receive your book?</legend>
                    {options.map((o) => (
                        <button
                            key={o.title}
                            type="button"
                            onClick={() => setAutoship(o.value)}
                            aria-pressed={autoship === o.value}
                            className={cn(
                                'rounded-xl border p-4 text-left transition',
                                autoship === o.value ? 'border-[#0F7B6C] bg-[#0F7B6C]/5 ring-2 ring-[#0F7B6C]/30' : 'hover:border-foreground/30',
                            )}
                        >
                            <div className="flex items-center gap-2 font-semibold">
                                <o.icon className="size-4" /> {o.title}
                                {o.badge && <span className="ml-auto rounded-full bg-[#0F7B6C] px-2 py-0.5 text-[11px] text-white">{o.badge}</span>}
                            </div>
                            <ul className="text-muted-foreground mt-2 grid gap-1 text-sm">
                                {o.points.map((p) => (
                                    <li key={p} className="flex gap-1.5">
                                        <Check className="mt-0.5 size-3.5 shrink-0 text-[#0F7B6C]" /> {p}
                                    </li>
                                ))}
                            </ul>
                        </button>
                    ))}
                </fieldset>

                <section className="grid gap-3">
                    <h2 className="text-sm font-semibold">Shipping address</h2>
                    <AddressFields
                        value={address}
                        onChange={setAddress}
                        errors={{ ...errors, 'ship_to.postal_code': errors['ship_to.postal_code'] ?? quoteError }}
                    />
                </section>

                <section className="grid gap-3">
                    <h2 className="text-sm font-semibold">Card</h2>
                    <CardFields ref={card} tokenizationKey={tokenizationKey} error={errors.card ?? errors.email ?? errors.phone} />
                </section>

                <Button type="submit" size="lg" disabled={processing || !quote || !paymentsReady} className="bg-[#0F7B6C] hover:bg-[#0c6a5d]">
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    {quote ? `Pay ${formatCents(quote.total_cents)} and join` : 'Pay and join'}
                </Button>
                {!paymentsReady && <p className="text-sm text-red-600">Card payments are not set up yet. Please try again later.</p>}
            </form>
        </JoinLayout>
    );
}
