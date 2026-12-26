import BadgeIcon from '@/components/cng/badge-icon';
import ChartCard, { DataTable, Legend } from '@/components/cng/charts/chart-card';
import KpiTile from '@/components/cng/charts/kpi-tile';
import ProgressRing from '@/components/cng/charts/progress-ring';
import SeriesChart from '@/components/cng/charts/series-chart';
import { bucketLabel, change, compactCents, VIZ, wholeCents } from '@/components/cng/charts/theme';
import CommissionLineRow from '@/components/cng/commission-line';
import CyclePlan from '@/components/cng/cycle-plan';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import InstallApp from '@/components/cng/install-app';
import OnboardingChecklist, { type ChecklistStep } from '@/components/cng/onboarding-checklist';
import StatusBadge from '@/components/cng/status-badge';
import WalletClock, { type WalletClockProps } from '@/components/cng/wallet-clock';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { __, useLocaleTag } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { type BreadcrumbItem, type MemberStatus, type SharedData } from '@/types';
import { type CommissionLine, type DeflationMeter, formatDate, type MemberStatusInfo } from '@/types/commerce';
import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle, Check, Copy, DollarSign, Network, PartyPopper, Rows3, Share2, ShoppingBag, UserCheck, Users } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface Trends {
    months: string[];
    books: number[];
    clothing: number[];
    net: number[];
    thisMonthCents: number;
    lastMonthCents: number;
    teamJoins: number[];
    teamSize: number[];
    teamActive: number;
}

interface Props {
    me: MemberStatusInfo;
    checklist: ChecklistStep[];
    followUps: number;
    celebrations: { memberId: number; name: string; mine: boolean; label: string; icon: string; earnedAt: string }[];
    team: Record<number, Partial<Record<MemberStatus, number>>>;
    trends: Trends;
    money: {
        availableCents: number;
        heldCents: number;
        nextRelease: { at: string; cents: number } | null;
        deflation: DeflationMeter;
        recent: CommissionLine[];
        nextPayout: WalletClockProps['nextPayout'];
    };
}

/** Team status groups shown on the level bars, in a fixed colour order. */
const LEVEL_GROUPS: { key: 'active' | 'dormant' | 'pending'; label: string; color: string }[] = [
    { key: 'active', label: 'Active', color: VIZ.active },
    { key: 'dormant', label: 'Dormant', color: VIZ.restart },
    { key: 'pending', label: 'Pending', color: VIZ.team },
];

function greeting(): string {
    const h = new Date().getHours();
    if (h < 12) return __('Good morning');
    if (h < 18) return __('Good afternoon');
    return __('Good evening');
}

/** The next clothing goal this cycle: the minimum to qualify, then each CP rank. */
function clothingGoal(me: MemberStatusInfo): { pct: number; label: string; text: string; targetCents: number | null } {
    const cents = me.cycle?.clothingCents ?? 0;
    if (!me.cycle) return { pct: 0, label: '—', text: __('Your cycle starts with your next Books purchase.'), targetCents: null };
    if (me.cycle.cpRank === null) {
        const target = me.clothingMinimumCents;
        return {
            pct: cents / target,
            label: `${Math.min(100, Math.floor((cents / target) * 100))}%`,
            text: __('Buy :need more of your own clothing by :date to earn on your team’s clothing.', {
                need: formatCents(Math.max(0, target - cents)),
                date: formatDate(me.cycle.resetsOn),
            }),
            targetCents: target,
        };
    }
    if (me.cycle.nextRank) {
        const target = cents + me.cycle.nextRank.needCents;
        return {
            pct: cents / target,
            label: `CP${me.cycle.cpRank}`,
            text: __(':need more of your own clothing this cycle reaches CP:rank', {
                need: formatCents(me.cycle.nextRank.needCents),
                rank: me.cycle.nextRank.rank,
            }),
            targetCents: target,
        };
    }
    return { pct: 1, label: `CP${me.cycle.cpRank}`, text: __('Top rank this cycle'), targetCents: null };
}

