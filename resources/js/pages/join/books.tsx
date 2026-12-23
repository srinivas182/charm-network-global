import AddressFields from '@/components/cng/address-fields';
import CardFields, { type CardFieldsHandle } from '@/components/cng/card-fields';
import { AutoshipConsent, type AutoshipTerms, HowBooksWork, PurchaseAttestation } from '@/components/cng/how-books-work';
import JoinLayout from '@/components/cng/join-layout';
import OrderSummary from '@/components/cng/order-summary';
import { useQuote } from '@/components/cng/use-quote';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Prices, type SponsorSummary } from '@/types';
import { emptyAddress, type PaymentConfig } from '@/types/commerce';
import { router } from '@inertiajs/react';
import { Check, LoaderCircle, Repeat, ShoppingBag } from 'lucide-react';
import { type FormEventHandler, useRef, useState } from 'react';

interface Props {
    sponsor: SponsorSummary;
    prices: Prices;
    annualPlan: 'lump_sum' | 'instalments';
    name: string;
    payment: PaymentConfig;
    paymentsReady: boolean;
    checkoutKey: string;
    autoshipTerms: AutoshipTerms;
}

/** D1 · Step 4 — first Books Package, shipping address, card and order summary. */
export default function JoinBooks({ sponsor, prices, annualPlan, name, payment, paymentsReady, checkoutKey, autoshipTerms }: Props) {
    const [autoship, setAutoship] = useState(true);
    const [agreed, setAgreed] = useState(false);
    const [attested, setAttested] = useState(false);
    const [address, setAddress] = useState(emptyAddress(name));
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [key, setKey] = useState(checkoutKey);
    const card = useRef<CardFieldsHandle>(null);
    const { quote, loading, error: quoteError, fieldErrors } = useQuote('/join/books/quote', address);

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const result = await card.current!.tokenize();
            router.post(
                '/join/books/pay',
                {
                    ship_to: address,
                    card: result,
                    autoship,
                    autoship_terms: autoship && agreed,
                    certify_retail_customer: attested,
                    checkout_key: key,
                },
                {
                    onError: (errs) => {
                        setErrors(errs);
                        setKey(crypto.randomUUID()); // a declined attempt is final; the next try is a new checkout
                    },
                    onFinish: () => setProcessing(false),
                },
            );
        } catch (err) {
            setErrors({ card: err instanceof Error ? err.message : __('Please check your card details.') });
            setProcessing(false);
        }
    };

    const options = [
        {
            value: true,
            icon: Repeat,
            title: __('Monthly auto-ship'),
            badge: __('Recommended'),
            points: [
                __('Places your Books purchase every cycle for you'),
                __('Optional: not required to earn'),
                __('Skip a month or cancel with one click'),
            ],
        },
        {
            value: false,
            icon: ShoppingBag,
            title: __('One-time purchase'),
            badge: null,
            points: [__('Active for this cycle'), __('Counts as your Books purchase this cycle'), __('Buy again each cycle to stay active')],
        },
    ];

    return (
        <JoinLayout
            step={4}
            title={__('Your first Books Package')}
            description={__('One book, :books_cents. Every member needs one Books purchase in each 30-day cycle to stay active.', {
                books_cents: formatCents(prices.books_cents),
            })}
            sponsor={sponsor}
            aside={
                <div className="bg-card grid gap-3 rounded-xl border p-5">
                    <p className="font-semibold">{__('Order summary')}</p>
                    <OrderSummary
                        quote={quote}
                        loading={loading}
                        note={
                            autoship
                                ? __('Then :books_cents + shipping and tax every 30 days, starting on day 1 of your next cycle.', {
                                      books_cents: formatCents(prices.books_cents),
                                  })
                                : undefined
                        }
                    />
                    <p className="text-muted-foreground text-xs">
                        {annualPlan === 'instalments'
                            ? __(
                                  'Then :instalments membership instalments of :instalment_cents, one each month, taken from your commissions first.',
                                  { instalments: prices.instalments, instalment_cents: formatCents(prices.instalment_cents) },
                              )
                            : __('Your membership is paid for the year.')}{' '}
                        {__('You can cancel within 3 business days for a full refund.')}
                    </p>
                </div>
            }
        >
            <form onSubmit={submit} className="grid gap-6">
                <fieldset className="grid gap-3 sm:grid-cols-2">
                    <legend className="mb-2 text-sm font-semibold">{__('How would you like to receive your book?')}</legend>
                    {options.map((o) => (
                        <button
                            key={__(o.title)}
                            type="button"
                            onClick={() => setAutoship(o.value)}
                            aria-pressed={autoship === o.value}
                            className={cn(
                                'rounded-xl border p-4 text-left transition',
                                autoship === o.value ? 'border-[#990000] bg-[#990000]/5 ring-2 ring-[#990000]/30' : 'hover:border-foreground/30',
                            )}
                        >
                            <div className="flex items-center gap-2 font-semibold">
                                <o.icon className="size-4" /> {__(o.title)}
                                {o.badge && <span className="ml-auto rounded-full bg-[#990000] px-2 py-0.5 text-[11px] text-white">{o.badge}</span>}
                            </div>
                            <ul className="text-muted-foreground mt-2 grid gap-1 text-sm">
                                {o.points.map((p) => (
                                    <li key={p} className="flex gap-1.5">
                                        <Check className="mt-0.5 size-3.5 shrink-0 text-[#990000]" /> {p}
                                    </li>
                                ))}
                            </ul>
                        </button>
                    ))}
                </fieldset>

                <HowBooksWork terms={autoshipTerms} />

                <section className="grid gap-3">
                    <h2 className="text-sm font-semibold">{__('Shipping address')}</h2>
                    <AddressFields
                        value={address}
                        onChange={setAddress}
                        errors={{
                            ...fieldErrors,
                            ...errors,
                            'ship_to.postal_code': errors['ship_to.postal_code'] ?? fieldErrors['ship_to.postal_code'] ?? quoteError,
                        }}
                    />
                </section>

                <section className="grid gap-3">
                    <h2 className="text-sm font-semibold">{__('Card')}</h2>
                    <CardFields ref={card} payment={payment} error={errors.card ?? errors.email ?? errors.phone} />
                </section>

                {autoship && (
                    <AutoshipConsent
                        terms={autoshipTerms}
                        checked={agreed}
                        onChange={setAgreed}
                        error={errors.autoship_terms}
                        firstCharge={__('on day 1 of your next cycle (in :days days)', { days: autoshipTerms.cycleDays })}
                    />
                )}

                <PurchaseAttestation checked={attested} onChange={setAttested} error={attested ? undefined : errors.certify_retail_customer} />

                <Button
                    type="submit"
                    size="lg"
                    disabled={processing || !quote || !paymentsReady || (autoship && !agreed) || !attested}
                    className="bg-[#990000] hover:bg-[#7a0000]"
                >
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    {quote ? __('Pay :total_cents and join', { total_cents: formatCents(quote.total_cents) }) : __('Pay and join')}
                </Button>
                {!paymentsReady && <p className="text-sm text-red-600">{__('Card payments are not set up yet. Please try again later.')}</p>}
            </form>
        </JoinLayout>
    );
}
