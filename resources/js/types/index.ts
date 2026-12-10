import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    isAdmin: boolean;
    capabilities: string[];
    member: { id: number; status: MemberStatus; link: string } | null;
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
}

export interface SponsorSummary {
    id: number;
    name: string;
    isRoot: boolean;
    viaLink?: boolean;
}

export interface Prices {
    books_cents: number;
    shipping_us_cents: number;
    shipping_international_cents: number;
    lump_sum_cents: number;
    join_fee_cents: number;
    instalment_cents: number;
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
