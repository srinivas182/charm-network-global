import { __ } from '@/lib/i18n';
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
                    {__('Bracket')} {meter.bracket} {__('· paid at')} <strong>{meter.ratePercent}%</strong>
                </span>
                <span className="text-muted-foreground tabular-nums">
                    {formatCents(meter.grossCents)} {__('of')} {formatCents(meter.nextBoundaryCents)}
                </span>
            </div>
            <div
                className="bg-muted h-2 overflow-hidden rounded-full"
                role="progressbar"
                aria-label={__('Deflation bracket used this cycle')}
                aria-valuenow={percent}
                aria-valuemin={0}
                aria-valuemax={100}
            >
                <div className="h-full rounded-full bg-[#990000]" style={{ width: `${percent}%` }} />
            </div>
            <p className="text-muted-foreground text-xs">
                {__('Levels 2–5 this cycle. The first')} {formatCents(meter.bracketCents)} {__('pays 100%; each additional')}{' '}
                {formatCents(meter.bracketCents)} {__('pays half the previous rate. Level 1 is never deflated. Resets with your cycle.')}
            </p>
        </div>
    );
}
