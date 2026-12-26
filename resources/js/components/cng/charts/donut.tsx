import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from 'recharts';

export interface Slice {
    label: string;
    value: number;
    color: string;
}

/** Sprint 27 · donut for a few parts of a whole, with the total in the middle (values listed beside it). */
export default function Donut({ slices, centerLabel, size = 176 }: { slices: Slice[]; centerLabel: string; size?: number }) {
    const total = slices.reduce((a, s) => a + s.value, 0);
    const data = total === 0 ? [{ label: '—', value: 1, color: 'var(--border)' }] : slices.filter((s) => s.value > 0);

    return (
        <div className="relative shrink-0" style={{ width: size, height: size }}>
            <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                    <Pie
                        data={data}
                        dataKey="value"
                        nameKey="label"
                        innerRadius="70%"
                        outerRadius="100%"
                        paddingAngle={total === 0 || data.length === 1 ? 0 : 2}
                        stroke="var(--card)"
                        strokeWidth={2}
                        isAnimationActive={false}
                        startAngle={90}
                        endAngle={-270}
                    >
                        {data.map((s) => (
                            <Cell key={s.label} fill={s.color} />
                        ))}
                    </Pie>
                    {total > 0 && (
                        <Tooltip
                            content={({ active, payload }) =>
                                active && payload?.[0] ? (
                                    <div className="bg-popover rounded-lg border px-3 py-1.5 text-xs shadow-lg">
                                        {String(payload[0].name)}: <b className="tabular-nums">{Number(payload[0].value).toLocaleString()}</b>
                                    </div>
                                ) : null
                            }
                        />
                    )}
                </PieChart>
            </ResponsiveContainer>
            <div className="pointer-events-none absolute inset-0 grid place-content-center text-center">
                <span className="text-2xl font-bold tabular-nums">{total.toLocaleString()}</span>
                <span className="text-muted-foreground text-xs">{centerLabel}</span>
            </div>
        </div>
    );
}
