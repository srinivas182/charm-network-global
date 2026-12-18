import Pager, { rowNumber, type Paginated } from '@/components/cng/pager';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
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
}

interface Props {
    orders: Paginated<OrderRow>;
    filter: 'all' | 'unlinked';
    search: string;
    connected: boolean;
    stats: {
        syncedToday: number;
        volumeTodayCents: number;
        unlinked: number;
        lastReconciliation: { at: string; checked: number; applied: number } | null;
    };
}

const how: Record<OrderRow['attribution'], string> = {
    member_email: 'Member’s own order (email)',
    cart_ref: 'Member link on the cart',
    assigned: 'Assigned by staff',
    none: 'Needs member link',
};

/** A5 · Shopify clothing orders. */
export default function ShopifyOrders({ orders, filter, search, connected, stats }: Props) {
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

                <Card>
                    <CardHeader className="gap-3">
                        <div className="flex flex-wrap gap-2">
                            <Button size="sm" variant={filter === 'all' ? 'default' : 'outline'} onClick={() => go({ filter: 'all' })}>
                                All orders
                            </Button>
                            <Button size="sm" variant={filter === 'unlinked' ? 'default' : 'outline'} onClick={() => go({ filter: 'unlinked' })}>
                                Needs member link ({stats.unlinked})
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
                        <table className="w-full min-w-[1040px] text-sm [&_td]:pr-4 [&_th]:pr-4">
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
                                    <th className="py-2 text-right font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.data.length === 0 && (
                                    <tr>
                                        <td colSpan={9} className="text-muted-foreground py-6 text-center">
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
                                        </td>
                                        <td className="py-2 pl-4">{o.rankAfter ? `CP${o.rankAfter}` : '—'}</td>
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
