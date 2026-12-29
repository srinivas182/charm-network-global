import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { CalendarClock } from 'lucide-react';
import { useState } from 'react';

export interface ReleaseDay {
    day: string;
    cents: number;
    runningCents: number;
    lines: { label: string; ref: string | null; buyer: string | null; cents: number }[];
    more: number;
}

export interface ReleaseCalendarData {
    availableCents: number;
    totalCents: number;
    days: ReleaseDay[];
}

const parts = (day: string) => {
    const d = new Date(`${day}T12:00:00`);
    return {
        weekday: d.toLocaleDateString(undefined, { weekday: 'short' }),
        date: d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }),
        long: d.toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' }),
    };
};

/** Sprint 29d · The next 14 days of releases, with a running "withdrawable by then" calculator. */
export default function ReleaseCalendar({ data }: { data: ReleaseCalendarData }) {
    const firstWithMoney = data.days.findIndex((d) => d.cents !== 0);
    const [selected, setSelected] = useState(firstWithMoney === -1 ? 0 : firstWithMoney);
    const day = data.days[selected];

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <CalendarClock className="size-4" /> {__('Next 14 days of releases')}
                </CardTitle>
                <CardDescription>
                    {__(
                        'Each commission is released 13 days after the purchase, so this shows everything still on hold. Select a day to see what releases.',
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <ol className="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7" aria-label={__('Release calendar')}>
                    {data.days.map((d, i) => {
                        const p = parts(d.day);
                        return (
                            <li key={d.day}>
                                <button
                                    type="button"
                                    onClick={() => setSelected(i)}
                                    aria-pressed={selected === i}
                                    className={cn(
                                        'w-full rounded-lg border p-2 text-left transition-colors',
                                        selected === i ? 'border-[#990000] ring-1 ring-[#990000]' : 'hover:bg-muted/60',
                                        d.cents > 0 && 'bg-emerald-50 dark:bg-emerald-950/30',
                                        d.cents < 0 && 'bg-red-50 dark:bg-red-950/30',
                                    )}
                                >
                                    <span className="text-muted-foreground block text-xs">
                                        {i === 0 ? __('Today') : p.weekday} · {p.date}
                                    </span>
                                    <span className={cn('block font-semibold tabular-nums', d.cents === 0 && 'text-muted-foreground font-normal')}>
                                        {d.cents === 0 ? '—' : formatCents(d.cents)}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ol>

                {day && (
                    <div className="grid gap-3 rounded-lg border p-3 text-sm md:grid-cols-[1fr_auto]">
                        <div>
                            <p className="font-medium">
                                {parts(day.day).long}: {day.cents === 0 ? __('nothing releases') : formatCents(day.cents)}
                            </p>
                            {day.lines.length > 0 && (
                                <ul className="mt-1 grid gap-0.5">
                                    {day.lines.map((l, i) => (
                                        <li key={i} className="flex justify-between gap-3">
                                            <span className="text-muted-foreground">
                                                {__(l.label)}
                                                {l.ref ? ` · ${l.ref}` : ''}
                                                {l.buyer ? ` · ${l.buyer}` : ''}
                                            </span>
                                            <span className="tabular-nums">{formatCents(l.cents)}</span>
                                        </li>
                                    ))}
                                    {day.more > 0 && <li className="text-muted-foreground">{__('and :count more', { count: day.more })}</li>}
                                </ul>
                            )}
                        </div>
                        <div className="rounded-md bg-emerald-50 px-3 py-2 text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100">
                            <p className="text-xs">{__('Withdrawable by the end of this day')}</p>
                            <p className="text-lg font-semibold tabular-nums">{formatCents(day.runningCents)}</p>
                            <p className="text-xs opacity-80">{__('Today’s balance plus releases up to this day, before new sales or refunds.')}</p>
                        </div>
                    </div>
                )}
                <p className="text-muted-foreground text-xs">
                    {__('Releasing in the next 14 days:')} <span className="text-foreground font-medium">{formatCents(data.totalCents)}</span>
                </p>
            </CardContent>
        </Card>
    );
}
