import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Download, LoaderCircle, Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Pair {
    current_cents: number;
    proposed_cents: number;
}

interface Summary {
    current_cents: number;
    proposed_cents: number;
    change_cents: number;
    change_bp: number | null;
    sales_cents: number;
    current_ratio_bp: number | null;
    proposed_ratio_bp: number | null;
    ratio_level: 'ok' | 'amber' | 'red' | 'unknown';
    by_type: Record<'books' | 'clothing' | 'reversal', Pair>;
    by_level: Record<string, Pair>;
    members: { total: number; gain: number; lose: number; same: number };
    distribution: Record<string, number>;
    lines: number;
    estimated_lines: number;
    accuracy: { lines: number; matched: number; mismatched: number; ledger_cents: number; replay_cents: number };
    checks: string[];
}

interface MemberRow {
    memberId: number;
    name: string;
    currentCents: number;
    proposedCents: number;
    changeCents: number;
}

interface Props {
    simulation: {
        id: number;
        from: string;
        to: string;
        status: 'queued' | 'running' | 'done' | 'failed';
        progress: number;
        by: string | null;
        createdAt: string | null;
        finishedAt: string | null;
        summary: Summary | null;
        error: string | null;
    };
    draft: { id: number; name: string; base: string; published: string | null; stale: boolean };
    winners: MemberRow[];
    losers: MemberRow[];
    canChange: boolean;
}

interface Line {
    date: string;
    order: string | null;
    kind: string;
    level: number | null;
    currentCents: number;
    proposedCents: number;
    currentDetail: string | null;
    proposedDetail: string | null;
    estimated: boolean;
}

const pct = (bp: number | null) => (bp === null ? '—' : `${(bp / 100).toFixed(1)}%`);
const signed = (c: number) => `${c > 0 ? '+' : ''}${formatCents(c)}`;
const tone = (c: number) => (c > 0 ? 'text-emerald-700' : c < 0 ? 'text-red-700' : '');

function Tile({ label, value, hint, className }: { label: string; value: string; hint?: React.ReactNode; className?: string }) {
    return (
        <Card className={className}>
            <CardHeader className="pb-2">
                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{label}</CardDescription>
                <CardTitle className="text-2xl tabular-nums">{value}</CardTitle>
                {hint && <div className="text-muted-foreground text-xs">{hint}</div>}
            </CardHeader>
        </Card>
    );
}

