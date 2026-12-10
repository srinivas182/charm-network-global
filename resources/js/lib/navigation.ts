import { type NavItem } from '@/types';
import {
    BadgeDollarSign,
    BarChart3,
    BookOpen,
    CalendarDays,
    CircleHelp,
    ClipboardList,
    FileCheck2,
    FileSearch,
    Gauge,
    Globe,
    Globe2,
    GraduationCap,
    HeartPulse,
    History,
    IdCard,
    KeyRound,
    LayoutGrid,
    Mail,
    Megaphone,
    MessageCircleQuestion,
    MessageSquareText,
    Network,
    PartyPopper,
    Receipt,
    RotateCcw,
    Scale,
    Settings2,
    Share2,
    ShieldAlert,
    ShieldCheck,
    Shirt,
    ShoppingBag,
    SlidersHorizontal,
    UserCog,
    Users,
    Wallet,
    Webhook,
} from 'lucide-react';

/**
 * Menus for the two back offices. Codes (D3, A10 ...) match the screen IDs in the
 * Distributor and Super Admin user-journey documents, so design, docs and code line up.
 */
export const memberNav: NavItem[] = [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid, code: 'D3' },
    { title: 'My team', url: '/team', icon: Network, code: 'D5' },
    { title: 'Team follow-ups', url: '/team/follow-ups', icon: MessageSquareText, code: 'D16' },
    { title: 'Team health', url: '/team/health', icon: HeartPulse, code: 'D20' },
    { title: 'Celebrations', url: '/celebrations', icon: PartyPopper, code: 'D19' },
    { title: 'Messages', url: '/messages', icon: Mail, code: 'D21' },
    { title: 'Events', url: '/events', icon: CalendarDays, code: 'D22' },
    { title: 'Share your link', url: '/share', icon: Share2, code: 'D15' },
    { title: 'My website', url: '/website', icon: Globe, code: 'D17' },
    { title: 'Academy', url: '/academy', icon: GraduationCap, code: 'D18' },
    { title: 'Books & auto-ship', url: '/books', icon: BookOpen, code: 'D6' },
    { title: 'Shop clothing', url: '/shop', icon: Shirt, code: 'D7' },
    { title: 'Wallet & payouts', url: '/wallet', icon: Wallet, code: 'D8' },
    { title: 'Commission history', url: '/commissions', icon: History, code: 'D9' },
    { title: 'Retail sales log', url: '/retail-log', icon: ClipboardList, code: 'D10' },
    { title: 'KYC & tax forms', url: '/kyc-tax', icon: IdCard, code: 'D11' },
    { title: 'Annual fee', url: '/annual-fee', icon: Receipt, code: 'D12' },
    { title: 'Security & privacy', url: '/security', icon: ShieldCheck, code: 'D13' },
    { title: 'Help center', url: '/help', icon: MessageCircleQuestion, code: 'D23' },
    { title: 'Support', url: '/support', icon: CircleHelp, code: 'D14' },
];

export const adminNav: NavItem[] = [
    { title: 'Overview', url: '/admin', capability: 'dashboard.view', icon: Gauge, code: 'A1' },
    { title: 'Members', url: '/admin/members', capability: 'members.view', icon: Users, code: 'A2' },
    { title: 'Genealogy', url: '/admin/genealogy', capability: 'members.view', icon: Network, code: 'A3' },
    { title: 'Books orders & Lulu', url: '/admin/books-orders', capability: 'orders.view', icon: BookOpen, code: 'A4' },
    { title: 'Shopify clothing orders', url: '/admin/shopify-orders', capability: 'orders.view', icon: ShoppingBag, code: 'A5' },
    { title: 'Commission ledger', url: '/admin/ledger', capability: 'ledger.view', icon: BadgeDollarSign, code: 'A6' },
    { title: 'Escrow & payouts', url: '/admin/payouts', capability: 'payouts.manage', icon: Wallet, code: 'A7' },
    { title: 'Refunds & clawbacks', url: '/admin/refunds', capability: 'orders.refund', icon: RotateCcw, code: 'A8' },
    { title: 'Member overrides', url: '/admin/overrides', capability: 'overrides.set', icon: SlidersHorizontal, code: 'A9' },
    { title: 'Comp plan settings', url: '/admin/comp-plan', capability: 'comp_plan.view', icon: Settings2, code: 'A10' },
    { title: 'KYC & retail logs', url: '/admin/kyc', capability: 'kyc.review', icon: FileCheck2, code: 'A11' },
    { title: 'Tax: Avalara & 1099', url: '/admin/tax', capability: 'tax.view', icon: Scale, code: 'A12' },
    { title: 'Privacy requests', url: '/admin/privacy', capability: 'privacy.manage', icon: KeyRound, code: 'A13' },
    { title: 'Staff roles', url: '/admin/staff', capability: 'staff.manage', icon: UserCog, code: 'A14' },
    { title: 'Integrations health', url: '/admin/integrations', capability: 'integrations.view', icon: HeartPulse, code: 'A15' },
    { title: 'Audit log', url: '/admin/audit-log', capability: 'audit_log.view', icon: FileSearch, code: 'A16' },
    { title: 'Risk review', url: '/admin/risk', capability: 'risk.review', icon: ShieldAlert, code: 'A17' },
    { title: 'Income disclosure', url: '/admin/income-disclosure', capability: 'income_disclosure.manage', icon: BarChart3, code: 'A18' },
    { title: 'Member websites', url: '/admin/sites', capability: 'sites.review', icon: Globe, code: 'A19' },
    { title: 'Academy', url: '/admin/academy', capability: 'academy.manage', icon: GraduationCap, code: 'A20' },
    { title: 'Recognition', url: '/admin/recognition', capability: 'recognition.manage', icon: PartyPopper, code: 'A21' },
    { title: 'Communications', url: '/admin/comms', capability: 'comms.manage', icon: Megaphone, code: 'A22' },
    { title: 'Help center', url: '/admin/help', capability: 'help.manage', icon: MessageCircleQuestion, code: 'A23' },
    { title: 'API & webhooks', url: '/admin/api', capability: 'api.manage', icon: Webhook, code: 'A24' },
    { title: 'Countries', url: '/admin/countries', capability: 'markets.manage', icon: Globe2, code: 'A25' },
];

export type BackOffice = 'member' | 'admin';

/** Only the Super Admin items this staff user's role allows. */
export function adminNavFor(capabilities: string[]): NavItem[] {
    return adminNav.filter((item) => item.capability === undefined || capabilities.includes(item.capability));
}

export function backOfficeFor(url: string): BackOffice {
    return url === '/admin' || url.startsWith('/admin/') || url.startsWith('/admin?') ? 'admin' : 'member';
}

export function isActive(itemUrl: string, currentUrl: string): boolean {
    const path = currentUrl.split('?')[0];
    return path === itemUrl;
}
