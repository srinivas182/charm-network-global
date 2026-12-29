import RetailBonusTracker, { type RetailTracker } from '@/components/cng/retail-bonus-tracker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDate, formatDateTime, type MemberStatusInfo } from '@/types/commerce';
import { Head, Link } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Gift, LogIn, Tag, X } from 'lucide-react';
import { useState } from 'react';

interface OrderRow {
    name: string;
    orderedAt: string;
    volumeCents: number;
    status: 'paid' | 'cancelled';
}

interface Props {
    me: MemberStatusInfo;
    brackets: { rank: number; minCents: number; maxCents: number | null }[];
    ownOrders: OrderRow[];
    retailOrders: OrderRow[];
    store: { account: string; email: string | null; ready: boolean };
    retailBonus: { percent: number; pendingCents: number; nextReleaseOn: string | null; paidCents: number };
    discount: { code: string | null; percent: number };
    retailTracker: RetailTracker;
}

/** D7 · Shop clothing and share the collection. */
export default function Shop({ me, brackets, ownOrders, retailOrders, store, retailBonus, discount, retailTracker }: Props) {
    const [copied, setCopied] = useState(false);
    const cycle = me.cycle;
    const spend = cycle?.clothingCents ?? 0;
    const checks = [
        { ok: me.status === 'active', label: __('Active this cycle (Books purchase)'), fix: { href: '/books', text: __('Buy Books') } },
        // Sprint 25b · only plans before 23 Dec 2026 needed auto-ship for clothing.
        ...(me.clothingNeedsAutoship
            ? [{ ok: me.autoship !== null, label: __('Books auto-ship switched on'), fix: { href: '/books', text: __('Turn on') } }]
            : []),
        {
            ok: spend >= me.clothingMinimumCents,
            label: __('Your own clothing this cycle over :clothingMinimum', { clothingMinimum: formatCents(me.clothingMinimumCents - 1) }),
            fix: null,
        },
    ];

    const copy = async () => {
        await navigator.clipboard.writeText(me.shopLink);
        setCopied(true);
    };

    return (
        <AppLayout breadcrumbs={[{ title: __('Shop clothing'), href: '/shop' }]}>
            <Head title={__('Shop clothing')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Shop clothing')}</h1>
                    <Badge className={me.clothingQualified ? 'bg-emerald-700' : 'bg-slate-600'}>
                        {me.clothingQualified ? __('Earning on clothing') : __('Not earning on clothing yet')}
                    </Badge>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Your clothing rank this cycle')}</CardTitle>
                            <CardDescription>
                                {cycle?.cpRank ? `CP${cycle.cpRank}` : __('Not ranked')} · {formatCents(spend)} {__('of your own clothing.')}
                                {cycle?.nextRank &&
                                    __(' :need more reaches CP:rank.', {
                                        need: formatCents(cycle.nextRank.needCents),
                                        rank: cycle.nextRank.rank,
                                    })}{' '}
                                {__('Buying more mid-cycle moves you up straight away; your cycle date never changes.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-2">
                            {checks.map((c) => (
                                <div key={__(c.label)} className="flex items-center gap-2 text-sm">
                                    {c.ok ? <Check className="size-4 text-emerald-600" /> : <X className="size-4 text-slate-400" />}
                                    <span className={cn(!c.ok && 'text-muted-foreground')}>{__(c.label)}</span>
                                    {!c.ok && c.fix && (
                                        <Link href={c.fix.href} className="ml-auto text-xs underline">
                                            {__(c.fix.text)}
                                        </Link>
                                    )}
                                </div>
                            ))}
                            <div className="mt-2 flex gap-1" aria-label={__('Clothing ranks')}>
                                {brackets.map((b) => (
                                    <div
                                        key={b.rank}
                                        title={`CP${b.rank}: ${formatCents(b.minCents)}${b.maxCents ? ` – ${formatCents(b.maxCents)}` : '+'}`}
                                        className={cn(
                                            'flex h-7 flex-1 items-center justify-center rounded text-[10px] font-semibold',
                                            cycle?.cpRank && b.rank <= cycle.cpRank ? 'bg-[#990000] text-white' : 'bg-muted text-muted-foreground',
                                        )}
                                    >
                                        {b.rank}
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Share the collection')}</CardTitle>
                            <CardDescription>
                                {__(
                                    "Customers who shop through your link are credited to you for 30 days, unless they later open another member's link (the latest link wins).",
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <p className="bg-muted rounded-md px-3 py-2 font-mono text-sm break-all">{me.shopLink}</p>
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" onClick={copy}>
                                    <Copy className="size-4" /> {copied ? __('Copied') : __('Copy shop link')}
                                </Button>
                                <Button asChild className="bg-[#990000] hover:bg-[#7a0000]">
                                    <a href={me.shopLink} target="_blank" rel="noreferrer">
                                        <ExternalLink className="size-4" /> {__('Shop billyisaac.shop')}
                                    </a>
                                </Button>
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {__('Use the same email as your CNG account when you shop, so your own orders count for your rank.')}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card className="border-emerald-200 bg-gradient-to-br from-emerald-50/70 to-white dark:border-emerald-900 dark:from-emerald-950/40 dark:to-neutral-900">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Gift className="size-4 text-emerald-700" aria-hidden /> {__('Month-end retail bonus')}
                            </CardTitle>
                            <CardDescription>
                                {retailBonus.percent > 0
                                    ? __(
                                          ':percent% of every clothing order your customers place through your link or website, added to your wallet on the last day of the month. No team needed.',
                                          { percent: retailBonus.percent },
                                      )
                                    : __('The retail bonus is switched off at the moment.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{__('Waiting for month end')}</p>
                                <p className="text-2xl font-bold text-emerald-700 tabular-nums">{formatCents(retailBonus.pendingCents)}</p>
                                {retailBonus.nextReleaseOn && (
                                    <p className="text-muted-foreground text-xs">
                                        {__('Next: :date', { date: formatDate(retailBonus.nextReleaseOn) })}
                                    </p>
                                )}
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{__('Added to your wallet')}</p>
                                <p className="text-2xl font-bold tabular-nums">{formatCents(retailBonus.paidCents)}</p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Tag className="size-4 text-[#990000]" aria-hidden />{' '}
                                {__('Your :percent% member price', { percent: discount.percent })}
                            </CardTitle>
                            <CardDescription>
                                {discount.code
                                    ? __(
                                          'Your link applies code :code automatically: your customers save :percent%, and so do you when you shop through it. There is no public discount on the store.',
                                          { code: discount.code, percent: discount.percent },
                                      )
                                    : __('Your personal discount code is being set up in the store.')}
                            </CardDescription>
                        </CardHeader>
                        {discount.code && (
                            <CardContent>
                                <p className="bg-muted inline-block rounded-md px-3 py-1.5 font-mono text-sm font-semibold">{discount.code}</p>
                            </CardContent>
                        )}
                    </Card>
                </div>

                <Card>
                    <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <LogIn className="size-4 text-[#990000]" aria-hidden /> {__('Your store account')}
                            </CardTitle>
                            <CardDescription>
                                {store.ready
                                    ? __(
                                          'You are a member customer in the Billy Isaac store. Sign in with :email; Shopify emails you a 6-digit code, no password needed.',
                                          {
                                              email: store.email ?? '',
                                          },
                                      )
                                    : __('Your store account is being set up. Until then you can still shop as a guest with :email.', {
                                          email: store.email ?? '',
                                      })}
                            </CardDescription>
                        </div>
                        <Button asChild variant="outline" className="min-h-11 shrink-0">
                            <a href={store.account} target="_blank" rel="noreferrer">
                                <ExternalLink className="size-4" /> {__('Sign in to the store')}
                            </a>
                        </Button>
                    </CardHeader>
                </Card>

                <div className="grid gap-4 lg:grid-cols-2">
                    {[
                        { title: __('My clothing orders this cycle'), rows: ownOrders, empty: __('No clothing orders yet this cycle.') },
                        { title: __('Customers through my link'), rows: retailOrders, empty: __('No customer orders through your link yet.') },
                    ].map((block) => (
                        <Card key={__(block.title)}>
                            <CardHeader>
                                <CardTitle className="flex items-center justify-between gap-2 text-base">
                                    {__(block.title)}
                                    <Link href="/orders" className="text-primary text-sm font-normal underline">
                                        {__('Track orders')}
                                    </Link>
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {block.rows.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">{block.empty}</p>
                                ) : (
                                    <ul className="divide-y text-sm">
                                        {block.rows.map((o) => (
                                            <li key={o.name} className="flex justify-between gap-3 py-2">
                                                <span>
                                                    {o.name} · {formatDateTime(o.orderedAt)}
                                                </span>
                                                <span
                                                    className={cn('tabular-nums', o.status === 'cancelled' && 'text-muted-foreground line-through')}
                                                >
                                                    {formatCents(o.volumeCents)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
                <RetailBonusTracker data={retailTracker} />
            </div>
        </AppLayout>
    );
}
