import BadgeIcon from '@/components/cng/badge-icon';
import CommissionLineRow from '@/components/cng/commission-line';
import CyclePlan from '@/components/cng/cycle-plan';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import InstallApp from '@/components/cng/install-app';
import OnboardingChecklist, { type ChecklistStep } from '@/components/cng/onboarding-checklist';
import StatusBadge from '@/components/cng/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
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
    celebrations: { memberId: number; name: string; mine: boolean; label: string; icon: string; earnedAt: string }[];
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
export default function Dashboard({ me, checklist, followUps, celebrations, team, money }: Props) {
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
            <Head title={__('Dashboard')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {__('Welcome back,')} {auth.user.name}
                    </h1>
                    <StatusBadge status={me.status} />
                    <span className="text-muted-foreground text-sm">
                        {__('ID')} {me.id}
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
                                        {dormant.daysLeft} {__('day')}
                                        {dormant.daysLeft === 1 ? '' : 's'} {__('left to keep your place')}
                                    </CardTitle>
                                    <CardDescription className="text-amber-900/80">
                                        {__(
                                            "Your account is dormant because there was no Books purchase in your last cycle. While dormant you earn $0.00 and your team's purchases pay nothing through you. Buy a Books Package by",
                                        )}{' '}
                                        <strong>{formatDate(dormant.deadline)}</strong>{' '}
                                        {__('to become active again — your place in the tree is kept.')}
                                    </CardDescription>
                                </div>
                            </div>
                            <div className="flex shrink-0 gap-2">
                                <Button asChild className="bg-[#990000] hover:bg-[#7a0000]">
                                    <Link href="/books">{__('Buy Books & restart')}</Link>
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
                                    {followUps === 1
                                        ? __('1 person in your team needs a nudge')
                                        : __(':count people in your team need a nudge', { count: followUps })}
                                </CardTitle>
                                <CardDescription>
                                    {__('Declined auto-ship payments, cycles ending without Books, and dormant members who can still restart.')}
                                </CardDescription>
                            </div>
                            <Button asChild variant="outline" className="min-h-11">
                                <Link href="/team/follow-ups">{__('See who')}</Link>
                            </Button>
                        </CardHeader>
                    </Card>
                )}

                {celebrations.length > 0 && (
                    <Card>
                        <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="grid gap-3">
                                <CardTitle className="text-base">{__('Celebrations in your team')}</CardTitle>
                                <ul className="flex flex-wrap gap-x-6 gap-y-2">
                                    {celebrations.map((c, i) => (
                                        <li key={i} className="flex items-center gap-2 text-sm">
                                            <BadgeIcon icon={c.icon} className="size-8 ring-2" />
                                            <span>
                                                <span className="font-medium">{c.mine ? __('You') : c.name}</span> · {c.label}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <Button asChild variant="outline" className="min-h-11">
                                <Link href="/celebrations">{__('See all')}</Link>
                            </Button>
                        </CardHeader>
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-2 [&>*]:min-w-0">
                    <OnboardingChecklist steps={checklist} />
                    <CyclePlan me={me} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Stat
                        label={__('Status')}
                        value={dormant ? __('Dormant') : me.status === 'active' ? __('Active') : __('Pending')}
                        tone={dormant ? 'warn' : 'good'}
                        hint={
                            dormant
                                ? __('Dormant since :since', { since: formatDate(dormant.since) })
                                : cycle?.hasBooks
                                  ? __('Books purchase made this cycle')
                                  : __('Buy Books this cycle to stay active')
                        }
                    />
                    <Stat
                        label={__('30-day cycle')}
                        value={cycle ? __('Day :day of :days', { day: cycle.day, days: cycle.days }) : '—'}
                        hint={
                            cycle ? __('Resets on :resetsOn', { resetsOn: formatDate(cycle.resetsOn) }) : __('Starts with your next Books purchase')
                        }
                    />
                    <Stat
                        label={__('Books auto-ship')}
                        value={me.autoship ? (me.autoship.status === 'past_due' ? __('Payment declined') : __('On')) : __('Off')}
                        tone={me.autoship?.status === 'past_due' ? 'warn' : undefined}
                        hint={
                            me.autoship ? (
                                <>
                                    {me.autoship.status === 'past_due'
                                        ? __('Retrying :date · ', { date: formatDate(me.autoship.nextRetryOn) })
                                        : __('Next :date · ', { date: formatDate(me.autoship.nextChargeOn) })}
                                    {me.autoship.card}
                                </>
                            ) : (
                                <Link href="/books" className="underline">
                                    {__('Turn on auto-ship to unlock clothing earnings')}
                                </Link>
                            )
                        }
                    />
                    <Stat
                        label={__('Clothing rank')}
                        value={cycle?.cpRank ? `CP${cycle.cpRank}` : __('Not ranked')}
                        tone={me.clothingQualified ? 'good' : undefined}
                        hint={
                            cycle?.nextRank
                                ? __(':need more of your own clothing this cycle reaches CP:rank', {
                                      need: formatCents(cycle.nextRank.needCents),
                                      rank: cycle.nextRank.rank,
                                  })
                                : cycle?.cpRank
                                  ? __('Top rank this cycle')
                                  : __('Own clothing over :clothingMinimum this cycle starts at CP1', {
                                        clothingMinimum: formatCents(me.clothingMinimumCents - 1),
                                    })
                        }
                    />
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <Stat
                        label={__('Withdrawable now')}
                        value={formatCents(money.availableCents)}
                        tone={money.availableCents < 0 ? 'warn' : 'good'}
                        hint={
                            <Link href="/wallet" className="underline">
                                {__('Open wallet')}
                            </Link>
                        }
                    />
                    <Stat
                        label={__('In the 13-day hold')}
                        value={formatCents(money.heldCents)}
                        hint={
                            money.nextRelease
                                ? `Next: ${formatCents(money.nextRelease.cents)} on ${formatDateTime(money.nextRelease.at)}`
                                : __('Nothing on hold')
                        }
                    />
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">
                                {__('Deflation this cycle (Levels 2–5)')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <DeflationMeterBar meter={money.deflation} />
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2 [&>*]:min-w-0">
                    <Card>
                        <CardHeader className="flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-base">{__('My team by level')}</CardTitle>
                                <CardDescription>
                                    {__('Earnings come from 5 levels. Amber means dormant: they need a Books purchase to keep their place.')}
                                </CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/team">
                                    <Network className="size-4" /> {__('Open')}
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="py-1 font-semibold">{__('Level')}</th>
                                        <th className="py-1 text-right font-semibold">{__('Active')}</th>
                                        <th className="py-1 text-right font-semibold">{__('Dormant')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {[1, 2, 3, 4, 5].map((level) => (
                                        <tr key={level} className="border-t">
                                            <td className="py-1.5">
                                                {__('Level')} {level}
                                            </td>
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
                                {__('Your personal link · ID')} {me.id}
                            </CardDescription>
                            <CardTitle className="text-lg break-all">{me.link}</CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={copy}>
                                <Copy className="size-4" /> {copied ? __('Copied') : __('Copy link')}
                            </Button>
                            <Button asChild className="bg-[#990000] hover:bg-[#7a0000]">
                                <Link href="/share">
                                    <Share2 className="size-4" /> {__('Share & QR code')}
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href="/shop">{__('Share the clothing collection')}</Link>
                            </Button>
                        </CardContent>
                        <CardContent className="border-t pt-4">
                            <p className="mb-1 text-sm font-semibold">{__('Recent commissions')}</p>
                            {money.recent.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{__('None yet — share your link to start earning.')}</p>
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
