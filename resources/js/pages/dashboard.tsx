import CommissionLineRow from '@/components/cng/commission-line';
import CyclePlan from '@/components/cng/cycle-plan';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import InstallApp from '@/components/cng/install-app';
import OnboardingChecklist, { type ChecklistStep } from '@/components/cng/onboarding-checklist';
import StatusBadge from '@/components/cng/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type MemberStatus, type SharedData } from '@/types';
import { type CommissionLine, type DeflationMeter, formatDate, formatDateTime, type MemberStatusInfo } from '@/types/commerce';
import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle, Copy, Network, Share2 } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface Props {
    me: MemberStatusInfo;
    checklist: ChecklistStep[];
    followUps: number;
    team: Record<number, Partial<Record<MemberStatus, number>>>;
    money: {
        availableCents: number;
        heldCents: number;
        nextRelease: { at: string; cents: number } | null;
        deflation: DeflationMeter;
        recent: CommissionLine[];
    };
}

function Stat({ label, value, hint, tone }: { label: string; value: string; hint?: React.ReactNode; tone?: 'good' | 'warn' }) {
    return (
        <Card>
            <CardHeader className="pb-2">
                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{label}</CardDescription>
                <CardTitle className={cn('text-xl', tone === 'warn' && 'text-amber-700', tone === 'good' && 'text-emerald-700')}>{value}</CardTitle>
            </CardHeader>
            {hint && <CardContent className="text-muted-foreground text-sm">{hint}</CardContent>}
        </Card>
    );
}

