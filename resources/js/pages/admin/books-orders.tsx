import AddressFields from '@/components/cng/address-fields';
import Pager, { rowNumber, type Paginated } from '@/components/cng/pager';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { emptyAddress, formatDateTime, type Address } from '@/types/commerce';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BookOpen, Check, FileUp, Search } from 'lucide-react';
import { Fragment, useState } from 'react';

interface OrderRow {
    id: number;
    reference: string;
    createdAt: string | null;
    member: { id: number; name: string } | null;
    source: 'join' | 'one_time' | 'autoship';
    totalCents: number;
    status: 'pending' | 'paid' | 'failed' | 'voided';
    taxStatus: 'none' | 'quoted' | 'committed' | 'failed';
    print: { status: string; jobId: string | null; tracking: string | null; problem: string | null } | null;
    shipTo: Address | null;
}

interface Props {
    orders: Paginated<OrderRow>;
    filter: string;
    search: string;
    stats: { ordersToday: number; retrying: number; printing: number; problems: number };
    product: { podPackageId: string | null; hasInterior: boolean; hasCover: boolean; printReady: boolean };
    canManage: boolean;
}

const filters = [
    ['all', 'All'],
    ['autoship', 'Auto-ship'],
    ['one_time', 'One-time'],
    ['join', 'First orders'],
    ['payment_failed', 'Payment failed'],
    ['print_problem', 'Print problem'],
] as const;

const sourceLabel = { join: 'First order', one_time: 'One-time', autoship: 'Auto-ship' } as const;
const printTone: Record<string, string> = { shipped: 'text-emerald-700', problem: 'text-red-700 font-semibold' };

