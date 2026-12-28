import AutoPayoutsCard, { type AutoPayouts } from '@/components/cng/auto-payouts-card';
import LiabilitiesCard, { type Liabilities } from '@/components/cng/liabilities-card';
import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { statusLabel as readable } from '@/lib/status-label';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Banknote, RefreshCw } from 'lucide-react';
import { useState } from 'react';

interface Props {
    provider: 'paymenture' | 'payquicker';
    sender: string | null;
    mode: 'test' | 'sandbox' | 'live' | 'off';
    owed: { heldCents: number; availableCents: number; paidOutCents: number };
    draft: {
        id: number;
        count: number;
        totalCents: number;
        preparedAt: string | null;
        items: { memberId: number; name: string; cents: number; account: string }[];
    } | null;
    blocked: { memberId: number; name: string; cents: number; reasons: string[] }[];
    auto: AutoPayouts;
    liabilities: Liabilities;
    needsCheck: { id: number; memberId: number; name: string; cents: number; note: string }[];
    batches: {
        id: number;
        provider: string;
        status: string;
        count: number;
        totalCents: number;
        paid: number;
        failed: number;
        funding: string | null;
        approvedAt: string | null;
        automatic: boolean;
    }[];
}

const providerName = { paymenture: 'Paymenture', payquicker: 'PayQuicker' } as const;

