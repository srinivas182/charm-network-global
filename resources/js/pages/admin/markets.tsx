import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, formatCents, parseDollars } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Ban, CheckCircle2, Circle, Globe2 } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Country {
    code: string;
    name: string;
    currency: string;
    sanctioned: boolean;
    caution: string | null;
    status: 'open' | 'closed';
    configured: boolean;
    shippingCents: number | null;
    taxMode: 'sales_tax' | 'duties_notice';
    payoutProviders: string[];
    checklist: Record<string, boolean>;
    checklistDone: boolean;
    terms: { en?: string; es?: string };
    termsVersion: string | null;
    notes: string | null;
    openedAt: string | null;
    members: number;
    waiting: number;
    rate: { micro: number; at: string } | null;
}
interface Props {
    countries: Country[];
    checklist: Record<string, string>;
    defaultShippingCents: number;
    fxOn: boolean;
    staleDays: number;
}

/** A25 · Countries. */
export default function Markets(p: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [filter, setFilter] = useState<'all' | 'open' | 'interest'>('all');
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<string>(p.countries.find((c) => c.status === 'open' && c.code !== 'US')?.code ?? 'MX');
    const list = useMemo(
        () =>
            p.countries.filter(
                (c) =>
                    (filter === 'all' || (filter === 'open' ? c.status === 'open' : c.waiting + c.members > 0)) &&
                    (query === '' || c.name.toLowerCase().includes(query.toLowerCase()) || c.code === query.toUpperCase()),
            ),
        [p.countries, filter, query],
    );
    const current = p.countries.find((c) => c.code === selected) ?? p.countries[0];
    const open = p.countries.filter((c) => c.status === 'open');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Countries', href: '/admin/countries' },
            ]}
        >
            <Head title="Countries" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Countries</h1>
                    <Badge variant="secondary">Screen A25</Badge>
                    <span className="text-muted-foreground text-sm">
                        {open.length} open · {p.countries.reduce((n, c) => n + c.waiting, 0)} people waiting · exchange rates {p.fxOn ? 'on' : 'off'}
                    </span>
                </div>
                <p className="text-muted-foreground max-w-4xl text-sm">
                    Prices, commissions, and payouts stay in US dollars everywhere, under one comp plan. A country only decides who may join and
                    order, shipping, tax, and payouts. Closing a country stops new joins there; members already there keep ordering.
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <InputError message={errors.market ?? errors.reason} />

                <div className="grid gap-4 xl:grid-cols-[22rem_minmax(0,1fr)]">
                    <Card className="h-fit overflow-hidden p-0">
                        <div className="grid gap-2 border-b p-3">
                            <Input
                                aria-label="Find a country"
                                placeholder="Find a country"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                            <div className="flex gap-1 text-xs">
                                {(
                                    [
                                        ['all', 'All'],
                                        ['open', 'Open'],
                                        ['interest', 'Members or waiting'],
                                    ] as const
                                ).map(([k, l]) => (
                                    <button
                                        key={k}
                                        type="button"
                                        onClick={() => setFilter(k)}
                                        className={cn('rounded-md px-2 py-1', filter === k ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}
                                    >
                                        {l}
                                    </button>
                                ))}
                            </div>
                        </div>
                        <ul className="max-h-[38rem] overflow-y-auto">
                            {list.map((c) => (
                                <li key={c.code}>
                                    <button
                                        type="button"
                                        onClick={() => setSelected(c.code)}
                                        className={cn(
                                            'hover:bg-muted/60 flex w-full items-center gap-2 border-b px-3 py-2.5 text-left text-sm',
                                            selected === c.code && 'bg-muted',
                                        )}
                                    >
                                        <span className="text-muted-foreground w-7 font-mono text-xs">{c.code}</span>
                                        <span className="mr-auto">{c.name}</span>
                                        {c.waiting > 0 && <span className="text-muted-foreground text-xs">{c.waiting} waiting</span>}
                                        {c.sanctioned ? (
                                            <Ban className="size-4 text-red-700" aria-label="Sanctioned" />
                                        ) : c.status === 'open' ? (
                                            <Badge className="bg-emerald-700">Open</Badge>
                                        ) : (
                                            <Badge variant="outline">Closed</Badge>
                                        )}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                    {current && <CountryPanel key={current.code} c={current} {...p} />}
                </div>
            </div>
        </AppLayout>
    );
}

function CountryPanel({ c, checklist, defaultShippingCents, staleDays }: Props & { c: Country }) {
    const [f, setF] = useState({
        shipping: c.shippingCents === null ? '' : centsToInput(c.shippingCents),
        tax_mode: c.taxMode,
        payout_providers: c.payoutProviders,
        checklist: Object.fromEntries(Object.keys(checklist).map((k) => [k, c.checklist[k] === true])) as Record<string, boolean>,
        terms: { en: c.terms.en ?? '', es: c.terms.es ?? '' },
        notes: c.notes ?? '',
    });
    const [reason, setReason] = useState('');
    const us = c.code === 'US';
    const done = Object.values(f.checklist).every(Boolean);
    const save = () =>
        router.put(
            `/admin/countries/${c.code}`,
            { ...f, shipping_cents: f.shipping.trim() === '' ? null : parseDollars(f.shipping), shipping: undefined },
            { preserveScroll: true },
        );
    const toggleProvider = (p: string) =>
        setF({ ...f, payout_providers: f.payout_providers.includes(p) ? f.payout_providers.filter((x) => x !== p) : [...f.payout_providers, p] });
    const rateStale = c.rate && new Date(c.rate.at).getTime() < Date.now() - staleDays * 86400000;

    if (c.sanctioned) {
        return (
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Ban className="size-5 text-red-700" /> {c.name}
                    </CardTitle>
                    <CardDescription>
                        Under comprehensive US sanctions (OFAC). It can never be opened, is never offered as an address, and nobody there can join the
                        waiting list. The same applies to the sanctioned regions of Ukraine (Crimea, Donetsk, Luhansk): staff check addresses there by
                        hand.
                    </CardDescription>
                </CardHeader>
            </Card>
        );
    }

    return (
        <div className="grid content-start gap-4">
            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center gap-3">
                        <Globe2 className="text-primary size-5" />
                        <CardTitle className="text-xl">{c.name}</CardTitle>
                        <Badge className={c.status === 'open' ? 'bg-emerald-700' : 'bg-slate-600'}>{c.status === 'open' ? 'Open' : 'Closed'}</Badge>
                        <span className="text-muted-foreground ml-auto text-sm">
                            {c.members} {c.members === 1 ? 'member' : 'members'} · {c.waiting} waiting · {c.currency}
                            {c.rate &&
                                !rateStale &&
                                ` · 1 USD ≈ ${(c.rate.micro / 1_000_000).toLocaleString('en-US', { maximumFractionDigits: 4 })} ${c.currency}`}
                        </span>
                    </div>
                    {c.openedAt && <CardDescription>Opened {formatDateTime(c.openedAt)}</CardDescription>}
                    {c.caution && (
                        <p className="mt-2 flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" /> {c.caution}
                        </p>
                    )}
                    {c.notes && c.notes.includes('automatically') && (
                        <p className="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">{c.notes}</p>
                    )}
                </CardHeader>
                {!us && (
                    <CardContent className="grid gap-5">
                        <section className="grid gap-2">
                            <h3 className="font-semibold">Checklist before opening</h3>
                            {Object.entries(checklist).map(([k, label]) => (
                                <label key={k} className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        checked={f.checklist[k]}
                                        onChange={(e) => setF({ ...f, checklist: { ...f.checklist, [k]: e.target.checked } })}
                                    />
                                    <span className="flex items-center gap-1.5">
                                        {f.checklist[k] ? (
                                            <CheckCircle2 className="size-4 text-emerald-700" />
                                        ) : (
                                            <Circle className="text-muted-foreground size-4" />
                                        )}{' '}
                                        {label}
                                    </span>
                                </label>
                            ))}
                        </section>

                        <section className="grid gap-3 sm:grid-cols-2">
                            <label className="grid gap-1 text-sm font-medium">
                                Shipping price for a Books Package (USD)
                                <Input
                                    inputMode="decimal"
                                    placeholder={`${centsToInput(defaultShippingCents)} (plan default)`}
                                    value={f.shipping}
                                    onChange={(e) => setF({ ...f, shipping: e.target.value })}
                                />
                                <span className="text-muted-foreground text-xs font-normal">
                                    Empty uses the comp plan&apos;s international rate ({formatCents(defaultShippingCents)}). Check Lulu&apos;s cost
                                    to this country first.
                                </span>
                            </label>
                            <fieldset className="grid gap-1 text-sm">
                                <legend className="mb-1 font-medium">Tax at checkout</legend>
                                <label className="flex items-start gap-2">
                                    <input
                                        type="radio"
                                        className="mt-1"
                                        checked={f.tax_mode === 'duties_notice'}
                                        onChange={() => setF({ ...f, tax_mode: 'duties_notice' })}
                                    />
                                    <span>No tax charged; the buyer is told import duties and taxes may be due on delivery</span>
                                </label>
                                <label className="flex items-start gap-2">
                                    <input
                                        type="radio"
                                        className="mt-1"
                                        checked={f.tax_mode === 'sales_tax'}
                                        onChange={() => setF({ ...f, tax_mode: 'sales_tax' })}
                                    />
                                    <span>Charge tax worked out by Avalara (only if CNG is registered to collect it here)</span>
                                </label>
                            </fieldset>
                        </section>

                        <fieldset className="grid gap-1 text-sm">
                            <legend className="mb-1 font-medium">Payouts work here through</legend>
                            {[
                                ['payquicker', 'PayQuicker (pays out in many currencies)'],
                                ['paymenture', 'Paymenture'],
                            ].map(([k, l]) => (
                                <label key={k} className="flex items-center gap-2">
                                    <input type="checkbox" checked={f.payout_providers.includes(k)} onChange={() => toggleProvider(k)} /> {l}
                                </label>
                            ))}
                            <span className="text-muted-foreground text-xs">
                                Members here whose provider is not checked see “Payouts are not available in your country yet” in their wallet.
                            </span>
                        </fieldset>

                        <section className="grid gap-2">
                            <h3 className="font-semibold">Extra terms members here must accept when joining (optional)</h3>
                            <p className="text-muted-foreground text-xs">
                                For example a cooling-off period or privacy consent this country requires. Members accept it with its own checkbox;
                                the version is recorded.
                                {c.termsVersion && ` Current version ${c.termsVersion}.`}
                            </p>
                            <div className="grid gap-2 lg:grid-cols-2">
                                {(['en', 'es'] as const).map((l) => (
                                    <textarea
                                        key={l}
                                        aria-label={`Terms ${l}`}
                                        placeholder={l === 'en' ? 'English' : 'Español'}
                                        className="rounded-md border px-3 py-2 text-sm"
                                        rows={4}
                                        value={f.terms[l]}
                                        onChange={(e) => setF({ ...f, terms: { ...f.terms, [l]: e.target.value } })}
                                    />
                                ))}
                            </div>
                        </section>

                        <label className="grid gap-1 text-sm font-medium">
                            Notes for staff
                            <textarea
                                className="rounded-md border px-3 py-2 text-sm font-normal"
                                rows={2}
                                value={f.notes}
                                onChange={(e) => setF({ ...f, notes: e.target.value })}
                            />
                        </label>

                        <div className="flex flex-wrap items-center gap-2 border-t pt-4">
                            <Button variant="outline" onClick={save}>
                                Save settings
                            </Button>
                            <Input
                                aria-label="Reason"
                                placeholder="Reason (kept in the audit log)"
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                                className="max-w-xs"
                            />
                            {c.status === 'open' ? (
                                <Button
                                    variant="destructive"
                                    disabled={reason.trim().length < 5}
                                    onClick={() => router.post(`/admin/countries/${c.code}/close`, { reason }, { preserveScroll: true })}
                                >
                                    Close to new members
                                </Button>
                            ) : (
                                <Button
                                    disabled={reason.trim().length < 5 || !done || !c.configured || f.payout_providers.length === 0}
                                    onClick={() => router.post(`/admin/countries/${c.code}/open`, { reason }, { preserveScroll: true })}
                                >
                                    Open {c.name}
                                    {c.waiting > 0 && ` and email ${c.waiting} waiting`}
                                </Button>
                            )}
                            {c.status !== 'open' && (!done || !c.configured) && (
                                <span className="text-muted-foreground text-xs">Tick every checklist item and save before opening.</span>
                            )}
                        </div>
                    </CardContent>
                )}
                {us && (
                    <CardContent className="text-muted-foreground text-sm">
                        The home market: always open, US shipping and sales tax from the comp plan and Avalara, and both payout providers.
                    </CardContent>
                )}
            </Card>
        </div>
    );
}