/** A4 · Books orders and Lulu. */
export default function BooksOrders({ orders, filter, search, stats, product, canManage }: Props) {
    const { flash, auth } = usePage<SharedData>().props;
    const [q, setQ] = useState(search);
    const [fixing, setFixing] = useState<number | null>(null);
    const canFix = auth.capabilities.includes('orders.refund');

    const go = (params: Record<string, string>) =>
        router.get('/admin/books-orders', { filter, q, ...params }, { preserveState: true, preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Books orders & Lulu', href: '/admin/books-orders' },
            ]}
        >
            <Head title="Books orders & Lulu" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Books orders &amp; Lulu</h1>
                    <Badge variant="secondary">A4</Badge>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Paid today', stats.ordersToday, null],
                        ['Auto-ships retrying', stats.retrying, 'payment_failed'],
                        ['Printing', stats.printing, null],
                        ['Print problems', stats.problems, 'print_problem'],
                    ].map(([label, value, f]) => (
                        <button
                            key={label as string}
                            disabled={!f}
                            onClick={() => f && go({ filter: f as string })}
                            className={cn(
                                'bg-card rounded-xl border p-4 text-left',
                                f && 'hover:border-foreground/30',
                                label === 'Print problems' && (value as number) > 0 && 'border-red-300',
                            )}
                        >
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{label}</p>
                            <p className="text-2xl font-semibold tabular-nums">{value as number}</p>
                        </button>
                    ))}
                </div>

                <ProductCard product={product} canManage={canManage} />

                <Card>
                    <CardHeader className="gap-3">
                        <div className="flex flex-wrap gap-2">
                            {filters.map(([value, label]) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={filter === value ? 'default' : 'outline'}
                                    onClick={() => go({ filter: value })}
                                >
                                    {label}
                                </Button>
                            ))}
                        </div>
                        <form
                            className="flex max-w-md gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                go({ q });
                            }}
                        >
                            <Input placeholder="Order reference or member ID" value={q} onChange={(e) => setQ(e.target.value)} />
                            <Button type="submit" variant="outline">
                                <Search className="size-4" />
                            </Button>
                        </form>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {/* Spaced columns, one line per value, numbered rows (test observations). */}
                        <table className="w-full min-w-[1120px] text-sm [&_td]:pr-4 [&_td]:align-middle [&_th]:pr-4">
                            <thead className="text-muted-foreground border-b text-left text-xs uppercase">
                                <tr>
                                    <th className="w-10 py-2 font-semibold">#</th>
                                    <th className="py-2 font-semibold">Order</th>
                                    <th className="py-2 font-semibold">Date</th>
                                    <th className="py-2 font-semibold">Member</th>
                                    <th className="py-2 font-semibold">Type</th>
                                    <th className="py-2 text-right font-semibold">Total</th>
                                    <th className="py-2 pl-4 font-semibold">Payment</th>
                                    <th className="py-2 font-semibold">Tax</th>
                                    <th className="py-2 font-semibold">Printing</th>
                                    <th className="py-2 text-right font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {orders.data.length === 0 && (
                                    <tr>
                                        <td colSpan={10} className="text-muted-foreground py-6 text-center">
                                            No orders match.
                                        </td>
                                    </tr>
                                )}
                                {orders.data.map((o, i) => (
                                    <Fragment key={o.id}>
                                        <tr className="border-t">
                                            <td className="text-muted-foreground py-2 tabular-nums">{rowNumber(orders, i)}</td>
                                            <td className="py-2 font-mono text-xs whitespace-nowrap">{o.reference}</td>
                                            <td className="py-2 whitespace-nowrap">{formatDateTime(o.createdAt)}</td>
                                            <td className="py-2">
                                                {o.member ? (
                                                    <Link href={`/admin/members?q=${o.member.id}`} className="underline">
                                                        {o.member.name} ({o.member.id})
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="py-2 whitespace-nowrap">{sourceLabel[o.source]}</td>
                                            <td className="py-2 text-right tabular-nums">{formatCents(o.totalCents)}</td>
                                            <td className={cn('py-2 pl-4 whitespace-nowrap', o.status === 'failed' && 'text-red-700')}>
                                                {ORDER_STATUS[o.status] ?? readable(o.status)}
                                            </td>
                                            <td className={cn('py-2 whitespace-nowrap capitalize', o.taxStatus === 'failed' && 'text-red-700')}>
                                                {o.taxStatus}
                                            </td>
                                            <td className={cn('py-2', printTone[o.print?.status ?? ''])}>
                                                {o.print ? o.print.status.replace('_', ' ') : '—'}
                                                {o.print?.tracking && (
                                                    <a href={o.print.tracking} target="_blank" rel="noreferrer" className="ml-1 underline">
                                                        track
                                                    </a>
                                                )}
                                                {o.print?.problem && <p className="max-w-56 text-xs font-normal">{o.print.problem}</p>}
                                            </td>
                                            <td className="py-2 text-right whitespace-nowrap">
                                                {canFix && o.status === 'paid' && (
                                                    <Button asChild size="sm" variant="outline" className="mr-1">
                                                        <Link href={`/admin/refunds?ref=${encodeURIComponent(o.reference)}`}>Refund or cancel</Link>
                                                    </Button>
                                                )}
                                                {canFix && o.print?.status === 'problem' && (
                                                    <>
                                                        <Button size="sm" variant="outline" onClick={() => setFixing(fixing === o.id ? null : o.id)}>
                                                            Fix address
                                                        </Button>{' '}
                                                        <Button
                                                            size="sm"
                                                            onClick={() =>
                                                                router.post(
                                                                    `/admin/books-orders/${o.id}/resend`,
                                                                    { reason: 'Resend to Lulu' },
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            Resend to Lulu
                                                        </Button>
                                                    </>
                                                )}
                                            </td>
                                        </tr>
                                        {fixing === o.id && (
                                            <tr>
                                                <td colSpan={10} className="pb-4">
                                                    <FixAddress order={o} onDone={() => setFixing(null)} />
                                                </td>
                                            </tr>
                                        )}
                                    </Fragment>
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

/** The same words as the member's Books page, so both sides agree. */
const ORDER_STATUS: Record<string, string> = {
    pending: 'Pending',
    paid: 'Paid',
    failed: 'Declined',
    voided: 'Canceled',
    refunded: 'Refunded',
    charged_back: 'Disputed (chargeback)',
};

function ProductCard({ product, canManage }: { product: Props['product']; canManage: boolean }) {
    const form = useForm<{ pod_package_id: string; interior: File | null; cover: File | null }>({
        pod_package_id: product.podPackageId ?? '',
        interior: null,
        cover: null,
    });
    // After a save the file pickers empty and Save stays off until something changes (test observation).
    const [pickerKey, setPickerKey] = useState(0);
    const changed = form.data.pod_package_id.trim() !== (product.podPackageId ?? '') || form.data.interior !== null || form.data.cover !== null;
    const items = [
        ['Lulu spec code', product.podPackageId !== null],
        ['Interior PDF', product.hasInterior],
        ['Cover PDF', product.hasCover],
    ] as const;

    return (
        <Card className={cn(!product.printReady && 'border-amber-300')}>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <BookOpen className="size-4" /> The book Lulu prints
                    <Badge className={product.printReady ? 'bg-emerald-600' : 'bg-amber-500'}>
                        {product.printReady ? 'Ready to print' : 'Setup needed'}
                    </Badge>
                </CardTitle>
                <CardDescription>
                    Every paid Books order prints this book. Find the spec code (pod package ID) with Lulu&apos;s pricing calculator once you choose
                    trim size, paper, binding, and color; upload the print-ready interior and cover PDFs. Lulu downloads them through a private link
                    that expires.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <div className="flex flex-wrap gap-4 text-sm">
                    {items.map(([label, ok]) => (
                        <span key={label} className={cn('flex items-center gap-1', ok ? 'text-emerald-700' : 'text-muted-foreground')}>
                            <Check className={cn('size-4', !ok && 'opacity-30')} /> {label}
                        </span>
                    ))}
                </div>
                {canManage && (
                    <form
                        className="grid gap-3 md:grid-cols-4 md:items-end"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!changed) return;
                            form.post('/admin/books-product', {
                                forceFormData: true,
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.setData((d) => ({ ...d, interior: null, cover: null }));
                                    setPickerKey((k) => k + 1);
                                },
                            });
                        }}
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="pod">
                                Lulu spec code {product.podPackageId !== null && <span className="text-muted-foreground font-normal">(saved)</span>}
                            </Label>
                            <Input
                                id="pod"
                                placeholder="0600X0900BWSTDPB060UW444MXX"
                                value={form.data.pod_package_id}
                                onChange={(e) => form.setData('pod_package_id', e.target.value)}
                            />
                            <InputError message={form.errors.pod_package_id} />
                        </div>
                        {(['interior', 'cover'] as const).map((kind) => (
                            <div key={kind} className="grid gap-1.5">
                                <Label htmlFor={kind} className="capitalize">
                                    {kind} PDF
                                </Label>
                                <Input
                                    key={`${kind}-${pickerKey}`}
                                    id={kind}
                                    type="file"
                                    accept="application/pdf"
                                    onChange={(e) => form.setData(kind, e.target.files?.[0] ?? null)}
                                />
                                <InputError message={form.errors[kind]} />
                            </div>
                        ))}
                        <div className="grid gap-1">
                            <Button type="submit" disabled={form.processing || !changed}>
                                <FileUp className="size-4" /> Save book
                            </Button>
                            {!changed && <p className="text-muted-foreground text-xs">Change the spec code or choose a new PDF to save again.</p>}
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

function FixAddress({ order, onDone }: { order: OrderRow; onDone: () => void }) {
    const [address, setAddress] = useState<Address>(order.shipTo ?? emptyAddress());
    const [reason, setReason] = useState('');
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className="bg-muted/40 grid gap-3 rounded-lg border p-3 md:grid-cols-2">
            <AddressFields value={address} onChange={setAddress} errors={errors} />
            <div className="grid content-start gap-3">
                <Input
                    placeholder="Reason (e.g. Member confirmed the new address by email)"
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                />
                <InputError message={errors.reason} />
                <Button
                    onClick={() =>
                        router.put(
                            `/admin/books-orders/${order.id}/address`,
                            { ship_to: address, reason },
                            { preserveScroll: true, onSuccess: onDone },
                        )
                    }
                >
                    Save address
                </Button>
                <p className="text-muted-foreground text-xs">Then select Resend to Lulu. The change is recorded in the audit log.</p>
            </div>
        </div>
    );
}
