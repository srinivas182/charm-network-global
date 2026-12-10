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

/**
 * An approximate local amount for display, e.g. "about MX$2,315.40". Integer maths only:
 * local minor units = cents × rate (units per USD × 1,000,000) ÷ 100,000,000, rounded down.
 */
export function formatLocal(minor: number, currency: string, decimals: number, locale = 'en-US'): string {
    const base = 10 ** decimals;
    const whole = Math.trunc(Math.abs(minor) / base).toLocaleString(locale);
    const frac = decimals > 0 ? '.' + String(Math.abs(minor) % base).padStart(decimals, '0') : '';
    let symbol = currency + ' ';
    try {
        const part = new Intl.NumberFormat(locale, { style: 'currency', currency, currencyDisplay: 'narrowSymbol' })
            .formatToParts(0)
            .find((p) => p.type === 'currency');
        // "$" alone would look like US dollars, so pesos show as MX$; a currency with no symbol keeps its code.
        if (part?.value === '$') symbol = currency.slice(0, 2) + '$';
        else if (part && part.value !== currency) symbol = part.value;
    } catch {
        /* unknown currency code: keep the code */
    }

    return `${minor < 0 ? '−' : ''}${symbol}${whole}${frac}`;
}

/** US cents → local minor units with a display rate (integers only, rounded down). */
export function centsToLocalMinor(cents: number, microPerUsd: number, decimals: number): number {
    return Number((BigInt(cents) * BigInt(microPerUsd) * 10n ** BigInt(decimals)) / 100_000_000n);
}
