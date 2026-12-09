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