/** D3 · Dashboard (active) and D4 · Dashboard (dormant). Sprint 27: KPI tiles and charts. */
export default function Dashboard({ me, checklist, followUps, celebrations, team, trends, money }: Props) {
    const { auth } = usePage<SharedData>().props;
    const locale = useLocaleTag();
    const getInitials = useInitials();
    const [copied, setCopied] = useState(false);
    const cycle = me.cycle;
    const dormant = me.dormant;
    const goal = clothingGoal(me);
    const firstName = auth.user.name.split(' ')[0];

    const teamTotal = trends.teamSize[trends.teamSize.length - 1] ?? 0;
    const newThisMonth = trends.teamJoins[trends.teamJoins.length - 1] ?? 0;
    const monthLabels = trends.months.map((m) => bucketLabel(m, locale));
    const monthLong = trends.months.map((m) => bucketLabel(m, locale, true));
    const levelTotals = [1, 2, 3, 4, 5].map((l) => Object.values(team[l] ?? {}).reduce((a, b) => a + (b ?? 0), 0));
    const levelMax = Math.max(1, ...levelTotals);

    const copy = async () => {
        await navigator.clipboard.writeText(me.link);
        setCopied(true);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={__('Dashboard')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                {/* Header */}
                <header className="flex flex-wrap items-center gap-3 md:gap-4">
                    <div className="flex min-w-0 items-center gap-3 md:gap-4">
                        <span className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-[#990000] to-[#5c0000] text-lg font-bold text-white shadow-sm md:size-14">
                            {auth.user.avatar ? (
                                <img src={auth.user.avatar} alt="" className="size-full object-cover" />
                            ) : (
                                getInitials(auth.user.name)
                            )}
                        </span>
                        <div className="min-w-0">
                            <h1 className="text-xl font-semibold tracking-tight md:text-2xl">
                                {greeting()}, {firstName}
                            </h1>
                            <p className="text-muted-foreground text-sm">
                                {__('ID')} {me.id}
                                {me.sponsor && ` · ${__('Sponsor')} ${me.sponsor.name} (${me.sponsor.id})`}
                                {cycle && ` · ${__('Day :day of :days', { day: cycle.day, days: cycle.days })}`}
                            </p>
                        </div>
                    </div>
                    <StatusBadge status={me.status} />
                    <div className="flex w-full gap-2 sm:ml-auto sm:w-auto">
                        <Button asChild variant="outline" className="min-h-11 flex-1 sm:flex-none">
                            <Link href="/share">
                                <Share2 className="size-4" /> {__('Share my link')}
                            </Link>
                        </Button>
                        <Button asChild className="min-h-11 flex-1 bg-[#990000] hover:bg-[#7a0000] sm:flex-none">
                            <Link href="/shop">
                                <ShoppingBag className="size-4" /> {__('Shop clothing')}
                            </Link>
                        </Button>
                    </div>
                </header>

                {dormant && (
                    <div className="flex flex-col gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-800 dark:bg-amber-950/40">
                        <div className="flex gap-3">
                            <AlertTriangle className="mt-0.5 size-5 shrink-0 text-amber-700 dark:text-amber-300" />
                            <div>
                                <p className="font-semibold text-amber-900 dark:text-amber-100">
                                    {dormant.daysLeft} {__('day')}
                                    {dormant.daysLeft === 1 ? '' : 's'} {__('left to keep your place')}
                                </p>
                                <p className="text-sm text-amber-900/80 dark:text-amber-200/90">
                                    {__(
                                        "Your account is dormant because there was no Books purchase in your last cycle. While dormant you earn $0.00 and your team's purchases pay nothing through you. Buy a Books Package by",
                                    )}{' '}
                                    <strong>{formatDate(dormant.deadline)}</strong> {__('to become active again — your place in the tree is kept.')}
                                </p>
                            </div>
                        </div>
                        <Button asChild className="shrink-0 bg-[#990000] hover:bg-[#7a0000]">
                            <Link href="/books">{__('Buy Books & restart')}</Link>
                        </Button>
                    </div>
                )}

                {/* Sprint 25 · payment clock and wallet first */}
                <WalletClock
                    availableCents={money.availableCents}
                    heldCents={money.heldCents}
                    nextRelease={money.nextRelease}
                    nextPayout={money.nextPayout}
                />

                {/* KPI tiles */}
                <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <KpiTile
                        hero
                        label={__('Earned this month')}
                        value={wholeCents(trends.thisMonthCents)}
                        icon={DollarSign}
                        color={VIZ.books}
                        delta={change(trends.thisMonthCents, trends.lastMonthCents)}
                        deltaLabel={__('vs last month')}
                        hint={__('Your own commissions, after deflation')}
                        spark={trends.net}
                        href="/commissions"
                    />
                    <KpiTile
                        label={__('Active in my team')}
                        value={`${teamTotal === 0 ? 0 : Math.round((trends.teamActive / teamTotal) * 100)}%`}
                        icon={UserCheck}
                        color={VIZ.active}
                        hint={__(':active of :total people are active this cycle', { active: trends.teamActive, total: teamTotal })}
                        href="/team/health"
                    >
                        <div className="bg-muted mt-auto h-2 overflow-hidden rounded-full" aria-hidden>
                            <div
                                className="h-full rounded-full"
                                style={{ width: `${teamTotal === 0 ? 0 : (trends.teamActive / teamTotal) * 100}%`, background: VIZ.active }}
                            />
                        </div>
                    </KpiTile>
                    <KpiTile
                        label={__('Team size')}
                        value={teamTotal.toLocaleString(locale)}
                        icon={Users}
                        color={VIZ.team}
                        hint={__(':new new this month · :active active', { new: newThisMonth, active: trends.teamActive })}
                        spark={trends.teamSize}
                        href="/team"
                    />
                    <KpiTile
                        label={__('Clothing this cycle')}
                        value={
                            <>
                                {wholeCents(cycle?.clothingCents ?? 0)}
                                {goal.targetCents !== null && (
                                    <span className="text-muted-foreground text-sm font-semibold"> / {wholeCents(goal.targetCents)}</span>
                                )}
                            </>
                        }
                        icon={ShoppingBag}
                        color={VIZ.clothing}
                        hint={goal.text}
                        href="/shop"
                    >
                        <div className="bg-muted mt-auto h-2 overflow-hidden rounded-full" aria-hidden>
                            <div className="h-full rounded-full" style={{ width: `${Math.min(100, goal.pct * 100)}%`, background: VIZ.clothing }} />
                        </div>
                    </KpiTile>
                </div>

                {/* Earnings + progress */}
                <div className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <ChartCard
                        title={__('My earnings')}
                        subtitle={__('Last 6 months, after deflation')}
                        legend={[
                            { label: __('Books'), color: VIZ.books },
                            { label: __('Clothing'), color: VIZ.clothing },
                        ]}
                        action={
                            <Link href="/commissions" className="text-primary text-xs font-semibold hover:underline">
                                {__('See all')}
                            </Link>
                        }
                    >
                        <SeriesChart
                            kind="bars"
                            labels={monthLabels}
                            longLabels={monthLong}
                            series={[
                                { key: 'books', label: __('Books'), color: VIZ.books, values: trends.books },
                                { key: 'clothing', label: __('Clothing'), color: VIZ.clothing, values: trends.clothing },
                            ]}
                            format={compactCents}
                            tooltipFormat={formatCents}
                            totalLabel={__('Total')}
                            highlightLast
                            height={340}
                        />
                        <DataTable
                            caption={__('My earnings')}
                            head={[__('Month'), __('Books'), __('Clothing')]}
                            rows={trends.months.map((m, i) => [monthLong[i], formatCents(trends.books[i]), formatCents(trends.clothing[i])])}
                        />
                    </ChartCard>

                    <ChartCard title={__('My progress')} subtitle={__('Your next step this cycle')}>
                        <div className="flex items-center gap-4">
                            <ProgressRing value={goal.pct} color={VIZ.clothing} label={goal.label} sub={__('clothing')} />
                            <div className="text-sm leading-relaxed">
                                <p className="font-semibold">
                                    {cycle
                                        ? __('Cycle :number · day :day of :days', { number: cycle.number, day: cycle.day, days: cycle.days })
                                        : __('No cycle yet')}
                                </p>
                                <p className="text-muted-foreground">{goal.text}</p>
                            </div>
                        </div>
                        <ul className="mt-4 grid gap-2 text-sm">
                            <ProgressRow
                                done={!!cycle?.hasBooks}
                                label={cycle?.hasBooks ? __('Books purchase made this cycle') : __('Buy Books this cycle to stay active')}
                                href="/books"
                            />
                            <ProgressRow
                                done={me.clothingQualified}
                                label={me.clothingQualified ? __('Clothing earnings unlocked') : goal.text}
                                href="/shop"
                            />
                            <ProgressRow
                                done={!!me.autoship && me.autoship.status === 'active'}
                                label={
                                    me.autoship
                                        ? me.autoship.status === 'past_due'
                                            ? __('Auto-ship payment declined')
                                            : __('Auto-ship on · next :date', { date: formatDate(me.autoship.nextChargeOn) })
                                        : me.clothingNeedsAutoship
                                          ? __('Turn on auto-ship to unlock clothing earnings')
                                          : __('Optional: turn on auto-ship')
                                }
                                href="/books"
                            />
                        </ul>
                        <div className="mt-4 border-t pt-3">
                            <p className="text-muted-foreground mb-1 text-xs font-semibold">{__('Deflation this cycle (Levels 2–5)')}</p>
                            <DeflationMeterBar meter={money.deflation} />
                        </div>
                    </ChartCard>
                </div>

                {/* Team */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <ChartCard title={__('My team by level')} subtitle={__(':count people across 5 levels', { count: teamTotal })}>
                        <ul className="grid gap-2.5">
                            {[1, 2, 3, 4, 5].map((lvl, i) => (
                                <li key={lvl} className="grid grid-cols-[3.5rem_1fr_2rem] items-center gap-2 text-xs">
                                    <span className="text-muted-foreground">
                                        {__('Level')} {lvl}
                                    </span>
                                    <span className="flex h-3.5 gap-0.5" aria-hidden>
                                        {LEVEL_GROUPS.map((g) => {
                                            const n = team[lvl]?.[g.key] ?? 0;
                                            return n > 0 ? (
                                                <span
                                                    key={g.key}
                                                    className="rounded-[3px]"
                                                    style={{ width: `${(n / levelMax) * 100}%`, background: g.color }}
                                                />
                                            ) : null;
                                        })}
                                        {levelTotals[i] === 0 && <span className="bg-muted w-full rounded-[3px]" />}
                                    </span>
                                    <b className="text-right tabular-nums">{levelTotals[i]}</b>
                                </li>
                            ))}
                        </ul>
                        <DataTable
                            caption={__('My team by level')}
                            head={[__('Level'), ...LEVEL_GROUPS.map((g) => __(g.label))]}
                            rows={[1, 2, 3, 4, 5].map((l) => [l, ...LEVEL_GROUPS.map((g) => team[l]?.[g.key] ?? 0)])}
                        />
                        <div className="mt-3">
                            <Legend items={LEVEL_GROUPS.map((g) => ({ label: __(g.label), color: g.color }))} />
                        </div>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button asChild size="sm" variant="outline">
                                <Link href="/team">
                                    <Network className="size-4" /> {__('Open tree')}
                                </Link>
                            </Button>
                            <Button asChild size="sm" variant="outline">
                                <Link href="/team?view=list">
                                    <Rows3 className="size-4" /> {__('Downline list')}
                                </Link>
                            </Button>
                        </div>
                    </ChartCard>

                    <ChartCard title={__('Team growth')} subtitle={__('New people joining each month')}>
                        <SeriesChart
                            kind="bars"
                            labels={monthLabels}
                            longLabels={monthLong}
                            series={[{ key: 'joins', label: __('New members'), color: VIZ.team, values: trends.teamJoins }]}
                            format={(v) => String(v)}
                            height={210}
                        />
                        <DataTable
                            caption={__('Team growth')}
                            head={[__('Month'), __('New members'), __('Team size')]}
                            rows={trends.months.map((m, i) => [monthLong[i], trends.teamJoins[i], trends.teamSize[i]])}
                        />
                    </ChartCard>
                </div>

                <InstallApp />

                {followUps > 0 && (
                    <div className="bg-card flex flex-col gap-3 rounded-2xl border border-amber-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900">
                        <div>
                            <p className="font-semibold">
                                {followUps === 1
                                    ? __('1 person in your team needs a nudge')
                                    : __(':count people in your team need a nudge', { count: followUps })}
                            </p>
                            <p className="text-muted-foreground text-sm">
                                {__('Declined auto-ship payments, cycles ending without Books, and dormant members who can still restart.')}
                            </p>
                        </div>
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href="/team/follow-ups">{__('See who')}</Link>
                        </Button>
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-2 [&>*]:min-w-0">
                    <OnboardingChecklist steps={checklist} />
                    <CyclePlan me={me} />
                </div>

                {/* Latest earnings, celebrations, link */}
                <div className="grid gap-4 lg:grid-cols-3 lg:grid-rows-[auto_1fr]">
                    <ChartCard title={__('Recent commissions')} className="lg:col-span-2 lg:row-span-2">
                        {money.recent.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{__('None yet — share your link to start earning.')}</p>
                        ) : (
                            <ul className="divide-y">
                                {money.recent.map((line) => (
                                    <CommissionLineRow key={line.id} line={line} />
                                ))}
                            </ul>
                        )}
                    </ChartCard>

                    <ChartCard
                        title={
                            <span className="flex items-center gap-2">
                                <PartyPopper className="size-4 text-[#990000] dark:text-red-400" aria-hidden /> {__('Celebrations in your team')}
                            </span>
                        }
                        action={
                            <Link href="/celebrations" className="text-primary text-xs font-semibold hover:underline">
                                {__('See all')}
                            </Link>
                        }
                    >
                        {celebrations.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{__('New badges in your team show here.')}</p>
                        ) : (
                            <ul className="divide-y">
                                {celebrations.map((c, i) => (
                                    <li key={i} className="flex items-center gap-3 py-2 text-sm">
                                        <BadgeIcon icon={c.icon} className="size-8 ring-2" />
                                        <span>
                                            <span className="font-medium">{c.mine ? __('You') : c.name}</span> · {c.label}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ChartCard>

                    <ChartCard title={__('Your personal link · ID') + ' ' + me.id}>
                        <p className="bg-muted rounded-lg px-3 py-2 text-sm font-medium break-all">{me.link}</p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <Button variant="outline" onClick={copy}>
                                {copied ? <Check className="size-4" /> : <Copy className="size-4" />} {copied ? __('Copied') : __('Copy link')}
                            </Button>
                            <Button asChild className="bg-[#990000] hover:bg-[#7a0000]">
                                <Link href="/share">
                                    <Share2 className="size-4" /> {__('Share & QR code')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/shop">{__('Share the clothing collection')}</Link>
                            </Button>
                        </div>
                    </ChartCard>
                </div>
            </div>
        </AppLayout>
    );
}

function ProgressRow({ done, label, href }: { done: boolean; label: string; href: string }) {
    return (
        <li>
            <Link href={href} className="hover:bg-muted/60 flex items-center gap-2.5 rounded-lg px-1 py-1">
                <span
                    className={
                        done
                            ? 'grid size-5 shrink-0 place-items-center rounded-full bg-emerald-600 text-white'
                            : 'border-muted-foreground/40 size-5 shrink-0 rounded-full border-2'
                    }
                    aria-hidden
                >
                    {done && <Check className="size-3.5" />}
                </span>
                <span className={done ? '' : 'font-medium'}>{label}</span>
                <span className="sr-only">{done ? __('Done') : __('To do')}</span>
            </Link>
        </li>
    );
}
