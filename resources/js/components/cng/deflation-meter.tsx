import { formatCents } from '@/lib/money';
import { type DeflationMeter } from '@/types/commerce';

/** Levels 2–5 earnings this cycle against the $8,333.33 brackets (100%, 50%, 25%, …). */
export default function DeflationMeterBar({ meter }: { meter: DeflationMeter }) {
    const inBracket = meter.grossCents - (meter.bracket - 1) * meter.bracketCents;
    const percent = Math.min(100, Math.max(0, Math.round((inBracket / meter.bracketCents) * 100)));

    return (
        <div className="grid gap-1.5">
            <div className="flex justify-between text-xs">
                <span>
                    Bracket {meter.bracket} · paid at <strong>{meter.ratePercent}%</strong>
                </span>
                <span className="text-muted-foreground tabular-nums">
                    {formatCents(meter.grossCents)} of {formatCents(meter.nextBoundaryCents)}
                </span>
            </div>
            <div
                className="bg-muted h-2 overflow-hidden rounded-full"
                role="progressbar"
                aria-valuenow={percent}
                aria-valuemin={0}
                aria-valuemax={100}
            >
                <div className="h-full rounded-full bg-[#0F7B6C]" style={{ width: `${percent}%` }} />
            </div>
            <p className="text-muted-foreground text-xs">
                Levels 2–5 this cycle. The first {formatCents(meter.bracketCents)} pays 100%; each further {formatCents(meter.bracketCents)} pays half
                the rate before. Level 1 is never deflated. Resets with your cycle.
            </p>
        </div>
    );
}
