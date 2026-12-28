import { type MemberStatus } from '@/types';

export type Address = {
    name: string;
    line1: string;
    line2: string;
    city: string;
    region: string;
    postal_code: string;
    country: string;
    phone: string;
};

export const emptyAddress = (name = ''): Address => ({ name, line1: '', line2: '', city: '', region: '', postal_code: '', country: 'US', phone: '' });

export interface QuoteLine {
    kind: 'books' | 'shipping' | 'join_fee' | 'lump_sum' | 'instalment';
    description: string;
    quantity: number;
    amount_cents: number;
    commissionable: boolean;
}

export interface Quote {
    lines: QuoteLine[];
    tax_cents: number;
    total_cents: number;
    /** No tax charged: import duties and taxes may be due on delivery. */
    duties_notice?: boolean;
    /** Approximate total in the buyer's currency (display only). */
    local?: { currency: string; decimals: number; minor: number } | null;
}

/** What the secure card fields give back: a one-time token and display details only. */
export type CardResult = {
    token: string;
    brand: string | null;
    last4: string | null;
    expiry: string | null;
};

/** The member's own status, cycle, auto-ship and clothing rank (D3, D4, D6, D7). */
export interface MemberStatusInfo {
    id: number;
    status: MemberStatus;
    sponsor: { id: number; name: string } | null;
    link: string;
    shopLink: string;
    cycle: {
        number: number;
        day: number;
        days: number;
        startsOn: string;
        resetsOn: string;
        hasBooks: boolean;
        clothingCents: number;
        cpRank: number | null;
        nextRank: { rank: number; needCents: number } | null;
    } | null;
    clothingQualified: boolean;
    clothingMinimumCents: number;
    clothingNeedsAutoship: boolean;
    autoship: {
        status: 'active' | 'past_due';
        nextChargeOn: string;
        nextRetryOn: string | null;
        failedAttempts: number;
        card: string | null;
        shipTo: Address;
        skipped: boolean;
    } | null;
    dormant: { since: string | null; deadline: string | null; daysLeft: number | null } | null;
}

/** Dates follow the page language (English or Spanish). */
function dateLocale(): string {
    return typeof document !== 'undefined' && document.documentElement.lang === 'es' ? 'es-US' : 'en-US';
}

/** "2026-12-10" → "Dec 10, 2026" without shifting the day across time zones. */
export function formatDate(date: string | null | undefined): string {
    if (!date) {
        return '—';
    }
    const [y, m, d] = date.slice(0, 10).split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString(dateLocale(), {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

export function formatDateTime(iso: string | null | undefined): string {
    return iso ? new Date(iso).toLocaleString(dateLocale(), { dateStyle: 'medium', timeStyle: 'short' }) : '—';
}

/** One commission ledger line (D9, A6, dashboard). */
export interface CommissionLine {
    id: number;
    memberId: number;
    memberName: string | null;
    kind: 'books' | 'clothing' | 'skipped' | 'reversal' | 'fee' | 'chargeback_fee' | 'payout' | 'payout_return';
    source: 'books_order' | 'shopify_order' | 'fee_schedule' | null;
    sourceRef: string | null;
    buyer: { id: number; name: string } | null;
    level: number | null;
    depth: number | null;
    bucket: 'L1' | 'L2_5' | null;
    rule: string;
    ruleCode: string;
    grossCents: number;
    netCents: number;
    planVersion: string;
    earnedAt: string;
    releaseAt: string;
    held: boolean;
    reverses: number | null;
}

export interface DeflationMeter {
    grossCents: number;
    netCents: number;
    bracket: number;
    ratePercent: string;
    bracketCents: number;
    nextBoundaryCents: number;
}

/** Which card form to show: NMI secure fields, Stripe Elements, or the test card picker. */
export interface PaymentConfig {
    gateway: 'nmi' | 'stripe' | 'test';
    publicKey: string | null;
    ready: boolean;
}
