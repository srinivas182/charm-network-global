import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
            <div className="h-full rounded-full bg-[#0F7B6C]" style={{ width: `${pct}%` }} />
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
                    <CalendarClock className="size-4" aria-hidden /> Your cycle plan
                </CardTitle>
                <CardDescription>
                    {daysLeft} day{daysLeft === 1 ? '' : 's'} left · resets on {formatDate(cycle.resetsOn)}
                </CardDescription>
                <Bar value={cycle.day} max={cycle.days} label="Days through this cycle" />
            </CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-3">
                <div className="grid content-start gap-1">
                    <p className="flex items-center gap-2 text-sm font-medium">
                        <BookOpen className="size-4" aria-hidden /> Books this cycle
                    </p>
                    {cycle.hasBooks ? (
                        <p className="text-sm text-emerald-700">Done. You stay active and earn this cycle.</p>
                    ) : autoshipCovers ? (
                        <p className="text-sm">Auto-ship buys it on {formatDate(me.autoship?.nextChargeOn)}.</p>
                    ) : (
                        <>
                            <p className="text-sm text-amber-800">Not yet. Buy before {formatDate(cycle.resetsOn)} to stay active.</p>
                            <Button asChild size="sm" className="w-fit bg-[#0F7B6C] hover:bg-[#0c6a5d]">
                                <Link href="/books">Buy Books</Link>
                            </Button>
                        </>
                    )}
                </div>
                <div className="grid content-start gap-1">
                    <p className="flex items-center gap-2 text-sm font-medium">
                        <Shirt className="size-4" aria-hidden /> Clothing earnings
                    </p>
                    <Bar value={cycle.clothingCents} max={minimum} label="Clothing purchases toward qualifying" />
                    <p className="text-sm">
                        {toQualify === 0
                            ? `Qualified: ${formatCents(cycle.clothingCents)} bought this cycle.`
                            : `${formatCents(toQualify)} more of your own clothing to qualify (${formatCents(minimum)} a cycle).`}
                    </p>
                    {!me.autoship && <p className="text-muted-foreground text-xs">Clothing earnings also need Books auto-ship on.</p>}
                </div>
                <div className="grid content-start gap-1">
                    <p className="flex items-center gap-2 text-sm font-medium">
                        <TrendingUp className="size-4" aria-hidden /> Clothing rank
                    </p>
                    {cycle.nextRank ? (
                        <>
                            <Bar
                                value={cycle.clothingCents}
                                max={cycle.clothingCents + cycle.nextRank.needCents}
                                label={`Progress to CP${cycle.nextRank.rank}`}
                            />
                            <p className="text-sm">
                                {cycle.cpRank ? `CP${cycle.cpRank} now. ` : ''}
                                {formatCents(cycle.nextRank.needCents)} more to reach CP{cycle.nextRank.rank}.
                            </p>
                        </>
                    ) : (
                        <p className="text-sm">{cycle.cpRank ? `CP${cycle.cpRank}, the top rank.` : '—'}</p>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
