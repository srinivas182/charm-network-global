import Pager, { rowNumber, type Paginated } from '@/components/cng/pager';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type TrackingState } from '@/pages/orders';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ExternalLink, Search, Truck, X } from 'lucide-react';
import { useState } from 'react';

interface OrderRow {
    id: number;
    name: string;
    orderedAt: string;
    email: string | null;
    buyer: { id: number; name: string } | null;
    credited: { id: number; name: string } | null;
    attribution: 'member_email' | 'cart_ref' | 'assigned' | 'none';
    ref: string | null;
    volumeCents: number;
    status: 'paid' | 'cancelled';
    rankAfter: number | null;
    excludedCents: number;
    vendors: string[];
    tracking: TrackingState;
    packages: {
        id: number;
        state: TrackingState;
        shipper: string | null;
        carrier: string | null;
        trackingNumber: string | null;
        trackingUrl: string | null;
        shippedAt: string | null;
    }[];
}

interface Props {
    orders: Paginated<OrderRow>;
    filter: 'all' | 'unlinked' | 'late';
    search: string;
    connected: boolean;
    stats: {
        syncedToday: number;
        volumeTodayCents: number;
        unlinked: number;
        lastReconciliation: { at: string; checked: number; applied: number } | null;
    };
    late: { late: number; problems: number; days: number; bySupplier: { supplier: string; late: number }[] };
    labels: Record<TrackingState, string>;
}

const how: Record<OrderRow['attribution'], string> = {
    member_email: 'Member’s own order (email)',
    cart_ref: 'Member link on the cart',
    assigned: 'Assigned by staff',
    none: 'Needs member link',
};

