import { Link } from '@inertiajs/react';

/** Sprint 27 · ranked list with a bar per row (top earners, top recruiters). */
export default function RankList({
    rows,
    color,
    format,
    empty,
    href,
}: {
    rows: { id: number; name: string; value: number }[];
    color: string;
    format: (v: number) => string;
    empty: string;
    href?: (id: number) => string;
}) {
    if (rows.length === 0) return <p className="text-muted-foreground py-6 text-center text-sm">{empty}</p>;
    const max = Math.max(...rows.map((r) => r.value), 1);

    return (
        <ol className="divide-y text-sm">
            {rows.map((r, i) => {
                const name = href ? (
                    <Link href={href(r.id)} className="truncate hover:underline">
                        {r.name}
                    </Link>
                ) : (
                    <span className="truncate">{r.name}</span>
                );
                return (
                    <li key={r.id} className="grid grid-cols-[1.25rem_minmax(0,8rem)_1fr_auto] items-center gap-3 py-2">
                        <span className="text-muted-foreground font-semibold tabular-nums">{i + 1}</span>
                        {name}
                        <span className="bg-muted h-2 overflow-hidden rounded-full" aria-hidden>
                            <span className="block h-full rounded-full" style={{ width: `${(r.value / max) * 100}%`, background: color }} />
                        </span>
                        <span className="text-right font-semibold tabular-nums">{format(r.value)}</span>
                    </li>
                );
            })}
        </ol>
    );
}
