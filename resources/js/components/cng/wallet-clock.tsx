import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDate } from '@/types/commerce';
import { Link } from '@inertiajs/react';
import { CalendarClock, Hourglass, Wallet } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface WalletClockProps {
    availableCents: number;
    heldCents: number;
    nextRelease: { at: string; cents: number } | null;
    nextPayout: { on: string | null; estimatedCents: number; automatic: boolean; notes: string[] };
}

/** Whole days, hours and minutes until a moment; null once it has passed. */
export function timeLeft(at: string, now: Date): { days: number; hours: number; minutes: number } | null {
    const ms = new Date(at).getTime() - now.getTime();
    if (!Number.isFinite(ms) || ms <= 0) {
        return null;
    }
    const minutes = Math.ceil(ms / 60_000);

    return { days: Math.floor(minutes / 1440), hours: Math.floor((minutes % 1440) / 60), minutes: minutes % 60 };
}

/** Days until a platform date (YYYY-MM-DD), counted in whole calendar days. */
export function daysUntil(on: string, now: Date): number {
    const [y, m, d] = on.split('-').map(Number);
    const target = Date.UTC(y, m - 1, d);
    const today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());

    return Math.max(0, Math.round((target - today) / 86_400_000));
}

function Clock({ value, unit }: { value: number; unit: string }) {
    return (
        <span className="flex flex-col items-center rounded-lg bg-white/80 px-2.5 py-1.5 ring-1 ring-black/5 dark:bg-white/10 dark:ring-white/10">
            <span className="text-2xl leading-none font-bold tabular-nums">{String(value).padStart(2, '0')}</span>
            <span className="text-muted-foreground mt-0.5 text-[10px] font-semibold tracking-wide uppercase">{unit}</span>
        </span>
    );
}

/**
 * Sprint 25e · Wallet and payment clock, the first thing a member sees on the dashboard
 * (mobile and desktop): withdrawable money, the next payout day, and a live countdown to the
 * next release from the 13-day hold.
 */
export default function WalletClock({ availableCents, heldCents, nextRelease, nextPayout }: WalletClockProps) {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30_000);

        return () => window.clearInterval(timer);
    }, []);

    const left = nextRelease ? timeLeft(nextRelease.at, now) : null;
    const payoutIn = nextPayout.on ? daysUntil(nextPayout.on, now) : null;

    return (
        <section
            aria-label={__('Wallet and payment clock')}
            className="grid gap-4 rounded-2xl border border-[#990000]/15 bg-gradient-to-br from-[#fff5f5] via-white to-emerald-50/60 p-4 shadow-sm md:grid-cols-3 md:p-5 dark:border-[#990000]/40 dark:from-[#2a1214] dark:via-neutral-900 dark:to-emerald-950/40"
        >
            <div className="flex flex-col gap-1">
                <p className="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                    <Wallet className="size-4 text-[#990000] dark:text-red-400" aria-hidden /> {__('Withdrawable now')}
                </p>
                <p
                    className={cn(
                        'text-4xl font-bold tracking-tight tabular-nums',
                        availableCents < 0 ? 'text-red-700 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400',
                    )}
                >
                    {formatCents(availableCents)}
                </p>
                <p className="text-muted-foreground text-sm">{__('In the 13-day hold: :amount', { amount: formatCents(heldCents) })}</p>
                <Button asChild size="sm" variant="outline" className="mt-1 min-h-11 w-fit">
                    <Link href="/wallet">{__('Open wallet')}</Link>
                </Button>
            </div>

            <div className="flex flex-col gap-1 border-t pt-4 md:border-t-0 md:border-l md:pt-0 md:pl-4">
                <p className="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                    <CalendarClock className="size-4 text-[#990000] dark:text-red-400" aria-hidden /> {__('Next payout')}
                </p>
                {nextPayout.on ? (
                    <>
                        <p className="text-2xl font-bold">{formatDate(nextPayout.on)}</p>
                        <p className="text-sm">
                            {payoutIn === 0
                                ? __('Today · estimated :amount', { amount: formatCents(nextPayout.estimatedCents) })
                                : __('In :days days · estimated :amount', { days: payoutIn ?? 0, amount: formatCents(nextPayout.estimatedCents) })}
                        </p>
                    </>
                ) : (
                    <p className="text-sm">{__('Paid by Finance · estimated :amount', { amount: formatCents(nextPayout.estimatedCents) })}</p>
                )}
                {nextPayout.notes.length > 0 && <p className="text-sm text-amber-800 dark:text-amber-300">{__(nextPayout.notes[0])}</p>}
            </div>

            <div className="flex flex-col gap-1.5 border-t pt-4 md:border-t-0 md:border-l md:pt-0 md:pl-4">
                <p className="text-muted-foreground flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                    <Hourglass className="size-4 text-[#990000] dark:text-red-400" aria-hidden /> {__('Next release')}
                </p>
                {nextRelease && left ? (
                    <>
                        <div className="flex gap-1.5" role="timer" aria-live="off">
                            <Clock value={left.days} unit={__('days')} />
                            <Clock value={left.hours} unit={__('hours')} />
                            <Clock value={left.minutes} unit={__('min')} />
                        </div>
                        <p className="text-sm">{__(':amount becomes withdrawable', { amount: formatCents(nextRelease.cents) })}</p>
                    </>
                ) : (
                    <p className="text-muted-foreground text-sm">{__('Nothing on hold right now.')}</p>
                )}
            </div>
        </section>
    );
}
