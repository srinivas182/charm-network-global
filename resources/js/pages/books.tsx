import AddressFields from '@/components/cng/address-fields';
import CardFields, { type CardFieldsHandle } from '@/components/cng/card-fields';
import OrderSummary from '@/components/cng/order-summary';
import SmsConfirm from '@/components/cng/sms-confirm';
import { useQuote } from '@/components/cng/use-quote';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Prices, type SharedData } from '@/types';
import { type Address, emptyAddress, formatDate, formatDateTime, type MemberStatusInfo } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CreditCard, LoaderCircle, MapPin, Repeat, SkipForward, Truck, XCircle } from 'lucide-react';
import { type FormEventHandler, useRef, useState } from 'react';

interface OrderRow {
    reference: string;
    date: string | null;
    source: 'join' | 'one_time' | 'autoship';
    totalCents: number;
    status: 'pending' | 'paid' | 'failed' | 'voided';
    print: string | null;
    tracking: string | null;
}

interface Props {
    me: MemberStatusInfo;
    prices: Prices;
    card: string | null;
    address: Address | null;
    tokenizationKey: string | null;
    checkoutKey: string;
    dateWindow: { from: string; to: string } | null;
    openChange: boolean;
    orders: OrderRow[];
}

type Panel = null | 'card' | 'address' | 'date' | 'cancel';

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
export default function Books({ me, prices, card, address, tokenizationKey, checkoutKey, dateWindow, openChange, orders }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [panel, setPanel] = useState<Panel>(openChange ? 'card' : null);
    const autoship = me.autoship;

    return (
        <AppLayout breadcrumbs={[{ title: 'Books & auto-ship', href: '/books' }]}>
            <Head title="Books & auto-ship" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Books &amp; auto-ship</h1>
                    {me.clothingQualified && <Badge className="bg-emerald-600">Clothing eligible</Badge>}
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                {me.dormant && (
                    <p className="flex gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        You are dormant. Buy a Books Package by {formatDate(me.dormant.deadline)} to become active again and keep your place in the
                        tree.
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-[1fr_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Repeat className="size-4" /> Monthly auto-ship
                            </CardTitle>
                            <CardDescription>
                                {formatCents(prices.books_cents)} + shipping and tax, charged on day 1 of each cycle. Keeps you active and unlocks
                                clothing earnings.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {autoship ? (
                                <>
                                    {autoship.status === 'past_due' && (
                                        <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                                            Your last renewal was declined. We will try again on {formatDate(autoship.nextRetryOn)}. Change your card
                                            and we charge it straight away.
                                        </p>
                                    )}
                                    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                                        <dt className="text-muted-foreground">Next charge</dt>
                                        <dd className="font-medium">
                                            {formatDate(autoship.nextChargeOn)}
                                            {autoship.skipped && <span className="text-muted-foreground"> (after a skipped month)</span>}
                                        </dd>
                                        <dt className="text-muted-foreground">Card</dt>
                                        <dd>{autoship.card ?? '—'}</dd>
                                        <dt className="text-muted-foreground">Ships to</dt>
                                        <dd>
                                            {[autoship.shipTo.line1, autoship.shipTo.city, autoship.shipTo.region, autoship.shipTo.country]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </dd>
                                    </dl>
                                    <div className="flex flex-wrap gap-2">
                                        <Button variant="outline" size="sm" onClick={() => setPanel(panel === 'card' ? null : 'card')}>
                                            <CreditCard className="size-4" /> Change card
                                        </Button>
                                        <Button variant="outline" size="sm" onClick={() => setPanel(panel === 'address' ? null : 'address')}>
                                            <MapPin className="size-4" /> Change address
                                        </Button>
                                        {autoship.status === 'active' && (
                                            <>
                                                <Button variant="outline" size="sm" onClick={() => setPanel(panel === 'date' ? null : 'date')}>
                                                    <CalendarClock className="size-4" /> Change date
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={autoship.skipped}
                                                    onClick={() =>
                                                        confirm(
                                                            'Skip next month? You will need a one-time Books purchase in that cycle to stay active.',
                                                        ) && router.post('/books/skip', {}, { preserveScroll: true })
                                                    }
                                                >
                                                    <SkipForward className="size-4" /> Skip a month
                                                </Button>
                                            </>
                                        )}
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-red-700"
                                            onClick={() => setPanel(panel === 'cancel' ? null : 'cancel')}
                                        >
                                            <XCircle className="size-4" /> Cancel
                                        </Button>
                                    </div>
                                    {errors.autoship && <p className="text-sm text-red-600">{errors.autoship}</p>}
                                    {panel === 'card' && (
                                        <ChangeCard tokenizationKey={tokenizationKey} address={autoship.shipTo} onDone={() => setPanel(null)} />
                                    )}
                                    {panel === 'address' && <ChangeAddress value={autoship.shipTo} onDone={() => setPanel(null)} />}
                                    {panel === 'date' && dateWindow && (
                                        <ChangeDate window={dateWindow} current={autoship.nextChargeOn} onDone={() => setPanel(null)} />
                                    )}
                                    {panel === 'cancel' && <CancelAutoship onDone={() => setPanel(null)} />}
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    Auto-ship is off. Turn it on below to stay active automatically and earn on your team&apos;s clothing.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <BuyBooks
                        me={me}
                        card={card}
                        address={address}
                        tokenizationKey={tokenizationKey}
                        checkoutKey={checkoutKey}
                        autoshipOn={autoship !== null}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Truck className="size-4" /> Book orders
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {orders.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No book orders yet.</p>
                        ) : (
                            <table className="w-full min-w-[560px] text-sm">
                                <thead className="text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="py-2 font-semibold">Order</th>
                                        <th className="py-2 font-semibold">Date</th>
                                        <th className="py-2 font-semibold">Type</th>
                                        <th className="py-2 text-right font-semibold">Paid</th>
                                        <th className="py-2 pl-4 font-semibold">Printing</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {orders.map((o) => (
                                        <tr key={o.reference} className="border-t">
                                            <td className="py-2 font-mono text-xs">{o.reference}</td>
                                            <td className="py-2">{formatDateTime(o.date)}</td>
                                            <td className="py-2">{sourceLabel[o.source]}</td>
                                            <td className="py-2 text-right tabular-nums">
                                                {o.status === 'paid' ? formatCents(o.totalCents) : <span className="text-red-700">Declined</span>}
                                            </td>
                                            <td className="py-2 pl-4">
                                                {o.status !== 'paid' ? (
                                                    '—'
                                                ) : o.tracking ? (
                                                    <a href={o.tracking} target="_blank" rel="noreferrer" className="underline">
                                                        {printLabel[o.print ?? 'queued']} · Track
                                                    </a>
                                                ) : (
                                                    printLabel[o.print ?? 'queued']
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function BuyBooks({
    me,
    card,
    address,
    tokenizationKey,
    checkoutKey,
    autoshipOn,
}: {
    me: MemberStatusInfo;
    card: string | null;
    address: Address | null;
    tokenizationKey: string | null;
    checkoutKey: string;
    autoshipOn: boolean;
}) {
    const { auth } = usePage<SharedData>().props;
    const [shipTo, setShipTo] = useState<Address>(address ?? emptyAddress(auth.user.name));
    const [useSaved, setUseSaved] = useState(card !== null);
    const [turnOnAutoship, setTurnOnAutoship] = useState(!autoshipOn);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [key, setKey] = useState(checkoutKey);
    const cardRef = useRef<CardFieldsHandle>(null);
    const { quote, loading, error } = useQuote('/books/quote', shipTo);
    const autoship = !autoshipOn && turnOnAutoship;
    const covered = me.cycle?.hasBooks && me.status === 'active';

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});
        try {
            const newCard = useSaved ? null : await cardRef.current!.tokenize();
            router.post(
                '/books/buy',
                { ship_to: shipTo, checkout_key: key, use_saved_card: useSaved, autoship, ...(newCard ? { card: newCard } : {}) },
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
            setErrors({ card: err instanceof Error ? err.message : 'Please check your card details.' });
            setProcessing(false);
        }
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">
                    {me.dormant ? 'Buy Books & restart' : autoshipOn ? 'Buy an extra Books Package' : 'Buy Books'}
                </CardTitle>
                <CardDescription>
                    {me.dormant
                        ? 'One purchase makes you active again today and keeps your place.'
                        : 'Counts as this cycle’s Books purchase. A one-time purchase does not unlock clothing earnings; auto-ship does.'}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-4">
                    {!autoshipOn && (
                        <label className="flex items-start gap-2 rounded-lg border p-3 text-sm">
                            <input type="checkbox" className="mt-1" checked={turnOnAutoship} onChange={(e) => setTurnOnAutoship(e.target.checked)} />
                            <span>
                                <span className="font-medium">Turn on monthly auto-ship</span>
                                <span className="text-muted-foreground block">
                                    {covered
                                        ? 'Starts on day 1 of your next cycle — nothing is charged today.'
                                        : 'Your first book is charged today, then every 30 days.'}
                                </span>
                            </span>
                        </label>
                    )}
                    <AddressFields
                        value={shipTo}
                        onChange={setShipTo}
                        errors={{ ...errors, 'ship_to.postal_code': errors['ship_to.postal_code'] ?? error }}
                    />
                    {card && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={useSaved} onChange={(e) => setUseSaved(e.target.checked)} /> Use my saved card ({card})
                        </label>
                    )}
                    {!useSaved && <CardFields ref={cardRef} tokenizationKey={tokenizationKey} />}
                    {!(autoship && covered) && <OrderSummary quote={quote} loading={loading} />}
                    {errors.card && <p className="text-sm text-red-600">{errors.card}</p>}
                    <Button type="submit" disabled={processing || (!quote && !(autoship && covered))} className="bg-[#0F7B6C] hover:bg-[#0c6a5d]">
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {autoship && covered ? 'Turn on auto-ship' : quote ? `Pay ${formatCents(quote.total_cents)}` : 'Pay'}
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

function ChangeCard({ tokenizationKey, address, onDone }: { tokenizationKey: string | null; address: Address; onDone: () => void }) {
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
            setError(err instanceof Error ? err.message : 'Please check your card details.');
            setProcessing(false);
        }
    };

    return (
        <div className="grid gap-3 rounded-lg border p-3">
            <CardFields ref={cardRef} tokenizationKey={tokenizationKey} error={error} />
            <Button onClick={save} disabled={processing} size="sm">
                {processing && <LoaderCircle className="size-4 animate-spin" />} Save card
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
                Save address
            </Button>
        </div>
    );
}

function ChangeDate({ window, current, onDone }: { window: { from: string; to: string }; current: string; onDone: () => void }) {
    const [date, setDate] = useState(current);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className="grid gap-2 rounded-lg border p-3">
            <Label htmlFor="autoship-date">New charge date</Label>
            <Input id="autoship-date" type="date" min={window.from} max={window.to} value={date} onChange={(e) => setDate(e.target.value)} />
            <p className="text-muted-foreground text-xs">
                Between {formatDate(window.from)} and {formatDate(window.to)}, so the renewal still counts for that cycle and leaves time for retries.
            </p>
            {errors.date && <p className="text-sm text-red-600">{errors.date}</p>}
            <Button size="sm" onClick={() => router.put('/books/date', { date }, { preserveScroll: true, onSuccess: onDone })}>
                Save date
            </Button>
        </div>
    );
}

function CancelAutoship({ onDone }: { onDone: () => void }) {
    const [code, setCode] = useState('');
    const [reason, setReason] = useState('');
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className={cn('grid gap-3 rounded-lg border border-red-200 bg-red-50/50 p-3')}>
            <p className="text-sm text-red-900">
                <strong>Before you cancel:</strong> clothing commissions stop immediately, and you will still need a Books purchase in every cycle to
                stay active. Consider <em>Skip a month</em> instead.
            </p>
            <Input placeholder="Why are you cancelling? (optional)" value={reason} onChange={(e) => setReason(e.target.value)} />
            <SmsConfirm endpoint="/account/confirm-code" code={code} onCode={setCode} error={errors.code} />
            <Button
                variant="destructive"
                size="sm"
                disabled={code.length !== 6}
                onClick={() => router.post('/books/cancel', { code, reason }, { preserveScroll: true, onSuccess: onDone })}
            >
                Cancel auto-ship
            </Button>
        </div>
    );
}
