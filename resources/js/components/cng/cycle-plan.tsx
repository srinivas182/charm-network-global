import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { type MemberStatusInfo, formatDate } from '@/types/commerce';
import { Link } from '@inertiajs/react';
import { BookOpen, CalendarClock, Shirt, TrendingUp } from 'lucide-react';

function Bar({ value, max, label }: { value: number; max: number; label: string }) {
    const pct = max <= 0 ? 0 : Math.min(100, Math.round((value / max) * 100));

    return (
        <div
            className="bg-muted h-2 overflow-hidden rounded-full"
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={pct}
        >
            <div className="h-full rounded-full bg-[#990000]" style={{ width: `${pct}%` }} />
        </div>
    );
}

/** This cycle at a glance: days left, Books done or not, clothing qualification and the next clothing rank. */
export default function CyclePlan({ me }: { me: MemberStatusInfo }) {
    const cycle = me.cycle;

    if (!cycle || me.dormant) {
        return null;
    }

    const daysLeft = Math.max(0, cycle.days - cycle.day + 1);
    const minimum = me.clothingMinimumCents;
    const toQualify = Math.max(0, minimum - cycle.clothingCents);
    const autoshipCovers = me.autoship?.status === 'active' && !me.autoship.skipped && me.autoship.nextChargeOn < cycle.resetsOn;

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <CalendarClock className="size-4" aria-hidden /> {__('Your cycle plan')}
                </CardTitle>
                <CardDescription>
                    {daysLeft} {__('day')}
                    {daysLeft === 1 ? '' : 's'} {__('left · resets on')} {formatDate(cycle.resetsOn)}
                </CardDescription>
                <Bar value={cycle.day} max={cycle.days} label={__('Days through this cycle')} />
            </CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-3">
                <div className="grid content-start gap-1">
                    <p className="flex items-center gap-2 text-sm font-medium">
                        <BookOpen className="size-4" aria-hidden /> {__('Books this cycle')}
                    </p>
                    {cycle.hasBooks ? (
                        <p className="text-sm text-emerald-700">{__('Done. You stay active and earn this cycle.')}</p>
                    ) : autoshipCovers ? (
                        <p className="text-sm">
                            {__('Auto-ship buys it on')} {formatDate(me.autoship?.nextChargeOn)}.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm text-amber-800">
                                {__('Not yet. Buy before')} {formatDate(cycle.resetsOn)} {__('to stay active.')}
                            </p>
                            <Button asChild size="sm" className="w-fit bg-[#990000] hover:bg-[#7a0000]">
                                <Link href="/books">{__('Buy Books')}</Link>
                            </Button>
                        </>
                    )}
                </div>
                <div className="grid content-start gap-1">
                    <p className="flex items-center gap-2 text-sm font-medium">
                        <Shirt className="size-4" aria-hidden /> {__('Clothing earnings')}
                    </p>
                    <Bar value={cycle.clothingCents} max={minimum} label={__('Clothing purchases toward qualifying')} />
                    <p className="text-sm">
                        {toQualify === 0
                            ? __('Qualified: :clothing bought this cycle.', { clothing: formatCents(cycle.clothingCents) })
                            : __(':toQualify more of your own clothing to qualify (:minimum a cycle).', {
                                  toQualify: formatCents(toQualify),
                                  minimum: formatCents(minimum),
                              })}
                    </p>
                    {me.clothingNeedsAutoship && !me.autoship && (
                        <p className="text-muted-foreground text-xs">{__('Clothing earnings also need Books auto-ship on.')}</p>
                    )}
                </div>
                <div className="grid content-start gap-1">
                    <p className="flex items-center gap-2 text-sm font-medium">
                        <TrendingUp className="size-4" aria-hidden /> {__('Clothing rank')}
                    </p>
                    {cycle.nextRank ? (
                        <>
                            <Bar
                                value={cycle.clothingCents}
                                max={cycle.clothingCents + cycle.nextRank.needCents}
                                label={__('Progress to CP:rank', { rank: cycle.nextRank.rank })}
                            />
                            <p className="text-sm">
                                {cycle.cpRank ? __('CP:rank now. ', { rank: cycle.cpRank }) : ''}
                                {formatCents(cycle.nextRank.needCents)} {__('more to reach CP')}
                                {cycle.nextRank.rank}.
                            </p>
                        </>
                    ) : (
                        <p className="text-sm">{cycle.cpRank ? __('CP:cpRank, the top rank.', { cpRank: cycle.cpRank }) : '—'}</p>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