/** A7 · Escrow and payouts. */
export default function Payouts({ provider, sender, mode, owed, draft, blocked, auto, liabilities, needsCheck, batches }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [funding, setFunding] = useState('');
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);
    const testMode = sender === 'test';

    return (
        <AppLayout breadcrumbs={[{ title: 'Escrow & payouts', href: '/admin/payouts' }]}>
            <Head title="Escrow & payouts" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Escrow &amp; payouts</h1>
                        <p className="text-muted-foreground text-sm">
                            Payouts go through <strong>{providerName[provider]}</strong>. Change it in{' '}
                            <Link href="/admin/integrations" className="underline">
                                Connections
                            </Link>
                            .
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        disabled={busy}
                        onClick={() =>
                            router.post(
                                '/admin/payouts/prepare',
                                {},
                                { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                            )
                        }
                    >
                        <RefreshCw className="size-4" /> Prepare today's batch
                    </Button>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {sender === null && (
                    <p className="flex gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" /> {providerName[provider]} is not connected yet, so batches cannot be sent.
                    </p>
                )}
                {mode === 'sandbox' && (
                    <p className="flex gap-2 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" /> {providerName[provider]} sandbox: payouts go to the sandbox with test
                        money. Switch to the Live keys on Integrations (A15) to pay real money.
                    </p>
                )}
                {testMode && (
                    <p className="flex gap-2 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" /> Test mode: payouts are simulated. No money moves until{' '}
                        {providerName[provider]}'s API is connected.
                    </p>
                )}

                {needsCheck.length > 0 && (
                    <Card className="border-amber-300">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <AlertTriangle className="size-4 text-amber-600" /> Payouts to check with {providerName[provider]}
                            </CardTitle>
                            <CardDescription>
                                A retry was refused, so the first attempt may already have been paid. The money stays out of the wallet until you
                                check the payment in the provider's portal.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <table className="w-full text-sm">
                                <tbody>
                                    {needsCheck.map((p) => (
                                        <ResolveRow key={p.id} p={p} errors={errors} />
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        ['In the 13-day hold', owed.heldCents, 'Earned, not yet released'],
                        ['Owed to members now', owed.availableCents, 'Released, net of any negative balances'],
                        ['Paid out to date', owed.paidOutCents, 'Across every batch'],
                    ].map(([label, cents, note]) => (
                        <Card key={label as string}>
                            <CardHeader>
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{label}</CardDescription>
                                <CardTitle className="text-2xl">{formatCents(cents as number)}</CardTitle>
                                <p className="text-muted-foreground text-xs">{note}</p>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <AutoPayoutsCard auto={auto} errors={errors} />

                <LiabilitiesCard l={liabilities} />

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Banknote className="size-4" /> Draft batch
                        </CardTitle>
                        <CardDescription>
                            {draft
                                ? `Prepared ${formatDateTime(draft.preparedAt)}. Amounts are checked again at approval.`
                                : 'No draft. It is prepared every morning, or press “Prepare today’s batch”.'}
                        </CardDescription>
                    </CardHeader>
                    {draft && (
                        <CardContent className="grid gap-4">
                            {draft.items.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Nobody is ready to be paid.</p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground text-left text-xs">
                                        <tr>
                                            <th className="py-1">Member</th>
                                            <th>Account</th>
                                            <th className="text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {draft.items.map((i) => (
                                            <tr key={i.memberId} className="border-t">
                                                <td className="py-1.5">
                                                    {i.name} <span className="text-muted-foreground">#{i.memberId}</span>
                                                </td>
                                                <td className="font-mono text-xs">{i.account}</td>
                                                <td className="text-right">{formatCents(i.cents)}</td>
                                            </tr>
                                        ))}
                                        <tr className="border-t font-semibold">
                                            <td className="py-1.5">{draft.count} payout(s)</td>
                                            <td />
                                            <td className="text-right">{formatCents(draft.totalCents)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            )}
                            {draft.count > 0 && (
                                <div className="grid gap-3 rounded-lg border p-4 md:grid-cols-2">
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="funding">Funding reference</Label>
                                        <Input
                                            id="funding"
                                            placeholder="Wire or transfer reference that funded this batch"
                                            value={funding}
                                            onChange={(e) => setFunding(e.target.value)}
                                        />
                                        <InputError message={errors.funding_reference} />
                                        <p className="text-muted-foreground text-xs">
                                            Fund the {providerName[provider]} account first, then approve. Each payout is written to the ledger as it
                                            is sent.
                                        </p>
                                    </div>
                                    <div className="grid content-start gap-2">
                                        <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                                        <Button
                                            disabled={busy || funding.trim().length < 3 || code.length !== 6 || sender === null}
                                            onClick={() =>
                                                router.post(
                                                    `/admin/payouts/${draft.id}/approve`,
                                                    { funding_reference: funding, code },
                                                    {
                                                        preserveScroll: true,
                                                        onStart: () => setBusy(true),
                                                        onFinish: () => setBusy(false),
                                                        onSuccess: () => {
                                                            setFunding('');
                                                            setCode('');
                                                        },
                                                    },
                                                )
                                            }
                                        >
                                            Approve and send {formatCents(draft.totalCents)}
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    )}
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Blocked from this batch</CardTitle>
                        <CardDescription>
                            Members with money waiting who cannot be paid yet, and why. They are told the same on their wallet page.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {blocked.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nobody is blocked.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <tbody>
                                    {blocked.map((b) => (
                                        <tr key={b.memberId} className="border-t align-top">
                                            <td className="py-1.5">
                                                {b.name} <span className="text-muted-foreground">#{b.memberId}</span>
                                            </td>
                                            <td className="py-1.5">
                                                <div className="flex flex-wrap gap-1">
                                                    {b.reasons.map((r) => (
                                                        <Badge key={r} variant="outline" className="border-amber-300 text-amber-800">
                                                            {r}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            </td>
                                            <td className="py-1.5 text-right">{formatCents(b.cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Batch history and reconciliation</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {batches.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No batches sent yet.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="py-1">Batch</th>
                                        <th>Approved</th>
                                        <th>Funding</th>
                                        <th>Paid / failed</th>
                                        <th className="text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {batches.map((b) => (
                                        <tr key={b.id} className="border-t">
                                            <td className="py-1.5">
                                                #{b.id} <Badge variant="outline">{readable(b.status)}</Badge>
                                                {b.automatic && <Badge className="ml-1 bg-sky-700">automatic</Badge>}
                                                <span className="text-muted-foreground block text-xs">{b.provider}</span>
                                            </td>
                                            <td className="text-xs">{formatDateTime(b.approvedAt)}</td>
                                            <td className="font-mono text-xs">{b.funding}</td>
                                            <td>
                                                {b.paid} / <span className={b.failed > 0 ? 'font-semibold text-red-700' : ''}>{b.failed}</span> of{' '}
                                                {b.count}
                                            </td>
                                            <td className="text-right">{formatCents(b.totalCents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        <p className="text-muted-foreground mt-2 text-xs">A failed payout returns its money to the member's wallet automatically.</p>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function ResolveRow({ p, errors }: { p: Props['needsCheck'][number]; errors: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [code, setCode] = useState('');
    const send = (outcome: 'paid' | 'failed') =>
        router.post(`/admin/payouts/payout/${p.id}/resolve`, { outcome, reason, code }, { preserveScroll: true, onSuccess: () => setOpen(false) });

    return (
        <tr className="border-t align-top">
            <td className="py-1.5">
                {p.name}{' '}
                <span className="text-muted-foreground">
                    #{p.memberId} · payout {p.id}
                </span>
                <span className="text-muted-foreground block text-xs">{p.note}</span>
                {open && (
                    <div className="mt-2 grid gap-2 md:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Input placeholder="What you found in the portal" value={reason} onChange={(e) => setReason(e.target.value)} />
                            <InputError message={errors.reason ?? errors.outcome} />
                        </div>
                        <div className="grid content-start gap-2">
                            <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                            <div className="flex gap-2">
                                <Button size="sm" disabled={reason.trim().length < 5 || code.length !== 6} onClick={() => send('paid')}>
                                    It was paid
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={reason.trim().length < 5 || code.length !== 6}
                                    onClick={() => send('failed')}
                                >
                                    Not paid: return to wallet
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </td>
            <td className="py-1.5 text-right">
                {formatCents(p.cents)}
                {!open && (
                    <Button size="sm" variant="ghost" className="ml-2" onClick={() => setOpen(true)}>
                        Resolve…
                    </Button>
                )}
            </td>
        </tr>
    );
}