/** A10 · Simulation results: totals, payout ratio, by level, who gains and loses, line by line. */
export default function PlanSimulation({ simulation, draft, winners, losers }: Props) {
    const s = simulation.summary;
    const [member, setMember] = useState<{ memberId: number; name: string | null; lines: Line[] } | null>(null);
    const [query, setQuery] = useState('');
    const [found, setFound] = useState<MemberRow[] | null>(null);

    useEffect(() => {
        if (simulation.status !== 'queued' && simulation.status !== 'running') {
            return;
        }
        const t = setTimeout(() => router.reload({ only: ['simulation', 'winners', 'losers'] }), 1500);

        return () => clearTimeout(t);
    }, [simulation]);

    const open = async (id: number) => {
        const r = await fetch(`/admin/comp-plan/simulations/${simulation.id}/members/${id}`, { headers: { Accept: 'application/json' } });
        setMember(await r.json());
    };

    const search = async () => {
        const r = await fetch(`/admin/comp-plan/simulations/${simulation.id}/members?q=${encodeURIComponent(query)}`, {
            headers: { Accept: 'application/json' },
        });
        setFound(await r.json());
    };

    const MemberTable = ({ rows, caption }: { rows: MemberRow[]; caption: string }) => (
        <table className="w-full text-sm">
            <caption className="sr-only">{caption}</caption>
            <thead className="text-muted-foreground text-left text-xs">
                <tr>
                    <th scope="col" className="py-1 font-medium">
                        Member
                    </th>
                    <th scope="col" className="py-1 text-right font-medium">
                        Now
                    </th>
                    <th scope="col" className="py-1 text-right font-medium">
                        Draft
                    </th>
                    <th scope="col" className="py-1 text-right font-medium">
                        Change
                    </th>
                </tr>
            </thead>
            <tbody>
                {rows.map((r) => (
                    <tr key={r.memberId} className="border-t">
                        <td className="py-1.5">
                            <button type="button" className="text-left underline-offset-4 hover:underline" onClick={() => open(r.memberId)}>
                                {r.name} <span className="text-muted-foreground">#{r.memberId}</span>
                            </button>
                        </td>
                        <td className="py-1.5 text-right tabular-nums">{formatCents(r.currentCents)}</td>
                        <td className="py-1.5 text-right tabular-nums">{formatCents(r.proposedCents)}</td>
                        <td className={cn('py-1.5 text-right font-medium tabular-nums', tone(r.changeCents))}>{signed(r.changeCents)}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );

    const most = s ? Math.max(1, ...Object.values(s.distribution)) : 1;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Plan editor & simulator', href: '/admin/comp-plan/simulator' },
                { title: draft.name, href: `/admin/comp-plan/drafts/${draft.id}` },
                { title: 'Simulation', href: `/admin/comp-plan/simulations/${simulation.id}` },
            ]}
        >
            <Head title={`Simulation · ${draft.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {draft.name} <span className="text-muted-foreground font-normal">vs {draft.base}</span>
                    </h1>
                    <Badge variant="secondary">
                        {formatDate(simulation.from)} – {formatDate(simulation.to)}
                    </Badge>
                    <div className="ml-auto flex gap-2">
                        <Button asChild variant="outline">
                            <Link href={`/admin/comp-plan/drafts/${draft.id}`}>Back to draft</Link>
                        </Button>
                        {simulation.status === 'done' && (
                            <Button asChild variant="outline">
                                <a href={`/admin/comp-plan/simulations/${simulation.id}/csv`}>
                                    <Download className="size-4" /> CSV
                                </a>
                            </Button>
                        )}
                    </div>
                </div>

                {draft.stale && (
                    <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        The draft has changed since this run. Run it again before publishing.
                    </p>
                )}

                {(simulation.status === 'queued' || simulation.status === 'running') && (
                    <Card>
                        <CardContent className="grid gap-3 py-6">
                            <p className="flex items-center gap-2 text-sm font-medium">
                                <LoaderCircle className="size-4 animate-spin" aria-hidden /> Replaying real orders… {simulation.progress}%
                            </p>
                            <div
                                className="bg-muted h-2 overflow-hidden rounded-full"
                                role="progressbar"
                                aria-label="Simulation progress"
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-valuenow={simulation.progress}
                            >
                                <div className="h-full rounded-full bg-[#0F7B6C] transition-all" style={{ width: `${simulation.progress}%` }} />
                            </div>
                        </CardContent>
                    </Card>
                )}

                {simulation.status === 'failed' && (
                    <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                        The simulation stopped: {simulation.error}
                    </p>
                )}

                {s && simulation.status === 'done' && (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Tile
                                label="Commissions now"
                                value={formatCents(s.current_cents)}
                                hint={`What the ledger paid in the period · ${pct(s.current_ratio_bp)} of sales`}
                            />
                            <Tile
                                label="With this draft"
                                value={formatCents(s.proposed_cents)}
                                hint={`${pct(s.proposed_ratio_bp)} of ${formatCents(s.sales_cents)} sales`}
                            />
                            <Tile
                                label="Change"
                                value={signed(s.change_cents)}
                                hint={s.change_bp === null ? undefined : `${s.change_bp > 0 ? '+' : ''}${pct(s.change_bp)}`}
                                className={s.change_cents < 0 ? 'border-red-200' : s.change_cents > 0 ? 'border-emerald-200' : ''}
                            />
                            <Tile
                                label="Payout ratio"
                                value={pct(s.proposed_ratio_bp)}
                                className={cn(
                                    s.ratio_level === 'red' && 'border-red-300 bg-red-50',
                                    s.ratio_level === 'amber' && 'border-amber-300 bg-amber-50',
                                )}
                                hint={
                                    s.ratio_level === 'red'
                                        ? 'Above 45% of sales: well past the direct-selling norm (35–45%).'
                                        : s.ratio_level === 'amber'
                                          ? 'Above 40% of sales: at the top of the usual 35–45% range.'
                                          : 'Within the usual range for direct selling (35–45%).'
                                }
                            />
                        </div>

                        <div className="grid gap-3 lg:grid-cols-3">
                            <Card className="lg:col-span-1">
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Can you trust these numbers?</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-2 text-sm">
                                    <p className="flex items-start gap-2">
                                        {s.accuracy.mismatched === 0 ? (
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden />
                                        ) : (
                                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" aria-hidden />
                                        )}
                                        <span>
                                            Replaying the period with the plans that were live reproduced{' '}
                                            <strong>
                                                {s.accuracy.matched} of {s.accuracy.lines}
                                            </strong>{' '}
                                            ledger lines exactly ({formatCents(s.accuracy.replay_cents)} vs {formatCents(s.accuracy.ledger_cents)}{' '}
                                            paid).
                                        </span>
                                    </p>
                                    {s.estimated_lines > 0 && (
                                        <p className="flex items-start gap-2">
                                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" aria-hidden />
                                            <span>
                                                {s.estimated_lines} lines reach uplines or orders the engine did not pay at the time; their state is
                                                estimated from cycle records.
                                            </span>
                                        </p>
                                    )}
                                    {s.checks.map((c) => (
                                        <p key={c} className="flex items-start gap-2 text-amber-900">
                                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" aria-hidden /> {c}
                                        </p>
                                    ))}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">By type and level</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <table className="w-full text-sm">
                                        <caption className="sr-only">Commissions now and with the draft, by type and by level</caption>
                                        <thead className="text-muted-foreground text-left text-xs">
                                            <tr>
                                                <th scope="col" className="py-1 font-medium" />
                                                <th scope="col" className="py-1 text-right font-medium">
                                                    Now
                                                </th>
                                                <th scope="col" className="py-1 text-right font-medium">
                                                    Draft
                                                </th>
                                                <th scope="col" className="py-1 text-right font-medium">
                                                    Change
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {[
                                                ['Books', s.by_type.books],
                                                ['Clothing', s.by_type.clothing],
                                                ['Reversals', s.by_type.reversal],
                                                ...Object.entries(s.by_level).map(([l, v]) => [`Level ${l}`, v] as const),
                                            ].map(([label, v]) => {
                                                const p = v as Pair;
                                                return (
                                                    <tr key={label as string} className="border-t">
                                                        <th scope="row" className="py-1.5 text-left font-normal">
                                                            {label as string}
                                                        </th>
                                                        <td className="py-1.5 text-right tabular-nums">{formatCents(p.current_cents)}</td>
                                                        <td className="py-1.5 text-right tabular-nums">{formatCents(p.proposed_cents)}</td>
                                                        <td
                                                            className={cn('py-1.5 text-right tabular-nums', tone(p.proposed_cents - p.current_cents))}
                                                        >
                                                            {signed(p.proposed_cents - p.current_cents)}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Who is affected</CardTitle>
                                    <CardDescription>
                                        {s.members.gain} gain · {s.members.lose} lose · {s.members.same} no change (of {s.members.total} earning
                                        members)
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <ul className="grid gap-1.5 text-sm">
                                        {Object.entries(s.distribution).map(([label, n]) => (
                                            <li key={label} className="grid grid-cols-[8.5rem_1fr_2.5rem] items-center gap-2">
                                                <span className="text-muted-foreground text-xs">{label}</span>
                                                <span className="bg-muted h-2.5 overflow-hidden rounded-full" aria-hidden>
                                                    <span
                                                        className={cn(
                                                            'block h-full rounded-full',
                                                            label.startsWith('−') || label.startsWith('Under −')
                                                                ? 'bg-red-500'
                                                                : label === 'No change'
                                                                  ? 'bg-slate-400'
                                                                  : 'bg-emerald-600',
                                                        )}
                                                        style={{ width: `${(n / most) * 100}%` }}
                                                    />
                                                </span>
                                                <span className="text-right tabular-nums">{n}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        </div>

                        <div className="grid gap-3 lg:grid-cols-2">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base text-emerald-800">Biggest gains</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {winners.length ? (
                                        <MemberTable rows={winners} caption="Members who gain most" />
                                    ) : (
                                        <p className="text-muted-foreground text-sm">Nobody gains.</p>
                                    )}
                                </CardContent>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base text-red-800">Biggest losses</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {losers.length ? (
                                        <MemberTable rows={losers} caption="Members who lose most" />
                                    ) : (
                                        <p className="text-muted-foreground text-sm">Nobody loses.</p>
                                    )}
                                </CardContent>
                            </Card>
                        </div>

                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-base">Look up a member</CardTitle>
                                <CardDescription>See every line before and after, with the reason.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <form
                                    className="flex gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        search();
                                    }}
                                >
                                    <label htmlFor="member-search" className="sr-only">
                                        Name or member ID
                                    </label>
                                    <Input
                                        id="member-search"
                                        placeholder="Name or member ID"
                                        value={query}
                                        onChange={(e) => setQuery(e.target.value)}
                                        className="max-w-sm"
                                    />
                                    <Button type="submit" variant="outline">
                                        <Search className="size-4" /> Search
                                    </Button>
                                </form>
                                {found &&
                                    (found.length ? (
                                        <MemberTable rows={found} caption="Search results" />
                                    ) : (
                                        <p className="text-muted-foreground text-sm">No earning member matches.</p>
                                    ))}
                            </CardContent>
                        </Card>
                    </>
                )}

                {member && (
                    <div
                        className="fixed inset-0 z-50 flex justify-end bg-black/30"
                        role="dialog"
                        aria-modal="true"
                        aria-label={`Lines for ${member.name}`}
                        onClick={() => setMember(null)}
                    >
                        <div className="bg-background h-full w-full max-w-2xl overflow-y-auto p-5 shadow-xl" onClick={(e) => e.stopPropagation()}>
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="text-lg font-semibold">
                                    {member.name} <span className="text-muted-foreground font-normal">#{member.memberId}</span>
                                </h2>
                                <Button variant="ghost" size="icon" onClick={() => setMember(null)} aria-label="Close">
                                    <X className="size-4" />
                                </Button>
                            </div>
                            <ul className="divide-y text-sm">
                                {member.lines.map((l, i) => (
                                    <li key={i} className="grid gap-1 py-2">
                                        <div className="flex justify-between gap-2">
                                            <span className="font-medium">
                                                {formatDateTime(l.date)} · {l.order} · {l.kind}
                                                {l.level ? ` · L${l.level}` : ''}
                                                {l.estimated && (
                                                    <Badge variant="outline" className="ml-2 border-amber-300 text-amber-800">
                                                        estimated
                                                    </Badge>
                                                )}
                                            </span>
                                            <span className={cn('tabular-nums', tone(l.proposedCents - l.currentCents))}>
                                                {formatCents(l.currentCents)} → {formatCents(l.proposedCents)}
                                            </span>
                                        </div>
                                        <span className="text-muted-foreground text-xs">Now: {l.currentDetail ?? 'not paid'}</span>
                                        <span className="text-xs">Draft: {l.proposedDetail ?? 'not paid'}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
