import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';
import Sparkline from './sparkline';

interface Props {
    label: string;
    value: ReactNode;
    icon: LucideIcon;
    color: string;
    /** Percentage change vs the previous period; null hides it. */
    delta?: number | null;
    deltaLabel?: string;
    /** Set when a fall is good news (for example commissions as a share of revenue). */
    goodWhenDown?: boolean;
    hint?: ReactNode;
    spark?: number[];
    hero?: boolean;
    href?: string;
    children?: ReactNode;
}

/** Sprint 27 · KPI tile: icon, label, big value, change arrow, a line of context and an optional sparkline. */
export default function KpiTile({ label, value, icon: Icon, color, delta, deltaLabel, goodWhenDown, hint, spark, hero, href, children }: Props) {
    const up = (delta ?? 0) >= 0;
    const good = goodWhenDown ? !up : up;
    const body = (
        <div
            className={cn(
                'relative flex h-full flex-col overflow-hidden rounded-2xl border p-3 shadow-xs transition sm:p-4',
                hero ? 'border-transparent bg-gradient-to-br from-[#990000] to-[#5c0000] text-white' : 'bg-card',
                href && 'hover:-translate-y-0.5 hover:shadow-md',
            )}
        >
            <div className={cn('flex items-center gap-2 text-xs font-semibold', hero ? 'text-red-100' : 'text-muted-foreground')}>
                <span
                    className="grid size-7 shrink-0 place-items-center rounded-lg text-white"
                    style={{ background: hero ? 'rgba(255,255,255,.18)' : color }}
                    aria-hidden
                >
                    <Icon className="size-4" />
                </span>
                {label}
            </div>
            <div className="mt-3 text-xl leading-tight font-bold tracking-tight tabular-nums sm:text-[1.75rem]">{value}</div>
            {(delta !== undefined && delta !== null) || hint ? (
                <p className={cn('mt-1 text-xs', hero ? 'text-red-100' : 'text-muted-foreground')}>
                    {delta !== undefined && delta !== null && (
                        <span
                            className={cn(
                                'mr-1 inline-flex items-center font-bold',
                                hero ? 'text-emerald-200' : good ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400',
                                hero && !good && 'text-red-200',
                            )}
                        >
                            {up ? <ArrowUpRight className="size-3.5" aria-hidden /> : <ArrowDownRight className="size-3.5" aria-hidden />}
                            {Math.abs(delta)}%
                        </span>
                    )}
                    {deltaLabel && delta !== undefined && delta !== null && <span>{deltaLabel}</span>}
                    {hint && <span className="block">{hint}</span>}
                </p>
            ) : null}
            {children}
            {spark && spark.length > 1 && (
                <div className="mt-auto pt-3">
                    <Sparkline values={spark} color={hero ? '#ffffff' : color} width={110} />
                </div>
            )}
        </div>
    );

    return href ? (
        <Link href={href} className="block h-full focus-visible:outline-2 focus-visible:outline-offset-2">
            {body}
        </Link>
    ) : (
        body
    );
}
