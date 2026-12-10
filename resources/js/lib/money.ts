/**
 * Format integer cents as US dollars, e.g. 13333 → "$133.33", -3000 → "−$30.00".
 * Money always travels from the server as integer cents (ADR-0002); never use floats for amounts.
 */
export function formatCents(cents: number): string {
    if (!Number.isInteger(cents)) {
        throw new Error(`Money amounts must be integer cents, got ${cents}`);
    }

    const abs = Math.abs(cents);
    const dollars = Math.trunc(abs / 100).toLocaleString('en-US');
    const rest = String(abs % 100).padStart(2, '0');

    return `${cents < 0 ? '−' : ''}$${dollars}.${rest}`;
}

/** "150", "150.5", "1,234.56" → cents (integer), or null if it is not a valid amount. No floats involved. */
export function parseDollars(text: string): number | null {
    const clean = text.replace(/[$,\s]/g, '');
    const m = /^(\d+)(?:\.(\d{0,2}))?$/.exec(clean);

    if (!m) {
        return null;
    }

    return Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'));
}

/** Cents → "150.00" for an input box. */
export function centsToInput(cents: number): string {
    return `${Math.trunc(cents / 100)}.${String(Math.abs(cents) % 100).padStart(2, '0')}`;
}
