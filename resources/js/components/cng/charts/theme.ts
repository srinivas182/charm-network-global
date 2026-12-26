/**
 * Sprint 27 · shared chart kit. Colours come from the validated palette in app.css (--viz-*), so light
 * and dark mode each use their own steps. Crimson is kept for brand and actions, never for data.
 */
export const VIZ = {
    books: 'var(--viz-books)',
    clothing: 'var(--viz-clothing)',
    active: 'var(--viz-active)',
    restart: 'var(--viz-restart)',
    team: 'var(--viz-team)',
    good: 'var(--viz-good)',
    other: 'var(--viz-other)',
} as const;

export type VizColor = keyof typeof VIZ;

/** Whole dollars from integer cents for chart axes: 1234567 → "$12.3k". Display only. */
export function compactCents(cents: number): string {
    const dollars = Math.round(cents / 100);
    const abs = Math.abs(dollars);
    const sign = dollars < 0 ? '−' : '';

    if (abs >= 1_000_000) return `${sign}$${trim(abs / 1_000_000)}M`;
    if (abs >= 1_000) return `${sign}$${trim(abs / 1_000)}k`;

    return `${sign}$${abs}`;
}

/** Whole dollars with separators: 288012 → "$2,880". */
export function wholeCents(cents: number): string {
    const dollars = Math.round(cents / 100);

    return `${dollars < 0 ? '−' : ''}$${Math.abs(dollars).toLocaleString('en-US')}`;
}

function trim(n: number): string {
    return n >= 100 ? String(Math.round(n)) : n.toFixed(1).replace(/\.0$/, '');
}

/** Percentage change, or null when there is nothing to compare with. */
export function change(now: number, before: number): number | null {
    if (before === 0) return now === 0 ? 0 : null;

    return Math.round(((now - before) / Math.abs(before)) * 100);
}

/** Bucket key ("2026-12", "2026-12-26", "2026-12-26T14:00") → short label in the user's language. */
export function bucketLabel(key: string, locale: string, long = false): string {
    if (/^\d{4}-\d{2}$/.test(key)) {
        const d = new Date(`${key}-01T12:00:00`);

        return d.toLocaleDateString(locale, long ? { month: 'long', year: 'numeric' } : { month: 'short' });
    }
    if (key.includes('T')) {
        const d = new Date(`${key}:00`);

        return long ? d.toLocaleString(locale, { weekday: 'short', hour: 'numeric' }) : d.toLocaleTimeString(locale, { hour: 'numeric' });
    }
    const d = new Date(`${key}T12:00:00`);

    return d.toLocaleDateString(locale, long ? { weekday: 'short', month: 'short', day: 'numeric' } : { month: 'numeric', day: 'numeric' });
}
