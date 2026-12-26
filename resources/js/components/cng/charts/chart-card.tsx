import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export interface LegendItem {
    label: string;
    color: string;
}

/** Sprint 27 · card frame for a chart: title, one-line summary, legend and an optional action. */
export default function ChartCard({
    title,
    subtitle,
    legend,
    action,
    className,
    children,
}: {
    title: ReactNode;
    subtitle?: ReactNode;
    legend?: LegendItem[];
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section className={cn('bg-card flex min-w-0 flex-col rounded-2xl border p-4 shadow-xs md:p-5', className)}>
            <header className="mb-3 flex flex-wrap items-start gap-x-4 gap-y-2">
                <div className="min-w-0 flex-1">
                    <h2 className="text-[0.95rem] font-semibold">{title}</h2>
                    {subtitle && <p className="text-muted-foreground mt-0.5 text-xs">{subtitle}</p>}
                </div>
                {legend && legend.length > 0 && <Legend items={legend} />}
                {action}
            </header>
            {children}
        </section>
    );
}

export function Legend({ items }: { items: LegendItem[] }) {
    return (
        <ul className="text-muted-foreground flex flex-wrap gap-x-3 gap-y-1 text-xs">
            {items.map((i) => (
                <li key={i.label} className="flex items-center gap-1.5">
                    <span className="size-2.5 rounded-[3px]" style={{ background: i.color }} aria-hidden />
                    {i.label}
                </li>
            ))}
        </ul>
    );
}

/** Screen-reader table with the same numbers as the chart beside it. */
export function DataTable({ caption, head, rows }: { caption: string; head: string[]; rows: (string | number)[][] }) {
    return (
        <table className="sr-only">
            <caption>{caption}</caption>
            <thead>
                <tr>
                    {head.map((h) => (
                        <th key={h} scope="col">
                            {h}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {rows.map((r, i) => (
                    <tr key={i}>{r.map((c, j) => (j === 0 ? <th key={j}>{c}</th> : <td key={j}>{c}</td>))}</tr>
                ))}
            </tbody>
        </table>
    );
}
