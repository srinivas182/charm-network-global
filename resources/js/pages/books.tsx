import AddressFields from '@/components/cng/address-fields';
import CardFields, { type CardFieldsHandle } from '@/components/cng/card-fields';
import { AutoshipConsent, type AutoshipTerms, HowBooksWork, PurchaseAttestation } from '@/components/cng/how-books-work';
import OrderSummary from '@/components/cng/order-summary';
import ReturnsCard from '@/components/cng/returns-address';
import { useQuote } from '@/components/cng/use-quote';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Prices, type SharedData } from '@/types';
import { type Address, emptyAddress, formatDate, formatDateTime, type MemberStatusInfo, type PaymentConfig } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CreditCard, LoaderCircle, MapPin, Repeat, SkipForward, Truck, XCircle } from 'lucide-react';
import { type FormEventHandler, useRef, useState } from 'react';

interface OrderRow {
    reference: string;
    date: string | null;
    source: 'join' | 'one_time' | 'autoship';
    totalCents: number;
    status: 'pending' | 'paid' | 'failed' | 'voided' | 'refunded' | 'charged_back';
    print: string | null;
    tracking: string | null;
}

interface Props {
    me: MemberStatusInfo;
    prices: Prices;
    card: string | null;
    address: Address | null;
    payment: PaymentConfig;
    checkoutKey: string;
    autoshipTerms: AutoshipTerms;
    dateWindow: { from: string; to: string } | null;
    openChange: boolean;
    orders: OrderRow[];
}

type Panel = null | 'card' | 'address' | 'date' | 'cancel';

/** The same words as Super Admin A4, so both sides agree (test observation). */
const orderStatusLabel: Record<string, string> = {
    pending: 'Pending',
    failed: 'Declined',
    voided: 'Cancelled',
    refunded: 'Refunded',
    charged_back: 'Disputed (chargeback)',
};

const sourceLabel = { join: 'First order', one_time: 'One-time', autoship: 'Auto-ship' } as const;
const printLabel: Record<string, string> = {
    queued: 'Sending to printer',
    created: 'At the printer',
    in_production: 'Printing',
    shipped: 'Shipped',
    problem: 'Delayed — our team is on it',
    cancelled: 'Cancelled',
};

