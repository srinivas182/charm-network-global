import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    isAdmin: boolean;
    staffRole: string | null;
    capabilities: string[];
    member: { id: number; status: MemberStatus; link: string; country: string | null; fx: Fx | null } | null;
}

/** An exchange rate for showing approximate local amounts (display only): units per USD × 1,000,000. */
export interface Fx {
    currency: string;
    decimals: number;
    microPerUsd: number;
    asOf: string;
}

/** A country open for new addresses, with its address rules. */
export interface MarketOption {
    code: string;
    name: string;
    postalRequired: boolean;
    regionRequired: boolean;
}

export type MemberStatus = 'pending' | 'active' | 'dormant' | 'forfeited' | 'cancelled';

/** A member as shown on genealogy screens (never includes contact details). */
export interface MemberNode {
    id: number;
    name: string;
    username: string | null;
    status: MemberStatus;
    sponsorId: number | null;
    joinedAt: string;
    teamSize: number | null;
    directs: number | null;
    depth: number | null;
    /** Sprint 25f · clothing rank (CP1–CP…) of the latest cycle, and the published website photo. */
    rank?: number | null;
    photo?: string | null;
    /** Sprint 28b · people who joined their team this month, and the restart deadline when dormant. */
    newThisMonth?: number | null;
    restartBy?: string | null;
}

export interface SponsorSummary {
    id: number;
    name: string;
    isRoot: boolean;
    viaLink?: boolean;
    rootId?: number;
}

export interface Prices {
    books_cents: number;
    shipping_us_cents: number;
    shipping_international_cents: number;
    lump_sum_cents: number;
    join_fee_cents: number;
    instalment_cents: number;
    monthly_cents?: number | null;
    instalments: number;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Screen code from the user-journey documents, e.g. "D3" or "A10". */
    code?: string;
    /** Staff capability needed to see this item (Super Admin menu). */
    capability?: string;
    /** Menu section heading (Super Admin menu). */
    group?: string;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: { status: string | null };
    /** Unread in-app alerts (members only; 0 for staff). */
    unreadAlerts: number;
    /** Current language and the UI strings for it (empty for English). */
    locale: 'en' | 'es';
    locales: Record<string, string>;
    translations: Record<string, string>;
    markets: MarketOption[];
    company: CompanyInfo;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

/** Placeholder metadata for screens that land in later sprints. */
export interface ScreenMeta {
    route: string;
    code: string;
    title: string;
    purpose: string;
    week: number;
}

/** Sprint 25i · Company returns address and support contact (shared on every page). */
export interface CompanyInfo {
    returnsAddress: string[];
    supportEmail: string | null;
    supportPhone: string | null;
    billingDescriptor: string | null;
}