/** A5 · Shopify clothing orders. */
export default function ShopifyOrders({ orders, filter, search, connected, stats, late, labels }: Props) {
    const { flash, auth } = usePage<SharedData>().props;
    const [q, setQ] = useState(search);
    const [assigning, setAssigning] = useState<number | null>(null);
    const canAssign = auth.capabilities.includes('orders.refund');
    const go = (params: Record<string, string>) =>
        router.get('/admin/shopify-orders', { filter, q, ...params }, { preserveState: true, preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Shopify clothing orders', href: '/admin/shopify-orders' },
            ]}
        >
            <Head title="Shopify clothing orders" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Shopify clothing orders</h1>
                    <Badge variant="secondary">A5</Badge>
                </div>
                {!connected && (
                    <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        Shopify is not connected yet. Follow the guide under{' '}
                        <Link href="/admin/integrations#shopify" className="underline">
                            Integrations → Shopify
                        </Link>
                        .
                    </p>
                )}
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Synced today', String(stats.syncedToday)],
                        ['Clothing volume today', formatCents(stats.volumeTodayCents)],
                        ['Orders without a member', String(stats.unlinked)],
                        [
                            'Last nightly check',
                            stats.lastReconciliation
                                ? `${formatDateTime(stats.lastReconciliation.at)} · ${stats.lastReconciliation.checked} checked`
                                : 'Not run yet',
                        ],
                    ].map(([label, value]) => (
                        <div
                            key={label}
                            className={cn(
                                'bg-card rounded-xl border p-4',
                                label === 'Orders without a member' && stats.unlinked > 0 && 'border-amber-300',
                            )}
                        >
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{label}</p>
                            <p className="text-xl font-semibold tabular-nums">{value}</p>
                        </div>
                    ))}
                </div>

                {(late.late > 0 || late.problems > 0) && (
                    <div className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100">
                        <p className="flex items-center gap-2 font-semibold">
                            <Truck className="size-4" aria-hidden /> Late shipments: {late.late} paid order{late.late === 1 ? '' : 's'} not fully
                            shipped after {late.days} days
                            {late.problems > 0 ? ` · ${late.problems} package${late.problems === 1 ? '' : 's'} with a delivery problem` : ''}
                        </p>
                        {late.bySupplier.length > 0 && (
                            <p className="mt-1">
                                By supplier: {late.bySupplier.map((s) => `${s.supplier} ${s.late}`).join(' · ')}.{' '}
                                <button className="underline" onClick={() => go({ filter: 'late' })}>
                                    Show late orders
                                </button>
                            </p>
                        )}
                    </div>
                )}

                <Card>
                    <CardHeader className="gap-3">
                        <div className="flex flex-wrap gap-2">
                            <Button size="sm" variant={filter === 'all' ? 'default' : 'outline'} onClick={() => go({ filter: 'all' })}>
                                All orders
                            </Button>
                            <Button size="sm" variant={filter === 'unlinked' ? 'default' : 'outline'} onClick={() => go({ filter: 'unlinked' })}>
                                Needs member link ({stats.unlinked})
                            </Button>
                            <Button size="sm" variant={filter === 'late' ? 'default' : 'outline'} onClick={() => go({ filter: 'late' })}>
                                Late shipments ({late.late})
                            </Button>
                        </div>
                        <form
                            className="flex max-w-md gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                go({ q });
                            }}
                        >
                            <Input placeholder="Order number (#1042) or email" value={q} onChange={(e) => setQ(e.target.value)} />
                            <Button type="submit" variant="outline">
                                <Search className="size-4" />
                            </Button>
                            {(q !== '' || filter !== 'all') && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setQ('');
                                        router.get('/admin/shopify-orders');
                                    }}
                                >
                                    <X className="size-4" /> Clear
                                </Button>
                            )}
                        </form>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[1240px] text-sm [&_td]:pr-4 [&_th]:pr-4">
                            <thead className="text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="w-10 py-2 font-semibold">#</th>
                                    <th className="py-2 font-semibold">Order</th>
                                    <th className="py-2 font-semibold">Date</th>
                                    <th className="py-2 font-semibold">Buyer</th>
                                    <th className="py-2 font-semibold">Credited to</th>
                                    <th className="py-2 font-semibold">How</th>
                                    <th className="py-2 text-right font-semibold">Clothing volume</th>
                                    <th className="py-2 pl-4 font-semibold">Buyer rank</th>
                                    <th className="py-2 font-semibold">Shipping</th>
                                    <th className="py-2 text-right font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.data.length === 0 && (
                                    <tr>
                                        <td colSpan={10} className="text-muted-foreground py-6 text-center">
                                            No orders yet.
                                        </td>
                                    </tr>
                                )}
                                {orders.data.map((o, i) => (
                                    <tr key={o.id} className="border-t align-top">
                                        <td className="text-muted-foreground py-2 tabular-nums">{rowNumber(orders, i)}</td>
                                        <td className="py-2 font-medium whitespace-nowrap">{o.name}</td>
                                        <td className="py-2 whitespace-nowrap">{formatDateTime(o.orderedAt)}</td>
                                        <td className="py-2">
                                            {o.buyer ? (
                                                `${o.buyer.name} (${o.buyer.id})`
                                            ) : (
                                                <span className="text-muted-foreground break-all">Retail · {o.email ?? '—'}</span>
                                            )}
                                        </td>
                                        <td className="py-2">{o.credited ? `${o.credited.name} (${o.credited.id})` : '—'}</td>
                                        <td className={cn('py-2', o.attribution === 'none' && 'font-semibold text-amber-700')}>
                                            {how[o.attribution]}
                                            {o.ref && o.attribution !== 'member_email' && (
                                                <span className="text-muted-foreground block text-xs">ref {o.ref}</span>
                                            )}
                                        </td>
                                        <td
                                            className={cn(
                                                'py-2 text-right tabular-nums',
                                                o.status === 'cancelled' && 'text-muted-foreground line-through',
                                            )}
                                        >
                                            {formatCents(o.volumeCents)}
                                            {o.excludedCents > 0 && (
                                                <span className="text-muted-foreground block text-xs">
                                                    +{formatCents(o.excludedCents)} protection, not counted
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-2 pl-4">{o.rankAfter ? `CP${o.rankAfter}` : '—'}</td>
                                        <td className="py-2">
                                            <span className="font-medium">{labels[o.tracking]}</span>
                                            {o.packages.map((p, n) => (
                                                <span key={p.id} className="text-muted-foreground block text-xs">
                                                    {n + 1}. {[p.shipper, p.carrier, p.trackingNumber].filter(Boolean).join(' · ') || labels[p.state]}{' '}
                                                    {p.trackingUrl && (
                                                        <a
                                                            href={p.trackingUrl}
                                                            target="_blank"
                                                            rel="noreferrer noopener"
                                                            className="text-primary inline-flex items-center underline"
                                                        >
                                                            track <ExternalLink className="ml-0.5 size-3" aria-hidden />
                                                        </a>
                                                    )}
                                                </span>
                                            ))}
                                            {o.packages.length === 0 && o.vendors.length > 0 && (
                                                <span className="text-muted-foreground block text-xs">{o.vendors.join(', ')}</span>
                                            )}
                                        </td>
                                        <td className="py-2 text-right">
                                            {canAssign && !o.buyer && (
                                                <Button size="sm" variant="outline" onClick={() => setAssigning(assigning === o.id ? null : o.id)}>
                                                    {o.credited ? 'Reassign' : 'Assign'}
                                                </Button>
                                            )}
                                            {assigning === o.id && <Assign order={o} onDone={() => setAssigning(null)} />}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <Pager page={orders} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Assign({ order, onDone }: { order: OrderRow; onDone: () => void }) {
    const [memberId, setMemberId] = useState('');
    const [reason, setReason] = useState('');
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className="mt-2 grid w-72 gap-2 text-left">
            <Input inputMode="numeric" placeholder="Member ID" value={memberId} onChange={(e) => setMemberId(e.target.value.replace(/\D/g, ''))} />
            <Input placeholder="Reason and evidence" value={reason} onChange={(e) => setReason(e.target.value)} />
            <InputError message={errors.member_id ?? errors.reason} />
            <Button
                size="sm"
                onClick={() =>
                    router.post(
                        `/admin/shopify-orders/${order.id}/assign`,
                        { member_id: memberId, reason },
                        { preserveScroll: true, onSuccess: onDone },
                    )
                }
            >
                Credit order {order.name}
            </Button>
        </div>
    );
}
