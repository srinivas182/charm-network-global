import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, FileDown } from 'lucide-react';
import { useState } from 'react';

interface NecRow {
    memberId: number;
    name: string;
    paidCents: number;
    payoutCents: number;
    feeCents: number;
    form: 'w9' | 'w8ben' | null;
    formStatus: string | null;
    country: string | null;
    tinLast4: string | null;
    reportable: boolean;
    issue: string | null;
    note: string | null;
}

interface Props {
    year: number;
    years: number[];
    salesTax: { byState: { state: string; orders: number; salesCents: number; taxCents: number }[]; taxCents: number; needsAttention: number };
    forms: { w9Approved: number; w8Approved: number; waiting: number };
    nec: { threshold: { cents: number; confirmed: boolean }; rows: NecRow[]; count: number; reportable: number; issues: number; dueNote: string };
    canExport: boolean;
    paymenture: {
        verified: number;
        pending: number;
        w9Confirmed: number;
        lastMonth: string;
        reconciliation: {
            month: string;
            ranAt: string;
            ours: { count: number; cents: number };
            theirs: { count: number; cents: number };
            missingAtPaymenture: { payout: number; member: number; cents: number }[];
            notInPlatform: { reference: string; cents: number }[];
            amountMismatches: { payout: number; oursCents: number; theirsCents: number }[];
        } | null;
    } | null;
}