/** D6 · Books and auto-ship. */
export default function Books({ me, prices, card, address, payment, checkoutKey, autoshipTerms, dateWindow, openChange, orders }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [panel, setPanel] = useState<Panel>(openChange ? 'card' : null);
    const autoship = me.autoship;

    return (
        <AppLayout breadcrumbs={[{ title: __('Books & auto-ship'), href: '/books' }]}>
            <Head title={__('Books & auto-ship')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Books & auto-ship')}</h1>
                    {me.clothingQualified && <Badge className="bg-emerald-700">{__('Clothing eligible')}</Badge>}
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                {me.dormant && (
                    <p className="flex gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        {__('You are dormant. Buy a Books Package by')} {formatDate(me.dormant.deadline)}{' '}
                        {__('to become active again and keep your place in the tree.')}
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Repeat className="size-4" /> {__('Monthly auto-ship')}
                            </CardTitle>
                            <CardDescription>
                                {formatCents(prices.books_cents)}{' '}
                                {me.clothingNeedsAutoship
                                    ? __('+ shipping and tax, charged on day 1 of each cycle. Keeps you active and unlocks clothing earnings.')
                                    : __('+ shipping and tax, charged on day 1 of each cycle. Optional: it places your Books purchase for you.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {autoship ? (
                                <>
                                    {autoship.status === 'past_due' && (
                                        <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                                            {__('Your last renewal was declined. We will try again on')} {formatDate(autoship.nextRetryOn)}
                                            {__('. Change your card and we charge it straight away.')}
                                        </p>
                                    )}
                                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                                        <dt className="text-muted-foreground">{__('Next charge')}</dt>
                                        <dd className="font-medium">
                                            {formatDate(autoship.nextChargeOn)}
                                            {autoship.skipped && <span className="text-muted-foreground"> {__('(after a skipped month)')}</span>}
                                        </dd>
                                        <dt className="text-muted-foreground">{__('Card')}</dt>
                                        <dd>{autoship.card ?? '—'}</dd>
                                        <dt className="text-muted-foreground">{__('Ships to')}</dt>
                                        <dd>
                                            {[autoship.shipTo.line1, autoship.shipTo.city, autoship.shipTo.region, autoship.shipTo.country]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </dd>
                                    </dl>
                                    <div className="flex flex-wrap gap-2">
                                        <Button variant="outline" size="sm" onClick={() => setPanel(panel === 'card' ? null : 'card')}>
                                            <CreditCard className="size-4" /> {__('Change card')}
                                        </Button>
                                        <Button variant="outline" size="sm" onClick={() => setPanel(panel === 'address' ? null : 'address')}>
                                            <MapPin className="size-4" /> {__('Change address')}
                                        </Button>
                                        {autoship.status === 'active' && (
                                            <>
                                                <Button variant="outline" size="sm" onClick={() => setPanel(panel === 'date' ? null : 'date')}>
                                                    <CalendarClock className="size-4" /> {__('Change date')}
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={autoship.skipped}
                                                    onClick={() =>
                                                        confirm(
                                                            __(
                                                                'Skip next month? You will need a one-time Books purchase in that cycle to stay active.',
                                                            ),
                                                        ) && router.post('/books/skip', {}, { preserveScroll: true })
                                                    }
                                                >
                                                    <SkipForward className="size-4" /> {__('Skip a month')}
                                                </Button>
                                            </>
                                        )}
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-red-700"
                                            onClick={() => setPanel(panel === 'cancel' ? null : 'cancel')}
                                        >
                                            <XCircle className="size-4" /> {__('Cancel')}
                                        </Button>
                                    </div>
                                    {errors.autoship && <p className="text-sm text-red-600">{errors.autoship}</p>}
                                    {panel === 'card' && <ChangeCard payment={payment} address={autoship.shipTo} onDone={() => setPanel(null)} />}
                                    {panel === 'address' && <ChangeAddress value={autoship.shipTo} onDone={() => setPanel(null)} />}
                                    {panel === 'date' && dateWindow && (
                                        <ChangeDate window={dateWindow} current={autoship.nextChargeOn} onDone={() => setPanel(null)} />
                                    )}
                                    {panel === 'cancel' && <CancelAutoship onDone={() => setPanel(null)} />}
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    {me.clothingNeedsAutoship
                                        ? __("Auto-ship is off. Turn it on below to stay active automatically and earn on your team's clothing.")
                                        : __(
                                              'Auto-ship is off. It is optional: buy one Books Package each cycle, or turn auto-ship on below so it happens by itself.',
                                          )}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <BuyBooks
                        me={me}
                        card={card}
                        address={address}
                        payment={payment}
                        checkoutKey={checkoutKey}
                        autoshipOn={autoship !== null}
                        terms={autoshipTerms}
                    />
                </div>

                <HowBooksWork terms={autoshipTerms} />

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Truck className="size-4" /> {__('Book orders')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {orders.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{__('No book orders yet.')}</p>
                        ) : (
                            <table className="w-full min-w-[560px] text-sm">
                                <thead className="text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="py-2 font-semibold">{__('Order')}</th>
                                        <th className="py-2 font-semibold">{__('Date')}</th>
                                        <th className="py-2 font-semibold">{__('Type')}</th>
                                        <th className="py-2 text-right font-semibold">{__('Paid')}</th>
                                        <th className="py-2 pl-4 font-semibold">{__('Printing')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {orders.map((o) => (
                                        <tr key={o.reference} className="border-t">
                                            <td className="py-2 font-mono text-xs">{o.reference}</td>
                                            <td className="py-2">{formatDateTime(o.date)}</td>
                                            <td className="py-2">{__(sourceLabel[o.source])}</td>
                                            <td className="py-2 text-right tabular-nums">
                                                {o.status === 'paid' ? (
                                                    formatCents(o.totalCents)
                                                ) : (
                                                    <span className={o.status === 'failed' ? 'text-red-700' : 'text-muted-foreground'}>
                                                        {o.status === 'refunded' || o.status === 'voided' || o.status === 'charged_back'
                                                            ? `${__(orderStatusLabel[o.status])} · ${formatCents(o.totalCents)}`
                                                            : __(orderStatusLabel[o.status] ?? 'Declined')}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2 pl-4">
                                                {o.status !== 'paid' ? (
                                                    '—'
                                                ) : o.tracking ? (
                                                    <a href={o.tracking} target="_blank" rel="noreferrer" className="underline">
                                                        {__(printLabel[o.print ?? 'queued'])} {__('· Track')}
                                                    </a>
                                                ) : (
                                                    __(printLabel[o.print ?? 'queued'])
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                <ReturnsCard />
            </div>
        </AppLayout>
    );
}

function BuyBooks({
    me,
    card,
    address,
    payment,
    checkoutKey,
    autoshipOn,
    terms,
}: {
    me: MemberStatusInfo;
    card: string | null;
    address: Address | null;
    payment: PaymentConfig;
    checkoutKey: string;
    autoshipOn: boolean;
    terms: AutoshipTerms;
}) {
    const { auth } = usePage<SharedData>().props;
    const [shipTo, setShipTo] = useState<Address>(address ?? emptyAddress(auth.user.name));
    const [useSaved, setUseSaved] = useState(card !== null);
    const [turnOnAutoship, setTurnOnAutoship] = useState(!autoshipOn);
    const [agreed, setAgreed] = useState(false);
    const [attested, setAttested] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [key, setKey] = useState(checkoutKey);
    const cardRef = useRef<CardFieldsHandle>(null);
    const { quote, loading, error, fieldErrors } = useQuote('/books/quote', shipTo);
    const autoship = !autoshipOn && turnOnAutoship;
    const covered = me.cycle?.hasBooks && me.status === 'active';

    // Pay asks once more before charging (test observation: one click charged straight away).
    const [confirming, setConfirming] = useState(false);
    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        if (!attested) {
            setErrors({ certify_retail_customer: __('Please tick the customer verification certification to continue.') });
            return;
        }
        if (autoship && !agreed) {
            setErrors({ autoship_terms: __('Please tick the box to agree to the auto-ship terms, or untick auto-ship.') });
            return;
        }
        if (!(autoship && covered) && !confirming) {
            setConfirming(true);
            return;
        }
        setConfirming(false);
        setProcessing(true);
        setErrors({});
        try {
            const newCard = useSaved ? null : await cardRef.current!.tokenize();
            router.post(
                '/books/buy',
                {
                    ship_to: shipTo,
                    checkout_key: key,
                    use_saved_card: useSaved,
                    autoship,
                    autoship_terms: autoship && agreed,
                    certify_retail_customer: attested,
                    ...(newCard ? { card: newCard } : {}),
                },
                {
                    preserveScroll: true,
                    onError: (errs) => {
                        setErrors(errs);
                        setKey(crypto.randomUUID());
                    },
                    onSuccess: () => setKey(crypto.randomUUID()),
                    onFinish: () => setProcessing(false),
                },
            );
        } catch (err) {
            setErrors({ card: err instanceof Error ? err.message : __('Please check your card details.') });
            setProcessing(false);
        }
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">
                    {me.dormant ? __('Buy Books & restart') : autoshipOn ? __('Buy an extra Books Package') : __('Buy Books')}
                </CardTitle>
                <CardDescription>
                    {me.dormant
                        ? __('One purchase makes you active again today and keeps your place.')
                        : me.clothingNeedsAutoship
                          ? __('Counts as this cycle’s Books purchase. A one-time purchase does not unlock clothing earnings; auto-ship does.')
                          : __('Counts as this cycle’s Books purchase: keeps you active and opens clothing earnings for this cycle.')}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-4">
                    {!autoshipOn && (
                        <label className="flex items-start gap-2 rounded-lg border p-3 text-sm">
                            <input type="checkbox" className="mt-1" checked={turnOnAutoship} onChange={(e) => setTurnOnAutoship(e.target.checked)} />
                            <span>
                                <span className="font-medium">{__('Turn on monthly auto-ship')}</span>
                                <span className="text-muted-foreground block">
                                    {covered
                                        ? __('Starts on day 1 of your next cycle — nothing is charged today.')
                                        : __('Your first book is charged today, then every 30 days.')}
                                </span>
                            </span>
                        </label>
                    )}
                    <AddressFields
                        value={shipTo}
                        onChange={setShipTo}
                        errors={{
                            ...fieldErrors,
                            ...errors,
                            'ship_to.postal_code': errors['ship_to.postal_code'] ?? fieldErrors['ship_to.postal_code'] ?? error,
                        }}
                    />
                    {card && (
                        <fieldset className="grid gap-2 text-sm">
                            <legend className="mb-1 font-medium">{__('Pay with')}</legend>
                            <label className="flex items-center gap-2 rounded-lg border p-2.5">
                                <input type="radio" name="pay_with" checked={useSaved} onChange={() => setUseSaved(true)} />
                                {__('My saved card: :card', { card })}
                            </label>
                            <label className="flex items-center gap-2 rounded-lg border p-2.5">
                                <input type="radio" name="pay_with" checked={!useSaved} onChange={() => setUseSaved(false)} />
                                {autoship ? __('A different card (it also becomes your auto-ship card)') : __('A different card')}
                            </label>
                        </fieldset>
                    )}
                    {!useSaved && <CardFields ref={cardRef} payment={payment} />}
                    {!(autoship && covered) && <OrderSummary quote={quote} loading={loading} />}
                    {autoship && (
                        <AutoshipConsent
                            terms={terms}
                            checked={agreed}
                            onChange={(v) => {
                                setAgreed(v);
                                if (v) setErrors((e) => withoutKey(e, 'autoship_terms'));
                            }}
                            error={errors.autoship_terms}
                            firstCharge={covered ? __('on day 1 of your next cycle') : __('today')}
                        />
                    )}
                    <PurchaseAttestation
                        checked={attested}
                        onChange={(v) => {
                            setAttested(v);
                            if (v) setErrors((e) => withoutKey(e, 'certify_retail_customer')); // round 4: the message stayed after ticking
                        }}
                        error={errors.certify_retail_customer}
                    />
                    {errors.card && <p className="text-sm text-red-600">{errors.card}</p>}
                    {confirming && quote ? (
                        <div className="grid gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">
                            <p className="font-medium text-amber-900">
                                {__('Charge :amount to :card now?', {
                                    amount: formatCents(quote.total_cents),
                                    card: useSaved && card ? card : __('the card above'),
                                })}
                                {autoship && ` ${__('Auto-ship then charges every 30 days until you turn it off.')}`}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={processing} className="bg-[#990000] hover:bg-[#7a0000]">
                                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                                    {__('Yes, pay :amount', { amount: formatCents(quote.total_cents) })}
                                </Button>
                                <Button type="button" variant="outline" onClick={() => setConfirming(false)}>
                                    {__('Not now')}
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <Button type="submit" disabled={processing || (!quote && !(autoship && covered))} className="bg-[#990000] hover:bg-[#7a0000]">
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            {autoship && covered
                                ? __('Turn on auto-ship')
                                : quote
                                  ? __('Review and pay :amount', { amount: formatCents(quote.total_cents) })
                                  : __('Pay')}
                        </Button>
                    )}
                </form>
            </CardContent>
        </Card>
    );
}

function ChangeCard({ payment, address, onDone }: { payment: PaymentConfig; address: Address; onDone: () => void }) {
    const cardRef = useRef<CardFieldsHandle>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const save = async () => {
        setProcessing(true);
        setError(undefined);
        try {
            const card = await cardRef.current!.tokenize();
            router.post(
                '/books/card',
                { card, ship_to: address },
                { preserveScroll: true, onSuccess: onDone, onError: (e) => setError(e.card), onFinish: () => setProcessing(false) },
            );
        } catch (err) {
            setError(err instanceof Error ? err.message : __('Please check your card details.'));
            setProcessing(false);
        }
    };

    return (
        <div className="grid gap-3 rounded-lg border p-3">
            <CardFields ref={cardRef} payment={payment} error={error} />
            <Button onClick={save} disabled={processing} size="sm">
                {processing && <LoaderCircle className="size-4 animate-spin" />} {__('Save card')}
            </Button>
        </div>
    );
}

function ChangeAddress({ value, onDone }: { value: Address; onDone: () => void }) {
    const [address, setAddress] = useState(value);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className="grid gap-3 rounded-lg border p-3">
            <AddressFields value={address} onChange={setAddress} errors={errors} />
            <Button size="sm" onClick={() => router.put('/books/address', { ship_to: address }, { preserveScroll: true, onSuccess: onDone })}>
                {__('Save address')}
            </Button>
        </div>
    );
}

function ChangeDate({ window, current, onDone }: { window: { from: string; to: string }; current: string; onDone: () => void }) {
    const [date, setDate] = useState(current);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className="grid gap-2 rounded-lg border p-3">
            <Label htmlFor="autoship-date">{__('New charge date')}</Label>
            <Input id="autoship-date" type="date" min={window.from} max={window.to} value={date} onChange={(e) => setDate(e.target.value)} />
            <p className="text-muted-foreground text-xs">
                {__('Between')} {formatDate(window.from)} {__('and')} {formatDate(window.to)}
                {__(', so the renewal still counts for that cycle and leaves time for retries.')}
            </p>
            {errors.date && <p className="text-sm text-red-600">{errors.date}</p>}
            <Button size="sm" onClick={() => router.put('/books/date', { date }, { preserveScroll: true, onSuccess: onDone })}>
                {__('Save date')}
            </Button>
        </div>
    );
}

/** Sprint 25b · One click plus a confirmation; no code. */
function CancelAutoship({ onDone }: { onDone: () => void }) {
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);

    return (
        <div className={cn('grid gap-3 rounded-lg border border-red-200 bg-red-50/50 p-3')}>
            <p className="text-sm text-red-900">
                <strong>{__('Cancel auto-ship?')}</strong>{' '}
                {__(
                    'Auto-ship is optional. Without it, buy one Books Package in each 30-day cycle to stay active and keep clothing earnings. You can also',
                )}{' '}
                <em>{__('Skip a month')}</em> {__('instead.')}
            </p>
            <Input placeholder={__('Why are you cancelling? (optional)')} value={reason} onChange={(e) => setReason(e.target.value)} />
            <div className="flex flex-wrap gap-2">
                <Button
                    variant="destructive"
                    size="sm"
                    disabled={busy}
                    onClick={() => {
                        setBusy(true);
                        router.post('/books/cancel', { reason }, { preserveScroll: true, onSuccess: onDone, onFinish: () => setBusy(false) });
                    }}
                >
                    {__('Yes, cancel auto-ship')}
                </Button>
                <Button variant="ghost" size="sm" onClick={onDone}>
                    {__('Keep auto-ship')}
                </Button>
            </div>
        </div>
    );
}

const withoutKey = (errors: Record<string, string>, key: string) => Object.fromEntries(Object.entries(errors).filter(([k]) => k !== key));
