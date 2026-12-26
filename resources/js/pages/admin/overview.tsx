import ChartCard, { DataTable, Legend } from '@/components/cng/charts/chart-card';
import Donut from '@/components/cng/charts/donut';
import KpiTile from '@/components/cng/charts/kpi-tile';
import RankList from '@/components/cng/charts/rank-list';
import SeriesChart from '@/components/cng/charts/series-chart';
import { bucketLabel, change, compactCents, VIZ, wholeCents } from '@/components/cng/charts/theme';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ChevronRight, DollarSign, Percent, Repeat, UserCheck, UserPlus, Wallet, XOctagon } from 'lucide-react';

type Range = 'today' | '7d' | '30d' | '90d' | '12m';

interface Stats {
    range: Range;
    unit: 'hour' | 'day' | 'month';
    labels: string[];
    series: { books: number[]; clothing: number[]; joins: number[]; commissions: number[] };
    totals: { revenueCents: number; booksCents: number; clothingCents: number; joins: number; commissionsCents: number };
    previous: { revenueCents: number; joins: number; commissionsCents: number };
    autoshipActive: number;
    topEarners: { id: number; name: string; value: number }[];
    topRecruiters: { id: number; name: string; value: number }[];
}

interface Props {
    stats: Stats;
    members: Record<string, number>;
    joins: { today: number; week: number };
    commissions: { heldCents: number; availableCents: number; negativeBalances: number };
    releases: { day: string; cents: number }[];
    attention: {
        autoshipRetrying: number;
        printProblems: number;
        taxFailed: number;
        unlinkedClothing: number;
        failedJobs: number;
        supportWaiting: number;
        riskCases: number;
        restartDeadlinesThisWeek: number;
    };
    activity: { id: number; action: string; reason: string | null; at: string }[];
}

const RANGES: [Range, string, string][] = [
    ['today', 'Today', 'today'],
    ['7d', '7 days', 'the last 7 days'],
    ['30d', '30 days', 'the last 30 days'],
    ['90d', '90 days', 'the last 90 days'],
    ['12m', '12 months', 'the last 12 months'],
];

const STATUS: { key: string; label: string; color: string }[] = [
    { key: 'active', label: 'Active', color: VIZ.active },
    { key: 'dormant', label: 'Dormant', color: VIZ.restart },
    { key: 'pending', label: 'Pending', color: VIZ.team },
    { key: 'forfeited', label: 'Forfeited', color: VIZ.other },
    { key: 'cancelled', label: 'Cancelled', color: 'var(--muted-foreground)' },
];

/** Percentage of revenue, one decimal. */
function share(part: number, whole: number): number {
    return whole === 0 ? 0 : Math.round((part / whole) * 1000) / 10;
}