/** D3 · Dashboard (active) and D4 · Dashboard (dormant). */
export default function Dashboard({ me, checklist, followUps, team, money }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [copied, setCopied] = useState(false);
    const cycle = me.cycle;
    const dormant = me.dormant;

    const copy = async () => {
        await navigator.clipboard.writeText(me.link);
        setCopied(true);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Welcome back, {auth.user.name}</h1>
                    <StatusBadge status={me.status} />
                    <span className="text-muted-foreground text-sm">
                        ID {me.id}
                        {me.sponsor && ` · Sponsor ${me.sponsor.name} (${me.sponsor.id})`}
                    </span>
                </div>

                {dormant && (
                    <Card className="border-amber-300 bg-amber-50">
                        <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex gap-3">
                                <AlertTriangle className="mt-0.5 size-5 shrink-0 text-amber-700" />
                                <div>
                                    <CardTitle className="text-lg text-amber-900">
                                        {dormant.daysLeft} day{dormant.daysLeft === 1 ? '' : 's'} left to keep your place
                                    </CardTitle>
                                    <CardDescription className="text-amber-900/80">
                                        Your account is dormant because there was no Books purchase in your last cycle. While dormant you earn $0.00
                                        and your team's purchases pay nothing through you. Buy a Books Package by{' '}
                                        <strong>{formatDate(dormant.deadline)}</strong> to become active again — your place in the tree is kept.
                                    </CardDescription>
                                </div>
                            </div>
                            <div className="flex shrink-0 gap-2">
                                <Button asChild className="bg-[#0F7B6C] hover:bg-[#0c6a5d]">
                                    <Link href="/books">Buy Books &amp; restart</Link>
                                </Button>
                            </div>
                        </CardHeader>
                    </Card>
                )}

                <InstallApp />

                {followUps > 0 && (
                    <Card className="border-amber-200">
                        <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-base">
                                    {followUps} {followUps === 1 ? 'person' : 'people'} in your team need a nudge
                                </CardTitle>
                                <CardDescription>
                                    Declined auto-ship payments, cycles ending without Books, and dormant members who can still restart.
                                </CardDescription>
                            </div>
                            <Button asChild variant="outline" className="min-h-11">
                                <Link href="/team/follow-ups">See who</Link>
                            </Button>
                        </CardHeader>
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <OnboardingChecklist steps={checklist} />
                    <CyclePlan me={me} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label="Status"
                        value={dormant ? 'Dormant' : me.status === 'active' ? 'Active' : 'Pending'}
                        tone={dormant ? 'warn' : 'good'}
                        hint={
                            dormant
                                ? `Dormant since ${formatDate(dormant.since)}`
                                : cycle?.hasBooks
                                  ? 'Books purchase made this cycle'
                                  : 'Buy Books this cycle to stay active'
                        }
                    />
                    <Stat
                        label="30-day cycle"
                        value={cycle ? `Day ${cycle.day} of ${cycle.days}` : '—'}
                        hint={cycle ? `Resets on ${formatDate(cycle.resetsOn)}` : 'Starts with your next Books purchase'}
                    />
                    <Stat
                        label="Books auto-ship"
                        value={me.autoship ? (me.autoship.status === 'past_due' ? 'Payment declined' : 'On') : 'Off'}
                        tone={me.autoship?.status === 'past_due' ? 'warn' : undefined}
                        hint={
                            me.autoship ? (
                                <>
                                    {me.autoship.status === 'past_due'
                                        ? `Retrying ${formatDate(me.autoship.nextRetryOn)} · `
                                        : `Next ${formatDate(me.autoship.nextChargeOn)} · `}
                                    {me.autoship.card}
                                </>
                            ) : (
                                <Link href="/books" className="underline">
                                    Turn on auto-ship to unlock clothing earnings
                                </Link>
                            )
                        }
                    />
                    <Stat
                        label="Clothing rank"
                        value={cycle?.cpRank ? `CP${cycle.cpRank}` : 'Not ranked'}
                        tone={me.clothingQualified ? 'good' : undefined}
                        hint={
                            cycle?.nextRank
                                ? `${formatCents(cycle.nextRank.needCents)} more of your own clothing this cycle reaches CP${cycle.nextRank.rank}`
                                : cycle?.cpRank
                                  ? 'Top rank this cycle'
                                  : `Own clothing over ${formatCents(me.clothingMinimumCents - 1)} this cycle starts at CP1`
                        }
                    />
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Stat
                        label="Withdrawable now"
                        value={formatCents(money.availableCents)}
                        tone={money.availableCents < 0 ? 'warn' : 'good'}
                        hint={
                            <Link href="/wallet" className="underline">
                                Open wallet
                            </Link>
                        }
                    />
                    <Stat
                        label="In the 13-day hold"
                        value={formatCents(money.heldCents)}
                        hint={
                            money.nextRelease
                                ? `Next: ${formatCents(money.nextRelease.cents)} on ${formatDateTime(money.nextRelease.at)}`
                                : 'Nothing on hold'
                        }
                    />
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">
                                Deflation this cycle (Levels 2–5)
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <DeflationMeterBar meter={money.deflation} />
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-base">My team by level</CardTitle>
                                <CardDescription>
                                    Earnings come from 5 levels. Amber means dormant: they need a Books purchase to keep their place.
                                </CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/team">
                                    <Network className="size-4" /> Open
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="py-1 font-semibold">Level</th>
                                        <th className="py-1 text-right font-semibold">Active</th>
                                        <th className="py-1 text-right font-semibold">Dormant</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {[1, 2, 3, 4, 5].map((level) => (
                                        <tr key={level} className="border-t">
                                            <td className="py-1.5">Level {level}</td>
                                            <td className="py-1.5 text-right tabular-nums">{team[level]?.active ?? 0}</td>
                                            <td
                                                className={cn(
                                                    'py-1.5 text-right tabular-nums',
                                                    (team[level]?.dormant ?? 0) > 0 && 'font-semibold text-amber-700',
                                                )}
                                            >
                                                {team[level]?.dormant ?? 0}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">
                                Your personal link · ID {me.id}
                            </CardDescription>
                            <CardTitle className="text-lg break-all">{me.link}</CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={copy}>
                                <Copy className="size-4" /> {copied ? 'Copied' : 'Copy link'}
                            </Button>
                            <Button asChild className="bg-[#0F7B6C] hover:bg-[#0c6a5d]">
                                <Link href="/share">
                                    <Share2 className="size-4" /> Share &amp; QR code
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/shop">Share the clothing collection</Link>
                            </Button>
                        </CardContent>
                        <CardContent className="border-t pt-4">
                            <p className="mb-1 text-sm font-semibold">Recent commissions</p>
                            {money.recent.length === 0 ? (
                                <p className="text-muted-foreground text-sm">None yet — share your link to start earning.</p>
                            ) : (
                                <ul className="divide-y">
                                    {money.recent.map((line) => (
                                        <CommissionLineRow key={line.id} line={line} />
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
