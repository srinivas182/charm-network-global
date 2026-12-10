import StatusBadge from '@/components/cng/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { type MemberStatus, type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, PauseCircle, PlayCircle } from 'lucide-react';
import { useState } from 'react';
import { RiskBadges, type RiskRow } from './risk';

interface Props {
    case: RiskRow & {
        evidence: Record<string, string | string[]>;
        decisionNote: string | null;
        decidedBy: string | null;
        decidedAt: string | null;
        firstSeen: string;
    };
    members: {
        id: number;
        name: string;
        email: string;
        status: MemberStatus;
        joinedAt: string;
        sponsor: { id: number; name: string } | null;
        earnedCents: number;
        payoutBlockers: string[];
    }[];
    otherCases: { id: number; rule: string; status: string; summary: string }[];
    history: { action: string; reason: string | null; created_at: string; actor: string | null }[];
}

const EVIDENCE_LABELS: Record<string, string> = {
    tax_number: 'Tax number',
    legal_names: 'Names on the tax forms',
    card: 'Card',
    browser: 'Browser',
    ips: 'IP addresses seen',
    address: 'Shipping address',
    upline_pairs: 'Upline links',
    chargebacks: 'Chargebacks',
    joined: 'Joined',
};

/** A17 · One risk case: evidence, the members involved, and the decision. */
export default function RiskCaseScreen({ case: c, members, otherCases, history }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [reason, setReason] = useState('');
    const act = (action: 'clear' | 'confirm' | 'hold' | 'release') =>
        router.post(`/admin/risk/cases/${c.id}/decide`, { action, reason }, { preserveScroll: true, onSuccess: () => setReason('') });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Risk review', href: '/admin/risk' },
                { title: `Case #${c.id}`, href: `/admin/risk/cases/${c.id}` },
            ]}
        >
            <Head title={`Risk case #${c.id}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Case #{c.id} · {c.ruleLabel}
                    </h1>
                    <RiskBadges c={c} />
                </div>
                <p className="text-sm">{c.summary}</p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Evidence</CardTitle>
                                <CardDescription>
                                    First seen {formatDateTime(c.firstSeen)} · last seen {formatDateTime(c.lastSeen)} · commissions earned by these
                                    accounts {c.amount}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid gap-2 text-sm">
                                    {Object.entries(c.evidence).map(([k, v]) => (
                                        <div key={k} className="grid gap-0.5 sm:grid-cols-[12rem_1fr]">
                                            <dt className="text-muted-foreground">{EVIDENCE_LABELS[k] ?? k}</dt>
                                            <dd>
                                                {Array.isArray(v) ? (
                                                    <ul className="list-disc pl-4">
                                                        {v.map((x) => (
                                                            <li key={x}>{x}</li>
                                                        ))}
                                                    </ul>
                                                ) : (
                                                    v
                                                )}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </CardContent>
                        </Card>

                        {otherCases.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Other cases with these accounts</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ul className="grid gap-1 text-sm">
                                        {otherCases.map((o) => (
                                            <li key={o.id}>
                                                <Link href={`/admin/risk/cases/${o.id}`} className="underline-offset-4 hover:underline">
                                                    #{o.id}
                                                </Link>{' '}
                                                · {o.status} · {o.summary}
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Decision</CardTitle>
                                <CardDescription>
                                    {c.decidedBy
                                        ? `Last decision by ${c.decidedBy}, ${formatDateTime(c.decidedAt)}: ${c.decisionNote}`
                                        : 'No decision yet.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <div className="grid gap-1">
                                    <label htmlFor="reason" className="text-xs font-medium">
                                        Reason (kept in the audit log)
                                    </label>
                                    <Input
                                        id="reason"
                                        placeholder="e.g. Husband and wife, same household card; ID checked"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                    />
                                    <InputError message={errors.reason} />
                                </div>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    <Button variant="outline" disabled={reason.trim().length < 5} onClick={() => act('clear')}>
                                        <CheckCircle2 className="size-4" /> Clear: genuine
                                    </Button>
                                    <Button variant="destructive" disabled={reason.trim().length < 5} onClick={() => act('confirm')}>
                                        <Ban className="size-4" /> Confirm abuse
                                    </Button>
                                    {c.status !== 'cleared' &&
                                        (c.hold ? (
                                            <Button variant="outline" disabled={reason.trim().length < 5} onClick={() => act('release')}>
                                                <PlayCircle className="size-4" /> Release payouts
                                            </Button>
                                        ) : (
                                            <Button variant="outline" disabled={reason.trim().length < 5} onClick={() => act('hold')}>
                                                <PauseCircle className="size-4" /> Hold payouts
                                            </Button>
                                        ))}
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Clearing resumes payouts (unless another case holds them). Confirming keeps payouts held; to recover commissions,
                                    use Refunds &amp; clawbacks or Member overrides with your own reason.
                                </p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">History</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {history.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">Nothing yet.</p>
                                ) : (
                                    <ul className="grid gap-2 text-sm">
                                        {history.map((h, i) => (
                                            <li key={i}>
                                                <span className="font-medium">{h.action.replace('risk.', '').replaceAll('_', ' ')}</span> ·{' '}
                                                {h.actor ?? 'system'} · {formatDateTime(h.created_at)}
                                                {h.reason && <span className="text-muted-foreground block text-xs">{h.reason}</span>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Accounts involved ({members.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground border-y text-left text-xs">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Member</th>
                                    <th className="px-4 py-2 font-medium">Sponsor</th>
                                    <th className="px-4 py-2 font-medium">Joined</th>
                                    <th className="px-4 py-2 text-right font-medium">Earned</th>
                                    <th className="px-4 py-2 font-medium">Payouts</th>
                                </tr>
                            </thead>
                            <tbody>
                                {members.map((m) => (
                                    <tr key={m.id} className="border-b align-top last:border-0">
                                        <td className="px-4 py-3">
                                            <Link href={`/admin/members?search=${m.id}`} className="font-medium underline-offset-4 hover:underline">
                                                {m.name} #{m.id}
                                            </Link>
                                            <span className="text-muted-foreground block text-xs">{m.email}</span>
                                            <StatusBadge status={m.status} />
                                        </td>
                                        <td className="px-4 py-3">{m.sponsor ? `${m.sponsor.name} #${m.sponsor.id}` : '—'}</td>
                                        <td className="px-4 py-3">{formatDateTime(m.joinedAt)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{formatCents(m.earnedCents)}</td>
                                        <td className="px-4 py-3 text-xs">
                                            {m.payoutBlockers.length === 0 ? (
                                                <span className="text-emerald-700">Can be paid</span>
                                            ) : (
                                                m.payoutBlockers.join(' · ')
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
