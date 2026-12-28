import BuybackCard, { type Buyback } from '@/components/cng/buyback-card';
import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { RotateCcw, Search, ShieldAlert } from 'lucide-react';
import { useState } from 'react';

interface OrderInfo {
    id: number;
    reference: string;
    status: string;
    source: 'join' | 'one_time' | 'autoship';
    gateway: string | null;
    paidAt: string | null;
    totalCents: number;
    member: { id: number; name: string } | null;
    lines: { description: string; cents: number }[];
    taxCents: number;
    print: string | null;
    commissionsCents: number;
    cancellable: boolean;
}

interface Props {
    search: string;
    buyback: Buyback;
    order: OrderInfo | null;
    chargebacks: {
        id: number;
        reference: string;
        member: { id: number; name: string } | null;
        gateway: string;
        amountCents: number;
        feeCents: number;
        reason: string | null;
        at: string | null;
    }[];
    negativeBalances: { memberId: number; name: string; cents: number }[];
    recentReversals: { id: number; memberId: number; ref: string | null; detail: string | null; cents: number; at: string | null }[];
}

/** A8 · Refunds and clawbacks. */
export default function Refunds({ search, order, chargebacks, negativeBalances, recentReversals, buyback }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [q, setQ] = useState(search);

    return (
        <AppLayout breadcrumbs={[{ title: 'Refunds & clawbacks', href: '/admin/refunds' }]}>
            <Head title="Refunds & clawbacks" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Refunds &amp; clawbacks</h1>
                    <p className="text-muted-foreground text-sm">
                        One refund reverses the money, the sales tax, every level of commission, and any print job still waiting.
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <form
                    className="flex max-w-md gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/refunds', { ref: q }, { preserveState: true });
                    }}
                >
                    <Input placeholder="Order reference, e.g. BK-24001" value={q} onChange={(e) => setQ(e.target.value)} />
                    <Button type="submit" variant="outline">
                        <Search className="size-4" /> Find
                    </Button>
                </form>

                {search && !order && <p className="text-muted-foreground text-sm">No order with reference {search}.</p>}
                {order && <OrderPanel order={order} errors={errors} />}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShieldAlert className="size-4 text-red-600" /> Negative balances
                            </CardTitle>
                            <CardDescription>
                                Withdrawals are frozen for these members until their next commissions recover the balance.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {negativeBalances.length === 0 ? (
                                <p className="text-muted-foreground text-sm">None. Nobody owes commissions back.</p>
                            ) : (
                                <table className="w-full text-sm">
                                    <tbody>
                                        {negativeBalances.map((b) => (
                                            <tr key={b.memberId} className="border-t">
                                                <td className="py-1.5">
                                                    <Link href={`/admin/members?q=${b.memberId}`} className="underline-offset-2 hover:underline">
                                                        {b.name}
                                                    </Link>{' '}
                                                    <span className="text-muted-foreground">#{b.memberId}</span>
                                                </td>
                                                <td className="py-1.5 text-right font-medium text-red-700">{formatCents(b.cents)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Chargebacks</CardTitle>
                            <CardDescription>
                                Received automatically from NMI and Stripe, or recorded here. Each carries the chargeback fee.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {chargebacks.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No chargebacks.</p>
                            ) : (
                                <table className="w-full text-sm">
                                    <tbody>
                                        {chargebacks.map((c) => (
                                            <tr key={c.id} className="border-t align-top">
                                                <td className="py-1.5">
                                                    <span className="font-medium">{c.reference}</span> · {c.member?.name ?? '—'}
                                                    <span className="text-muted-foreground block text-xs">
                                                        {c.gateway.toUpperCase()} · {formatDateTime(c.at)} {c.reason && `· ${c.reason}`}
                                                    </span>
                                                </td>
                                                <td className="py-1.5 text-right">
                                                    {formatCents(c.amountCents)}
                                                    <span className="text-muted-foreground block text-xs">fee {formatCents(c.feeCents)}</span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Recent commission reversals</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {recentReversals.length === 0 ? (
                            <p className="text-muted-foreground text-sm">None yet.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <tbody>
                                    {recentReversals.map((r) => (
                                        <tr key={r.id} className="border-t">
                                            <td className="py-1.5">
                                                Member #{r.memberId} · {r.ref ?? '—'}
                                                <span className="text-muted-foreground block text-xs">{r.detail}</span>
                                            </td>
                                            <td className="text-muted-foreground py-1.5 text-xs">{formatDateTime(r.at)}</td>
                                            <td className="py-1.5 text-right text-red-700">{formatCents(r.cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                <BuybackCard b={buyback} />
            </div>
        </AppLayout>
    );
}

function OrderPanel({ order, errors }: { order: OrderInfo; errors: Record<string, string> }) {
    const [mode, setMode] = useState<'refund' | 'chargeback' | null>(null);
    const [reason, setReason] = useState('');
    const [cancel, setCancel] = useState(false);
    const [providerRef, setProviderRef] = useState('');
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const refundable = order.status === 'paid';
    const done = () => {
        setBusy(false);
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <div>
                    <CardTitle className="flex items-center gap-2">
                        {order.reference} <Badge variant="outline">{order.status.replace('_', ' ')}</Badge>
                    </CardTitle>
                    <CardDescription>
                        {order.member?.name ?? 'No member'} · {order.source.replace('_', '-')} · paid {formatDateTime(order.paidAt)} via{' '}
                        {(order.gateway ?? 'unknown').toUpperCase()}
                    </CardDescription>
                </div>
                <p className="text-2xl font-semibold">{formatCents(order.totalCents)}</p>
            </CardHeader>
            <CardContent className="grid gap-4">
                <div className="grid gap-4 md:grid-cols-2">
                    <table className="text-sm">
                        <tbody>
                            {order.lines.map((l, i) => (
                                <tr key={i} className="border-t">
                                    <td className="py-1">{l.description}</td>
                                    <td className="py-1 text-right">{formatCents(l.cents)}</td>
                                </tr>
                            ))}
                            <tr className="border-t">
                                <td className="py-1">Sales tax</td>
                                <td className="py-1 text-right">{formatCents(order.taxCents)}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div className="bg-muted/40 grid content-start gap-1 rounded-md p-3 text-sm">
                        <p className="font-medium">A refund will also:</p>
                        <p>• reverse {formatCents(order.commissionsCents)} of commissions across every level</p>
                        <p>• void the sales tax record with Avalara</p>
                        <p>• cancel the Lulu print job if it has not shipped (now: {order.print ?? 'no print job'})</p>
                    </div>
                </div>

                {mode === null && (
                    <div className="flex gap-2">
                        <Button disabled={!refundable} onClick={() => setMode('refund')}>
                            <RotateCcw className="size-4" /> Refund
                        </Button>
                        <Button variant="outline" disabled={!['paid', 'refunded'].includes(order.status)} onClick={() => setMode('chargeback')}>
                            Record a chargeback
                        </Button>
                    </div>
                )}

                {mode !== null && (
                    <div className="grid gap-3 rounded-lg border p-4 md:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="reason">Reason</Label>
                            <Input id="reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                            <InputError message={errors.reason} />
                            {mode === 'refund' && order.cancellable && (
                                <label className="flex items-start gap-2 text-sm">
                                    <input type="checkbox" className="mt-1" checked={cancel} onChange={(e) => setCancel(e.target.checked)} />
                                    <span>
                                        Also cancel the membership
                                        <span className="text-muted-foreground block text-xs">
                                            This is a join order within the 3-business-day cancellation window.
                                        </span>
                                    </span>
                                </label>
                            )}
                            {mode === 'chargeback' && (
                                <>
                                    <Label htmlFor="pref">Dispute reference (optional)</Label>
                                    <Input id="pref" value={providerRef} onChange={(e) => setProviderRef(e.target.value)} />
                                </>
                            )}
                        </div>
                        <div className="grid content-start gap-2">
                            {mode === 'refund' && <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />}
                            <div className="flex gap-2">
                                <Button
                                    disabled={busy || reason.trim().length < 5 || (mode === 'refund' && code.length !== 6)}
                                    variant={mode === 'refund' ? 'default' : 'destructive'}
                                    onClick={() => {
                                        setBusy(true);
                                        router.post(
                                            `/admin/refunds/${order.id}/${mode}`,
                                            mode === 'refund'
                                                ? { reason, cancel_membership: cancel, code }
                                                : { reason, provider_ref: providerRef || null },
                                            { preserveScroll: true, onFinish: done, onSuccess: () => setMode(null) },
                                        );
                                    }}
                                >
                                    {mode === 'refund' ? `Refund ${formatCents(order.totalCents)}` : 'Record chargeback'}
                                </Button>
                                <Button variant="ghost" onClick={() => setMode(null)}>
                                    Cancel
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
