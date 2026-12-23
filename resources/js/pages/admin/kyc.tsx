import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, Eye, Undo2, X } from 'lucide-react';
import { useState } from 'react';

interface Props {
    taxForms: {
        id: number;
        member: { id: number; name: string };
        form: 'w9' | 'w8ben';
        legalName: string;
        businessName: string | null;
        classification: string | null;
        tin: string;
        country: string;
        address: Record<string, string | null> | null;
        signedName: string;
        signedAt: string;
    }[];
    kyc: { id: number; member: { id: number; name: string }; document: string; hasBack: boolean; at: string | null }[];
    retail: {
        memberId: number;
        name: string;
        month: string;
        retailCents: number;
        personalCents: number;
        percent: number;
        target: number;
        receipts: { verified: number; awaiting: number; disputed: number; unconfirmed: number };
    }[];
    withoutReceipt: number;
    attestedThisMonth: number;
    activeMembers: number;
}

/** A11 · KYC, tax forms and retail logs. */
export default function Kyc({ taxForms, kyc, retail, attestedThisMonth, activeMembers, withoutReceipt }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [viewing, setViewing] = useState<{ id: number; side: 'front' | 'back' } | null>(null);

    return (
        <AppLayout breadcrumbs={[{ title: 'KYC & retail logs', href: '/admin/kyc' }]}>
            <Head title="KYC & retail logs" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">KYC, tax forms &amp; retail logs</h1>
                    <p className="text-muted-foreground text-sm">
                        Payouts wait until a member's tax form (and ID check, if the plan requires it) is approved here. Every ID image you open is
                        logged.
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {errors.note && <p className="text-sm text-red-600">{errors.note}</p>}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Tax forms to review ({taxForms.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-3">
                        {taxForms.length === 0 && <p className="text-muted-foreground text-sm">Nothing waiting.</p>}
                        {taxForms.map((f) => (
                            <div key={f.id} className="grid gap-3 rounded-lg border p-3 md:grid-cols-[1fr_auto]">
                                <div className="text-sm">
                                    <p className="font-medium">
                                        {f.member.name} #{f.member.id} <Badge variant="outline">{f.form === 'w9' ? 'W-9' : 'W-8BEN'}</Badge>
                                    </p>
                                    <p>
                                        {f.legalName}
                                        {f.businessName && ` (${f.businessName})`} · {f.classification?.replace('_', ' ') ?? 'foreign individual'} ·{' '}
                                        {f.tin} · {f.country}
                                    </p>
                                    <p className="text-muted-foreground text-xs">
                                        {[f.address?.line1, f.address?.city, f.address?.region, f.address?.postal_code].filter(Boolean).join(', ')} ·
                                        signed “{f.signedName}” {formatDateTime(f.signedAt)}
                                    </p>
                                </div>
                                <ReviewButtons url={`/admin/kyc/tax/${f.id}/review`} />
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">ID checks to review ({kyc.length})</CardTitle>
                        <CardDescription>Images are stored encrypted and opened only here.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3">
                        {kyc.length === 0 && <p className="text-muted-foreground text-sm">Nothing waiting.</p>}
                        {kyc.map((k) => (
                            <div key={k.id} className="grid gap-3 rounded-lg border p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm">
                                        <span className="font-medium">
                                            {k.member.name} #{k.member.id}
                                        </span>{' '}
                                        · {k.document.replace('_', ' ')} · {formatDateTime(k.at)}
                                    </p>
                                    <div className="flex gap-2">
                                        {(['front', ...(k.hasBack ? ['back'] : [])] as ('front' | 'back')[]).map((side) => (
                                            <Button
                                                key={side}
                                                size="sm"
                                                variant="outline"
                                                onClick={() => setViewing(viewing?.id === k.id && viewing.side === side ? null : { id: k.id, side })}
                                            >
                                                <Eye className="size-4" /> {side}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                                {viewing?.id === k.id && (
                                    <div className="grid gap-1">
                                        <img
                                            alt={`ID document, ${viewing.side}`}
                                            src={`/admin/kyc/image/${k.id}/${viewing.side}`}
                                            className="max-h-96 w-auto rounded border object-contain"
                                        />
                                        <a
                                            href={`/admin/kyc/image/${k.id}/${viewing.side}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-xs underline"
                                        >
                                            PDF, or not showing? Open in a new tab
                                        </a>
                                    </div>
                                )}
                                <ReviewButtons url={`/admin/kyc/kyc/${k.id}/review`} />
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Retail share this month</CardTitle>
                        <CardDescription>
                            {attestedThisMonth} of {activeMembers} active members have signed this month&apos;s attestation. {withoutReceipt} have no
                            Honesty Receipt this month (they get reminders). Receipts: verified by the customer / awaiting the customer / customer
                            said &ldquo;No&rdquo; (opened on Risk review). Lowest retail share first.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <RetailTable rows={retail} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function ReviewButtons({ url }: { url: string }) {
    const [note, setNote] = useState('');
    const [rejecting, setRejecting] = useState(false);

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            {rejecting && (
                <Input className="h-8 w-64" placeholder="What the member needs to fix" value={note} onChange={(e) => setNote(e.target.value)} />
            )}
            {!rejecting && (
                <Button
                    size="sm"
                    className="bg-[#990000] hover:bg-[#7a0000]"
                    onClick={() => router.post(url, { approve: true }, { preserveScroll: true })}
                >
                    <Check className="size-4" /> Approve
                </Button>
            )}
            <Button
                size="sm"
                variant={rejecting ? 'destructive' : 'outline'}
                disabled={rejecting && note.trim().length < 5}
                onClick={() => (rejecting ? router.post(url, { approve: false, note }, { preserveScroll: true }) : setRejecting(true))}
            >
                {rejecting ? <Undo2 className="size-4" /> : <X className="size-4" />} {rejecting ? 'Send back to member' : 'Reject…'}
            </Button>
        </div>
    );
}

/** Retail share with search, numbered rows and pages of 20 (test observation: 39 rows in one long list). */
function RetailTable({ rows }: { rows: Props['retail'] }) {
    const [q, setQ] = useState('');
    const [page, setPage] = useState(1);
    const size = 20;
    const found = rows.filter((r) => q === '' || `${r.name} ${r.memberId}`.toLowerCase().includes(q.toLowerCase()));
    const pages = Math.max(1, Math.ceil(found.length / size));
    const current = Math.min(page, pages);
    const shown = found.slice((current - 1) * size, current * size);

    if (rows.length === 0) return <p className="text-muted-foreground text-sm">No purchases or retail sales this month yet.</p>;

    return (
        <div className="grid gap-3">
            <div className="flex max-w-md gap-2">
                <Input
                    placeholder="Search name or member ID"
                    value={q}
                    onChange={(e) => {
                        setQ(e.target.value);
                        setPage(1);
                    }}
                />
                {q !== '' && (
                    <Button type="button" variant="outline" onClick={() => setQ('')}>
                        <X className="size-4" /> Clear
                    </Button>
                )}
            </div>
            <table className="w-full text-sm">
                <thead className="text-muted-foreground text-left text-xs">
                    <tr>
                        <th className="w-10 py-1">#</th>
                        <th className="py-1">Member</th>
                        <th className="text-right">Retail</th>
                        <th className="text-right">Own purchases</th>
                        <th className="text-right">Receipts</th>
                        <th className="text-right">Retail share</th>
                    </tr>
                </thead>
                <tbody>
                    {shown.map((r, i) => (
                        <tr key={r.memberId} className="border-t">
                            <td className="text-muted-foreground py-1.5 tabular-nums">{(current - 1) * size + i + 1}</td>
                            <td className="py-1.5">
                                {r.name} <span className="text-muted-foreground">#{r.memberId}</span>
                            </td>
                            <td className="text-right">{formatCents(r.retailCents)}</td>
                            <td className="text-right">{formatCents(r.personalCents)}</td>
                            <td className="text-right whitespace-nowrap tabular-nums">
                                <span className="text-emerald-700" title="Verified by the customer">
                                    {r.receipts.verified}
                                </span>{' '}
                                / <span title="Awaiting the customer">{r.receipts.awaiting}</span> /{' '}
                                <span className={cn(r.receipts.disputed > 0 && 'font-semibold text-red-700')} title="Customer said No">
                                    {r.receipts.disputed}
                                </span>
                            </td>
                            <td className={cn('text-right font-medium', r.percent < r.target ? 'text-amber-700' : 'text-emerald-700')}>
                                {r.percent}%
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-2 text-sm">
                <span>
                    Showing {found.length === 0 ? 0 : (current - 1) * size + 1}–{(current - 1) * size + shown.length} of {found.length}
                </span>
                {pages > 1 && (
                    <span className="flex gap-2">
                        <Button size="sm" variant="outline" disabled={current === 1} onClick={() => setPage(current - 1)}>
                            Previous
                        </Button>
                        <Button size="sm" variant="outline" disabled={current === pages} onClick={() => setPage(current + 1)}>
                            Next
                        </Button>
                    </span>
                )}
            </div>
        </div>
    );
}
