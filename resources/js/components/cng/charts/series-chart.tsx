import { Area, AreaChart, Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis, type TooltipContentProps } from 'recharts';
import type { NameType, ValueType } from 'recharts/types/component/DefaultTooltipContent';

export interface Series {
    key: string;
    label: string;
    color: string;
    values: number[];
}

interface Props {
    /** One label per point, already formatted for the axis. */
    labels: string[];
    /** Longer labels for the tooltip (same length as labels). */
    longLabels?: string[];
    series: Series[];
    kind: 'bars' | 'area';
    /** Axis and tooltip formatter. */
    format: (value: number) => string;
    tooltipFormat?: (value: number) => string;
    height?: number;
    /** Show a total row in the tooltip when there are several series. */
    totalLabel?: string;
    /** Highlight the last bar (current month). */
    highlightLast?: boolean;
}

type Row = Record<string, number | string>;

/**
 * Sprint 27 · time series chart (stacked bars or stacked area) on one y-axis, with a crosshair tooltip.
 * Colours and text use theme tokens so the chart follows light and dark mode.
 */
export default function SeriesChart({ labels, longLabels, series, kind, format, tooltipFormat, height = 240, totalLabel, highlightLast }: Props) {
    const data: Row[] = labels.map((label, i) => {
        const row: Row = { label, long: longLabels?.[i] ?? label };
        series.forEach((s) => (row[s.key] = s.values[i] ?? 0));
        return row;
    });
    const tick = { fill: 'var(--muted-foreground)', fontSize: 11 };
    const every = Math.max(0, Math.ceil(labels.length / 8) - 1);
    const last = data.length - 1;

    const tooltip = (props: TooltipContentProps<ValueType, NameType>) => (
        <ChartTooltip {...props} series={series} format={tooltipFormat ?? format} totalLabel={series.length > 1 ? totalLabel : undefined} />
    );

    return (
        <div style={{ height }} className="w-full min-w-0 [&_.recharts-surface]:overflow-visible">
            <ResponsiveContainer width="100%" height="100%">
                {kind === 'bars' ? (
                    <BarChart data={data} margin={{ top: 8, right: 4, bottom: 0, left: 0 }} barCategoryGap="22%">
                        <CartesianGrid vertical={false} stroke="var(--border)" />
                        <XAxis dataKey="label" tick={tick} tickLine={false} axisLine={false} interval={every} />
                        <YAxis tick={tick} tickLine={false} axisLine={false} tickFormatter={format} width={52} allowDecimals={false} />
                        <Tooltip content={tooltip} cursor={{ fill: 'var(--muted)', opacity: 0.6 }} />
                        {series.map((s, i) => (
                            <Bar
                                key={s.key}
                                dataKey={s.key}
                                name={s.label}
                                stackId="a"
                                fill={s.color}
                                radius={i === series.length - 1 ? [4, 4, 0, 0] : [0, 0, 0, 0]}
                                stroke="var(--card)"
                                strokeWidth={series.length > 1 ? 1 : 0}
                                isAnimationActive={false}
                                fillOpacity={1}
                                shape={
                                    highlightLast
                                        ? (props: unknown) => {
                                              const p = props as { index: number; x: number; y: number; width: number; height: number; fill: string };
                                              return (
                                                  <rect
                                                      x={p.x}
                                                      y={p.y}
                                                      width={p.width}
                                                      height={Math.max(p.height, 0)}
                                                      fill={p.fill}
                                                      opacity={p.index === last ? 1 : 0.72}
                                                      rx={i === series.length - 1 ? 4 : 0}
                                                  />
                                              );
                                          }
                                        : undefined
                                }
                            />
                        ))}
                    </BarChart>
                ) : (
                    <AreaChart data={data} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
                        <defs>
                            {series.map((s) => (
                                <linearGradient key={s.key} id={`fill-${s.key}`} x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0%" stopColor={s.color} stopOpacity={0.35} />
                                    <stop offset="100%" stopColor={s.color} stopOpacity={0.05} />
                                </linearGradient>
                            ))}
                        </defs>
                        <CartesianGrid vertical={false} stroke="var(--border)" />
                        <XAxis dataKey="label" tick={tick} tickLine={false} axisLine={false} interval={every} />
                        <YAxis tick={tick} tickLine={false} axisLine={false} tickFormatter={format} width={52} allowDecimals={false} />
                        <Tooltip content={tooltip} cursor={{ stroke: 'var(--muted-foreground)', strokeDasharray: '3 3' }} />
                        {series.map((s) => (
                            <Area
                                key={s.key}
                                type="monotone"
                                dataKey={s.key}
                                name={s.label}
                                stackId="a"
                                stroke={s.color}
                                strokeWidth={2}
                                fill={`url(#fill-${s.key})`}
                                isAnimationActive={false}
                                activeDot={{ r: 4, strokeWidth: 2, stroke: 'var(--card)' }}
                            />
                        ))}
                    </AreaChart>
                )}
            </ResponsiveContainer>
        </div>
    );
}

function ChartTooltip({
    active,
    payload,
    series,
    format,
    totalLabel,
}: TooltipContentProps<ValueType, NameType> & { series: Series[]; format: (v: number) => string; totalLabel?: string }) {
    if (!active || !payload?.length) return null;
    const row = payload[0]?.payload as Row;
    const total = series.reduce((sum, s) => sum + Number(row[s.key] ?? 0), 0);

    return (
        <div className="bg-popover text-popover-foreground min-w-40 rounded-lg border px-3 py-2 text-xs shadow-lg">
            <p className="text-muted-foreground mb-1">{String(row.long)}</p>
            {[...series].reverse().map((s) => (
                <p key={s.key} className="flex items-center gap-2 py-0.5">
                    <span className="size-2.5 rounded-[3px]" style={{ background: s.color }} aria-hidden />
                    <span>{s.label}</span>
                    <span className="ml-auto pl-3 font-semibold tabular-nums">{format(Number(row[s.key] ?? 0))}</span>
                </p>
            ))}
            {totalLabel && (
                <p className="mt-1 flex border-t pt-1 font-semibold">
                    {totalLabel}
                    <span className="ml-auto pl-3 tabular-nums">{format(total)}</span>
                </p>
            )}
        </div>
    );
}
