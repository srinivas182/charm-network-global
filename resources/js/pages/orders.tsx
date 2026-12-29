import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDate } from '@/types/commerce';
import { Head } from '@inertiajs/react';
import { BookOpen, CheckCircle2, ExternalLink, PackageCheck, Search, Shirt, Truck } from 'lucide-react';
import { useMemo, useState } from 'react';

export type TrackingState = 'preparing' | 'partly_shipped' | 'shipped' | 'out_for_delivery' | 'delivered' | 'problem' | 'canceled' | 'refunded';

interface Package {
    id: number;
    state: TrackingState;
    shipper: string | null;
    carrier: string | null;
    trackingNumber: string | null;
    trackingUrl: string | null;
    items: number;
    shippedAt: string | null;
    deliveredAt: string | null;
    updatedAt: string | null;
}

interface MyOrder {
    kind: 'clothing' | 'books';
    name: string;
    orderedAt: string | null;
    amountCents: number;
    state: TrackingState;
    countsForRank: boolean;
    packages: Package[];
}

interface CustomerOrder {
    name: string;
    orderedAt: string;
    amountCents: number;
    state: TrackingState;
    packages: number;
}

interface Props {
    mine: MyOrder[];
    customers: CustomerOrder[];
    counts: { all: number; onTheWay: number; delivered: number };
    labels: Record<TrackingState, string>;
    shopUrl: string;
}

const tone: Record<TrackingState, string> = {
    preparing: 'bg-slate-600',
    partly_shipped: 'bg-sky-700',
    shipped: 'bg-sky-700',
    out_for_delivery: 'bg-indigo-700',
    delivered: 'bg-emerald-700',
    problem: 'bg-amber-700',
    canceled: 'bg-zinc-500',
    refunded: 'bg-zinc-500',
};

const filters = [
    { key: 'all', label: 'All' },
    { key: 'on_the_way', label: 'On the way' },
    { key: 'delivered', label: 'Delivered' },
    { key: 'closed', label: 'Canceled or refunded' },
] as const;

type FilterKey = (typeof filters)[number]['key'];

const matches = (state: TrackingState, filter: FilterKey): boolean =>
    filter === 'all' ||
    (filter === 'delivered' && state === 'delivered') ||
    (filter === 'closed' && (state === 'canceled' || state === 'refunded')) ||
    (filter === 'on_the_way' && ['preparing', 'partly_shipped', 'shipped', 'out_for_delivery', 'problem'].includes(state));