/** A12 · Tax: Avalara sales tax and the 1099-NEC. */
export default function Tax({ year, years, salesTax, forms, nec, canExport, paymenture }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [exporting, setExporting] = useState(false);
    const [code, setCode] = useState('');
    const [editing, setEditing] = useState(false);
    const [amount, setAmount] = useState((nec.threshold.cents / 100).toFixed(2));
    const [reason, setReason] = useState('');
    const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

    return (
        <AppLayout breadcrumbs={[{ title: 'Tax: Avalara & 1099', href: '/admin/tax' }]}>
            <Head title="Tax" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Tax: Avalara &amp; 1099</h1>
                        <p className="text-muted-foreground text-sm">Sales tax on Books orders and the year-end 1099-NEC for commissions paid.</p>
                    </div>
                    <select
                        className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                        value={year}
                        onChange={(e) => router.get('/admin/tax', { year: e.target.value })}
                    >
                        {years.map((y) => (
                            <option key={y} value={y}>
                                {y}
                            </option>
                        ))}
                    </select>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-4 sm:grid-cols-4">
                    {[
                        ['Sales tax collected', formatCents(salesTax.taxCents), `${year}, Books orders`],
                        ['People paid', String(nec.count), `${nec.reportable} need a 1099-NEC`],
                        ['W-9 / W-8BEN approved', `${forms.w9Approved} / ${forms.w8Approved}`, `${forms.waiting} waiting for review`],
                        ['Needs attention', String(nec.issues + salesTax.needsAttention), 'Missing W-9s and tax records that failed'],
                    ].map(([l, v, n]) => (
                        <Card key={l}>
                            <CardHeader>
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{l}</CardDescription>
                                <CardTitle className="text-2xl">{v}</CardTitle>
                                <p className="text-muted-foreground text-xs">{n}</p>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                {paymenture && <PaymentureTax p={paymenture} />}

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                        <div>
                            <CardTitle className="text-base">1099-NEC for {year}</CardTitle>
                            <CardDescription>
                                Reporting threshold {formatCents(nec.threshold.cents)}
                                {!nec.threshold.confirmed && ' (IRS figure for this year not recorded yet: confirm it with your CPA)'}. Paid = payouts
                                sent, less any that came back, plus commissions used for the annual fee. {nec.dueNote}
                            </CardDescription>
                        </div>
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" onClick={() => setEditing(!editing)}>
                                Change threshold
                            </Button>
                            {canExport && (
                                <Button size="sm" onClick={() => setExporting(!exporting)}>
                                    <FileDown className="size-4" /> Export for filing
                                </Button>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        {editing && (
                            <div className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[10rem_1fr_auto]">
                                <Input value={amount} onChange={(e) => setAmount(e.target.value)} aria-label="Threshold in dollars" />
                                <Input
                                    placeholder="Reason, e.g. IRS Rev. Proc. for 2027"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                />
                                <Button
                                    disabled={reason.trim().length < 5}
                                    onClick={() =>
                                        router.put(
                                            '/admin/tax/threshold',
                                            { year, amount, reason },
                                            { preserveScroll: true, onSuccess: () => setEditing(false) },
                                        )
                                    }
                                >
                                    Save
                                </Button>
                                <InputError message={errors.amount ?? errors.reason} />
                            </div>
                        )}
                        {exporting && (
                            <form method="post" action="/admin/tax/1099-export" className="grid gap-3 rounded-lg border p-3 md:grid-cols-2">
                                <input type="hidden" name="_token" value={csrf} />
                                <input type="hidden" name="year" value={year} />
                                <input type="hidden" name="code" value={code} />
                                <p className="text-sm">
                                    The file has full tax numbers for the {nec.reportable} people with an approved W-9 over the threshold, ready for
                                    IRIS or your filing service. Keep it safe and delete it after filing. The export is recorded in the audit log.
                                </p>
                                <div className="grid content-start gap-2">
                                    <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                                    <Button type="submit" disabled={code.length !== 6}>
                                        Download CSV
                                    </Button>
                                </div>
                            </form>
                        )}

                        {nec.rows.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nobody has been paid in {year} yet.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="py-1">Member</th>
                                        <th>Tax form</th>
                                        <th className="text-right">Payouts</th>
                                        <th className="text-right">Used for fees</th>
                                        <th className="text-right">Paid in {year}</th>
                                        <th className="text-right">1099-NEC</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {nec.rows.map((r) => (
                                        <tr key={r.memberId} className="border-t align-top">
                                            <td className="py-1.5">
                                                {r.name} <span className="text-muted-foreground">#{r.memberId}</span>
                                                {r.issue && (
                                                    <span className="flex items-center gap-1 text-xs text-amber-700">
                                                        <AlertTriangle className="size-3" /> {r.issue}
                                                    </span>
                                                )}
                                                {r.note && <span className="text-muted-foreground block text-xs">{r.note}</span>}
                                            </td>
                                            <td className="text-xs">
                                                {r.form ? `${r.form === 'w9' ? 'W-9' : 'W-8BEN'} · ${r.formStatus}` : 'none'}
                                                {r.tinLast4 && ` · •••${r.tinLast4}`}
                                            </td>
                                            <td className="text-right">{formatCents(r.payoutCents)}</td>
                                            <td className="text-right">{formatCents(r.feeCents)}</td>
                                            <td className="text-right font-medium">{formatCents(r.paidCents)}</td>
                                            <td className="text-right">
                                                <Badge
                                                    variant="outline"
                                                    className={cn(r.reportable ? 'border-[#990000] text-[#990000]' : 'text-muted-foreground')}
                                                >
                                                    {r.reportable ? 'Required' : 'Not required'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Sales tax by state ({year})</CardTitle>
                        <CardDescription>
                            Calculated and recorded by Avalara on each paid Books order. File the returns from AvaTax.
                            {salesTax.needsAttention > 0 &&
                                ` ${salesTax.needsAttention} order(s) need their tax record retried on Books orders & Lulu.`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {salesTax.byState.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No paid orders in {year}.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="py-1">State</th>
                                        <th className="text-right">Orders</th>
                                        <th className="text-right">Sales and shipping</th>
                                        <th className="text-right">Tax</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {salesTax.byState.map((s) => (
                                        <tr key={s.state} className="border-t">
                                            <td className="py-1.5">{s.state}</td>
                                            <td className="text-right">{s.orders}</td>
                                            <td className="text-right">{formatCents(s.salesCents)}</td>
                                            <td className="text-right">{formatCents(s.taxCents)}</td>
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

/** Sprint 29c · Tax forms and identity checks with Paymenture, and the monthly payout check. */
function PaymentureTax({ p }: { p: NonNullable<Props['paymenture']> }) {
    const [month, setMonth] = useState(p.lastMonth);
    const r = p.reconciliation;
    const issues = r ? r.missingAtPaymenture.length + r.notInPlatform.length + r.amountMismatches.length : 0;

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">Paymenture: tax forms, identity checks and 1099 totals</CardTitle>
                <CardDescription>
                    Members complete the W-9 or W-8BEN in their Paymenture e-wallet (Tax tab) and verify their identity on Paymenture’s own page; the
                    platform keeps only the status. Paymenture records completed payouts to US members as 1099-NEC income. Identity verified:{' '}
                    <b>{p.verified}</b> · checking: <b>{p.pending}</b> · US members who confirmed their W-9: <b>{p.w9Confirmed}</b>.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3 text-sm">
                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.post('/admin/tax/paymenture-reconcile', { month }, { preserveScroll: true });
                    }}
                >
                    <span>Check payouts for</span>
                    <Input type="month" value={month} onChange={(e) => setMonth(e.target.value)} className="w-40" aria-label="Month" />
                    <Button type="submit" variant="outline">
                        Check with Paymenture
                    </Button>
                </form>
                {r ? (
                    <div
                        className={cn(
                            'rounded-md border p-3',
                            issues > 0 ? 'border-amber-300 bg-amber-50 text-amber-950' : 'border-emerald-200 bg-emerald-50 text-emerald-950',
                        )}
                    >
                        <p className="font-medium">
                            {r.month}: platform {r.ours.count} payouts, {formatCents(r.ours.cents)} · Paymenture {r.theirs.count} payouts,{' '}
                            {formatCents(r.theirs.cents)}
                            {issues === 0 ? ' · everything matches' : ` · ${issues} to look at`}
                        </p>
                        {r.missingAtPaymenture.map((m) => (
                            <p key={`m${m.payout}`}>
                                Payout #{m.payout} to member {m.member} ({formatCents(m.cents)}) is not in Paymenture’s records.
                            </p>
                        ))}
                        {r.amountMismatches.map((m) => (
                            <p key={`a${m.payout}`}>
                                Payout #{m.payout}: platform {formatCents(m.oursCents)}, Paymenture {formatCents(m.theirsCents)}.
                            </p>
                        ))}
                        {r.notInPlatform.map((m) => (
                            <p key={`n${m.reference}`}>
                                Paymenture payout {m.reference} ({formatCents(m.cents)}) was not sent by the platform.
                            </p>
                        ))}
                        <p className="text-muted-foreground mt-1 text-xs">Checked {new Date(r.ranAt).toLocaleString()}</p>
                    </div>
                ) : (
                    <p className="text-muted-foreground">No month checked yet.</p>
                )}
            </CardContent>
        </Card>
    );
}