/** A1 · Overview. Sprint 27: range picker, KPI tiles with change, and charts. */
export default function Overview({ stats, members, joins, commissions, releases, attention, activity }: Props) {
    const locale = 'en-US';
    const total = Object.values(members).reduce((a, b) => a + b, 0);
    const active = members.active ?? 0;
    const rangeText = RANGES.find((r) => r[0] === stats.range)?.[2] ?? '';
    const labels = stats.labels.map((k) => bucketLabel(k, locale));
    const longLabels = stats.labels.map((k) => bucketLabel(k, locale, true));
    const revenueSeries = stats.series.books.map((b, i) => b + stats.series.clothing[i]);
    const commissionShare = share(stats.totals.commissionsCents, stats.totals.revenueCents);
    const prevShare = share(stats.previous.commissionsCents, stats.previous.revenueCents);
    const owed = Math.max(0, commissions.availableCents) + commissions.heldCents;
    const releaseTotal = releases.reduce((a, r) => a + r.cents, 0);

    const issues = [
        { n: attention.printProblems, text: 'print problems at Lulu', href: '/admin/books-orders?filter=print_problem', level: 'critical' },
        { n: attention.failedJobs, text: 'failed background jobs', href: '/admin/integrations', level: 'critical' },
        { n: attention.riskCases, text: 'fraud and abuse cases to review', href: '/admin/risk', level: 'critical' },
        { n: attention.supportWaiting, text: 'support tickets waiting for an answer', href: '/admin/support', level: 'warning' },
        {
            n: attention.autoshipRetrying,
            text: 'auto-ship payments being retried',
            href: '/admin/books-orders?filter=payment_failed',
            level: 'warning',
        },
        { n: attention.taxFailed, text: 'orders not yet recorded with Avalara', href: '/admin/integrations', level: 'warning' },
        { n: attention.unlinkedClothing, text: 'clothing orders without a member', href: '/admin/shopify-orders?filter=unlinked', level: 'warning' },
        {
            n: attention.restartDeadlinesThisWeek,
            text: 'dormant members whose restart deadline is within 7 days',
            href: '/admin/members?status=dormant',
            level: 'warning',
        },
        { n: commissions.negativeBalances, text: 'members with a negative balance', href: '/admin/ledger', level: 'warning' },
    ].filter((i) => i.n > 0);

    return (
        <AppLayout breadcrumbs={[{ title: 'Super Admin', href: '/admin' }]}>
            <Head title="Overview" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <header className="flex flex-wrap items-center gap-3">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-2xl font-semibold tracking-tight">Overview</h1>
                            <Badge variant="secondary">A1</Badge>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            The business at a glance for {rangeText} · {joins.today} joined today
                        </p>
                    </div>
                    <nav aria-label="Date range" className="bg-card ml-auto flex flex-wrap rounded-xl border p-1 shadow-xs">
                        {RANGES.map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={stats.range === key}
                                onClick={() => router.get('/admin', { range: key }, { preserveScroll: true, preserveState: true, only: ['stats'] })}
                                className={cn(
                                    'rounded-lg px-3 py-1.5 text-xs font-semibold transition',
                                    stats.range === key ? 'bg-foreground text-background' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </nav>
                </header>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-5">
                    <KpiTile
                        label="Revenue"
                        value={wholeCents(stats.totals.revenueCents)}
                        icon={DollarSign}
                        color={VIZ.books}
                        delta={change(stats.totals.revenueCents, stats.previous.revenueCents)}
                        deltaLabel="vs previous period"
                        spark={revenueSeries}
                        href="/admin/books-orders"
                    />
                    <KpiTile
                        label="New members"
                        value={stats.totals.joins.toLocaleString(locale)}
                        icon={UserPlus}
                        color={VIZ.team}
                        delta={change(stats.totals.joins, stats.previous.joins)}
                        deltaLabel="vs previous period"
                        spark={stats.series.joins}
                        href="/admin/members"
                    />
                    <KpiTile
                        label="Commissions"
                        value={wholeCents(stats.totals.commissionsCents)}
                        icon={Percent}
                        color={VIZ.clothing}
                        hint={`${commissionShare}% of revenue${stats.previous.revenueCents > 0 ? ` (was ${prevShare}%)` : ''}`}
                        spark={stats.series.commissions}
                        href="/admin/ledger"
                    />
                    <KpiTile
                        label="Owed to members"
                        value={wholeCents(owed)}
                        icon={Wallet}
                        color={VIZ.active}
                        hint={`${wholeCents(Math.max(0, commissions.availableCents))} withdrawable · ${wholeCents(commissions.heldCents)} held`}
                        href="/admin/payouts"
                    >
                        <div className="mt-auto flex gap-0.5 pt-4" aria-hidden>
                            <span
                                className="h-2 rounded-l-full"
                                style={{
                                    background: VIZ.active,
                                    width: `${owed === 0 ? 0 : (Math.max(0, commissions.availableCents) / owed) * 100}%`,
                                }}
                            />
                            <span className="h-2 flex-1 rounded-r-full" style={{ background: VIZ.restart }} />
                        </div>
                    </KpiTile>
                    <KpiTile
                        label="Active members"
                        value={`${total === 0 ? 0 : Math.round((active / total) * 100)}%`}
                        icon={UserCheck}
                        color={VIZ.good}
                        hint={`${active.toLocaleString(locale)} of ${total.toLocaleString(locale)} · ${stats.autoshipActive.toLocaleString(locale)} on auto-ship`}
                        href="/admin/members?status=active"
                    >
                        <div className="bg-muted mt-auto h-2 overflow-hidden rounded-full" aria-hidden>
                            <div
                                className="h-full rounded-full"
                                style={{ width: `${total === 0 ? 0 : (active / total) * 100}%`, background: VIZ.good }}
                            />
                        </div>
                    </KpiTile>
                </div>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <ChartCard
                        title={stats.unit === 'month' ? 'Revenue by month' : stats.unit === 'hour' ? 'Revenue by hour' : 'Revenue by day'}
                        subtitle={`Books Package and Shopify clothing, paid orders · ${wholeCents(stats.totals.revenueCents)}`}
                        legend={[
                            { label: 'Books', color: VIZ.books },
                            { label: 'Clothing', color: VIZ.clothing },
                        ]}
                    >
                        <SeriesChart
                            kind={stats.labels.length > 12 ? 'area' : 'bars'}
                            labels={labels}
                            longLabels={longLabels}
                            series={[
                                { key: 'books', label: 'Books', color: VIZ.books, values: stats.series.books },
                                { key: 'clothing', label: 'Clothing', color: VIZ.clothing, values: stats.series.clothing },
                            ]}
                            format={compactCents}
                            tooltipFormat={formatCents}
                            totalLabel="Total"
                            height={340}
                        />
                        <DataTable
                            caption="Revenue"
                            head={['Period', 'Books', 'Clothing']}
                            rows={stats.labels.map((_, i) => [
                                longLabels[i],
                                formatCents(stats.series.books[i]),
                                formatCents(stats.series.clothing[i]),
                            ])}
                        />
                    </ChartCard>

                    <ChartCard title="Members by status" subtitle={`All ${total.toLocaleString(locale)} members`}>
                        <div className="flex flex-wrap items-center gap-5">
                            <Donut
                                slices={STATUS.map((s) => ({ label: s.label, value: members[s.key] ?? 0, color: s.color }))}
                                centerLabel="members"
                            />
                            <ul className="min-w-36 flex-1 divide-y text-sm">
                                {STATUS.map((s) => (
                                    <li key={s.key}>
                                        <Link
                                            href={`/admin/members?status=${s.key}`}
                                            className="hover:bg-muted/60 flex items-center gap-2 rounded px-1 py-2"
                                        >
                                            <span className="size-2.5 rounded-[3px]" style={{ background: s.color }} aria-hidden />
                                            {s.label}
                                            <b className="ml-auto tabular-nums">{(members[s.key] ?? 0).toLocaleString(locale)}</b>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </ChartCard>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <ChartCard title="New members" subtitle={`${stats.totals.joins.toLocaleString(locale)} in ${rangeText}`}>
                        <SeriesChart
                            kind="bars"
                            labels={labels}
                            longLabels={longLabels}
                            series={[{ key: 'joins', label: 'New members', color: VIZ.team, values: stats.series.joins }]}
                            format={(v) => String(v)}
                            height={200}
                        />
                    </ChartCard>

                    <ChartCard title="Payouts releasing · next 7 days" subtitle={`${formatCents(releaseTotal)} leaves the 13-day hold`}>
                        {releases.length === 0 ? (
                            <p className="text-muted-foreground py-10 text-center text-sm">Nothing scheduled.</p>
                        ) : (
                            <SeriesChart
                                kind="bars"
                                labels={releases.map((r) => bucketLabel(r.day, locale))}
                                longLabels={releases.map((r) => bucketLabel(r.day, locale, true))}
                                series={[{ key: 'cents', label: 'Releasing', color: VIZ.active, values: releases.map((r) => r.cents) }]}
                                format={compactCents}
                                tooltipFormat={formatCents}
                                height={200}
                            />
                        )}
                    </ChartCard>

                    <ChartCard
                        title={
                            <span className="flex items-center gap-2">
                                {issues.length > 0 ? (
                                    <AlertTriangle className="size-4 text-amber-600" />
                                ) : (
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                )}
                                Needs attention
                            </span>
                        }
                        subtitle={issues.length > 0 ? 'Tap a row to fix it' : 'All clear'}
                    >
                        {issues.length === 0 ? (
                            <p className="flex items-center gap-2 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                                <CheckCircle2 className="size-4" /> Nothing needs you right now.
                            </p>
                        ) : (
                            <ul className="grid gap-1.5">
                                {issues.map((i) => (
                                    <li key={i.text}>
                                        <Link
                                            href={i.href}
                                            className={cn(
                                                'flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm transition hover:brightness-95',
                                                i.level === 'critical'
                                                    ? 'bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200'
                                                    : 'bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
                                            )}
                                        >
                                            {i.level === 'critical' ? (
                                                <XOctagon className="size-4 shrink-0" />
                                            ) : (
                                                <AlertTriangle className="size-4 shrink-0" />
                                            )}
                                            <span>
                                                <b className="tabular-nums">{i.n}</b> {i.text}
                                            </span>
                                            <ChevronRight className="ml-auto size-4 shrink-0 opacity-60" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ChartCard>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <ChartCard title="Top earners" subtitle={`Net commissions, ${rangeText}`}>
                        <RankList
                            rows={stats.topEarners}
                            color={VIZ.books}
                            format={wholeCents}
                            empty="No commissions in this period."
                            href={(id) => `/admin/members/${id}`}
                        />
                    </ChartCard>
                    <ChartCard title="Top recruiters" subtitle={`New personal members, ${rangeText}`}>
                        <RankList
                            rows={stats.topRecruiters}
                            color={VIZ.team}
                            format={(v) => String(v)}
                            empty="No one joined in this period."
                            href={(id) => `/admin/members/${id}`}
                        />
                    </ChartCard>
                    <ChartCard title="Sales mix" subtitle={`Share of revenue, ${rangeText}`}>
                        <div className="my-2 flex h-5 gap-0.5 overflow-hidden rounded-md" aria-hidden>
                            {stats.totals.revenueCents === 0 ? (
                                <span className="bg-muted w-full" />
                            ) : (
                                <>
                                    <span style={{ width: `${share(stats.totals.booksCents, stats.totals.revenueCents)}%`, background: VIZ.books }} />
                                    <span className="flex-1" style={{ background: VIZ.clothing }} />
                                </>
                            )}
                        </div>
                        <ul className="divide-y text-sm">
                            <li className="flex items-center gap-2 py-2">
                                <span className="size-2.5 rounded-[3px]" style={{ background: VIZ.books }} aria-hidden />
                                Books Package
                                <b className="ml-auto tabular-nums">
                                    {wholeCents(stats.totals.booksCents)} · {share(stats.totals.booksCents, stats.totals.revenueCents)}%
                                </b>
                            </li>
                            <li className="flex items-center gap-2 py-2">
                                <span className="size-2.5 rounded-[3px]" style={{ background: VIZ.clothing }} aria-hidden />
                                Clothing (Shopify)
                                <b className="ml-auto tabular-nums">
                                    {wholeCents(stats.totals.clothingCents)} · {share(stats.totals.clothingCents, stats.totals.revenueCents)}%
                                </b>
                            </li>
                            <li className="flex items-center gap-2 py-2">
                                <Repeat className="text-muted-foreground size-4" aria-hidden />
                                Members on Books auto-ship
                                <b className="ml-auto tabular-nums">{stats.autoshipActive.toLocaleString(locale)}</b>
                            </li>
                        </ul>
                        <div className="mt-2">
                            <Legend
                                items={[
                                    { label: 'Books', color: VIZ.books },
                                    { label: 'Clothing', color: VIZ.clothing },
                                ]}
                            />
                        </div>
                    </ChartCard>
                </div>

                <ChartCard
                    title="Recent admin and system activity"
                    action={
                        <Link href="/admin/audit-log" className="text-primary text-xs font-semibold hover:underline">
                            Audit log
                        </Link>
                    }
                >
                    <ul className="divide-y text-sm">
                        {activity.map((a) => (
                            <li key={a.id} className="flex flex-wrap justify-between gap-2 py-2">
                                <span className="font-mono text-xs">{a.action}</span>
                                <span className="text-muted-foreground min-w-0 flex-1 truncate">{a.reason}</span>
                                <span className="text-muted-foreground">{formatDateTime(a.at)}</span>
                            </li>
                        ))}
                    </ul>
                </ChartCard>
            </div>
        </AppLayout>
    );
}