/** Sprint 29g · My orders: every clothing and Books order, package by package. */
export default function Orders({ mine, customers, counts, labels, shopUrl }: Props) {
    const [tab, setTab] = useState<'mine' | 'customers'>('mine');
    const [filter, setFilter] = useState<FilterKey>('all');
    const [query, setQuery] = useState('');
    const q = query.trim().toLowerCase();

    const shownMine = useMemo(
        () => mine.filter((o) => matches(o.state, filter) && (q === '' || o.name.toLowerCase().includes(q))),
        [mine, filter, q],
    );
    const shownCustomers = useMemo(
        () => customers.filter((o) => matches(o.state, filter) && (q === '' || o.name.toLowerCase().includes(q))),
        [customers, filter, q],
    );

    const StateBadge = ({ state }: { state: TrackingState }) => <Badge className={tone[state]}>{__(labels[state])}</Badge>;

    return (
        <AppLayout breadcrumbs={[{ title: __('My orders'), href: '/orders' }]}>
            <Head title={__('My orders')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('My orders')}</h1>
                    <p className="text-muted-foreground text-sm">
                        {__('Track every clothing order from billyisaac.shop and every Books order, package by package.')}
                    </p>
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        { label: __('My orders'), value: counts.all, icon: PackageCheck },
                        { label: __('On the way'), value: counts.onTheWay, icon: Truck },
                        { label: __('Delivered'), value: counts.delivered, icon: CheckCircle2 },
                    ].map((s) => (
                        <Card key={s.label} className="py-4">
                            <CardContent className="flex items-center gap-3 px-4">
                                <s.icon className="text-muted-foreground size-5" aria-hidden />
                                <div>
                                    <p className="text-muted-foreground text-xs">{s.label}</p>
                                    <p className="text-xl font-semibold tabular-nums">{s.value}</p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <div className="bg-muted inline-flex rounded-lg p-1" role="tablist">
                        {[
                            { key: 'mine' as const, label: __('My orders'), n: mine.length },
                            { key: 'customers' as const, label: __('Customers through my link'), n: customers.length },
                        ].map((t) => (
                            <button
                                key={t.key}
                                role="tab"
                                aria-selected={tab === t.key}
                                onClick={() => setTab(t.key)}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    tab === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground',
                                )}
                            >
                                {t.label} ({t.n})
                            </button>
                        ))}
                    </div>
                    <div className="flex flex-wrap gap-1">
                        {filters.map((f) => (
                            <Button key={f.key} size="sm" variant={filter === f.key ? 'default' : 'outline'} onClick={() => setFilter(f.key)}>
                                {__(f.label)}
                            </Button>
                        ))}
                    </div>
                    <div className="relative ml-auto w-full sm:w-56">
                        <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" aria-hidden />
                        <Input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={__('Order number')}
                            className="pl-8"
                            aria-label={__('Order number')}
                        />
                    </div>
                </div>

                {tab === 'mine' ? (
                    shownMine.length === 0 ? (
                        <Card>
                            <CardContent className="text-muted-foreground py-8 text-center text-sm">
                                {mine.length === 0 ? (
                                    <>
                                        {__('No orders yet.')}{' '}
                                        <a href={shopUrl} target="_blank" rel="noreferrer" className="text-primary underline">
                                            {__('Shop clothing')}
                                        </a>
                                    </>
                                ) : (
                                    __('No orders match this filter.')
                                )}
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="flex flex-col gap-3">
                            {shownMine.map((o) => (
                                <Card key={`${o.kind}-${o.name}`}>
                                    <CardHeader className="pb-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {o.kind === 'clothing' ? (
                                                <Shirt className="size-4" aria-hidden />
                                            ) : (
                                                <BookOpen className="size-4" aria-hidden />
                                            )}
                                            <CardTitle className="text-base">
                                                {o.kind === 'clothing' ? __('Clothing order') : __('Books order')} {o.name}
                                            </CardTitle>
                                            <StateBadge state={o.state} />
                                            <span className="ml-auto text-sm tabular-nums">{formatCents(o.amountCents)}</span>
                                        </div>
                                        <CardDescription>
                                            {__('Ordered :date', { date: formatDate(o.orderedAt) })}
                                            {o.kind === 'clothing' && !o.countsForRank
                                                ? ` · ${__('bought before you joined; not counted for your clothing rank')}`
                                                : ''}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        {o.packages.length === 0 ? (
                                            <p className="text-muted-foreground text-sm">
                                                {o.state === 'preparing'
                                                    ? o.kind === 'clothing'
                                                        ? __('The supplier is preparing your order. You will get an alert when a package ships.')
                                                        : __('Lulu is printing your book. You will get an alert when it ships.')
                                                    : __('No package was shipped for this order.')}
                                            </p>
                                        ) : (
                                            <ul className="flex flex-col gap-3">
                                                {o.packages.map((p, i) => (
                                                    <li key={p.id} className="rounded-lg border p-3">
                                                        <div className="flex flex-wrap items-center gap-2 text-sm">
                                                            <span className="font-medium">{__('Package :n', { n: i + 1 })}</span>
                                                            <StateBadge state={p.state} />
                                                            {p.shipper && (
                                                                <span className="text-muted-foreground">
                                                                    {__('from :shipper', { shipper: p.shipper })}
                                                                </span>
                                                            )}
                                                            {p.items > 0 && (
                                                                <span className="text-muted-foreground">
                                                                    · {__(':count items', { count: p.items })}
                                                                </span>
                                                            )}
                                                            {p.trackingUrl && (
                                                                <a
                                                                    href={p.trackingUrl}
                                                                    target="_blank"
                                                                    rel="noreferrer noopener"
                                                                    className="text-primary ml-auto inline-flex items-center gap-1 font-medium underline"
                                                                >
                                                                    {__('Track package')} <ExternalLink className="size-3.5" aria-hidden />
                                                                </a>
                                                            )}
                                                        </div>
                                                        <Steps state={p.state} />
                                                        <p className="text-muted-foreground mt-2 text-xs">
                                                            {[
                                                                p.carrier,
                                                                p.trackingNumber && __('Tracking :number', { number: p.trackingNumber }),
                                                                p.shippedAt && __('Shipped :date', { date: formatDate(p.shippedAt) }),
                                                                p.deliveredAt && __('Delivered :date', { date: formatDate(p.deliveredAt) }),
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}
                                                        </p>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Customers through my link')}</CardTitle>
                            <CardDescription>
                                {__(
                                    'Delivery status only. Customers track their own packages from Shopify’s emails; their address and tracking stay private.',
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {shownCustomers.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{__('No customer orders through your link yet.')}</p>
                            ) : (
                                <ul className="divide-y text-sm">
                                    {shownCustomers.map((o) => (
                                        <li key={o.name} className="flex flex-wrap items-center gap-3 py-2">
                                            <span className="font-medium">{o.name}</span>
                                            <span className="text-muted-foreground">{formatDate(o.orderedAt)}</span>
                                            <StateBadge state={o.state} />
                                            <span className="ml-auto tabular-nums">{formatCents(o.amountCents)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}

/** Shipped → Out for delivery → Delivered, for one package. */
function Steps({ state }: { state: TrackingState }) {
    const order: TrackingState[] = ['shipped', 'out_for_delivery', 'delivered'];
    const reached = state === 'problem' ? 1 : order.indexOf(state) + 1;
    const names = [__('Shipped'), __('Out for delivery'), __('Delivered')];

    return (
        <ol className="mt-3 grid grid-cols-3 gap-1" aria-label={__('Delivery progress')}>
            {names.map((name, i) => (
                <li key={name} className="flex flex-col gap-1">
                    <span
                        className={cn(
                            'h-1.5 rounded-full',
                            i < reached ? (state === 'problem' && i === reached - 1 ? 'bg-amber-600' : 'bg-emerald-600') : 'bg-muted',
                        )}
                    />
                    <span className={cn('text-xs', i < reached ? 'text-foreground' : 'text-muted-foreground')}>{name}</span>
                </li>
            ))}
        </ol>
    );
}
