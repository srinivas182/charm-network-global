import { useId } from 'react';

/** Tiny trend line for KPI tiles (decorative: the tile states the value and the change in words). */
export default function Sparkline({ values, color, width = 120, height = 34 }: { values: number[]; color: string; width?: number; height?: number }) {
    const id = useId();
    if (values.length < 2) return null;
    const max = Math.max(...values);
    const min = Math.min(...values);
    const pts = values.map((v, i) => [(i * width) / (values.length - 1), height - 3 - ((v - min) / (max - min || 1)) * (height - 8)]);
    const line = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ');
    const last = pts[pts.length - 1];

    return (
        <svg width={width} height={height} aria-hidden className="overflow-visible">
            <defs>
                <linearGradient id={id} x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" stopColor={color} stopOpacity={0.28} />
                    <stop offset="100%" stopColor={color} stopOpacity={0} />
                </linearGradient>
            </defs>
            <path d={`${line} L${width} ${height} L0 ${height}Z`} fill={`url(#${id})`} />
            <path d={line} fill="none" stroke={color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
            <circle cx={last[0]} cy={last[1]} r={3.5} fill={color} />
        </svg>
    );
}
