/** Sprint 27 · progress ring for one goal (decorative; the card states the numbers in words). */
export default function ProgressRing({
    value,
    color,
    size = 132,
    label,
    sub,
}: {
    value: number;
    color: string;
    size?: number;
    label: string;
    sub: string;
}) {
    const pct = Math.max(0, Math.min(1, value));
    const r = size / 2 - 10;
    const c = 2 * Math.PI * r;

    return (
        <svg width={size} height={size} className="shrink-0" role="img" aria-label={`${label} ${sub}`}>
            <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="var(--border)" strokeWidth={12} />
            <circle
                cx={size / 2}
                cy={size / 2}
                r={r}
                fill="none"
                stroke={color}
                strokeWidth={12}
                strokeLinecap="round"
                strokeDasharray={`${c * pct} ${c}`}
                transform={`rotate(-90 ${size / 2} ${size / 2})`}
            />
            <text x="50%" y="48%" textAnchor="middle" className="fill-foreground" fontSize={22} fontWeight={700}>
                {label}
            </text>
            <text x="50%" y="63%" textAnchor="middle" className="fill-muted-foreground" fontSize={11}>
                {sub}
            </text>
        </svg>
    );
}
