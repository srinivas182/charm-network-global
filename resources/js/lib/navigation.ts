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
    LifeBuoy,
    Mail,
    Megaphone,
    MessageCircleQuestion,
    MessageSquareText,
    Network,
    PanelsTopLeft,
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
    Truck,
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
    { title: 'Genealogy tree', url: '/team', icon: Network, code: 'D5' },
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
    { title: 'My orders', url: '/orders', icon: Truck, code: 'D24' },
    { title: 'Wallet & payouts', url: '/wallet', icon: Wallet, code: 'D8' },
    { title: 'Commission history', url: '/commissions', icon: History, code: 'D9' },
    { title: 'Retail sales log', url: '/retail-log', icon: ClipboardList, code: 'D10' },
    { title: 'KYC & tax forms', url: '/kyc-tax', icon: IdCard, code: 'D11' },
    { title: 'Membership fees', url: '/annual-fee', icon: Receipt, code: 'D12' },
    { title: 'Security & privacy', url: '/security', icon: ShieldCheck, code: 'D13' },
    { title: 'Help center', url: '/help', icon: MessageCircleQuestion, code: 'D23' },
    { title: 'Support', url: '/support', icon: CircleHelp, code: 'D14' },
];

export const adminNav: NavItem[] = [
    { title: 'Overview', url: '/admin', capability: 'dashboard.view', icon: Gauge, code: 'A1', group: 'Overview' },
    { title: 'Members', url: '/admin/members', capability: 'members.view', icon: Users, code: 'A2', group: 'Members & orders' },
    { title: 'Genealogy', url: '/admin/genealogy', capability: 'members.view', icon: Network, code: 'A3', group: 'Members & orders' },
    { title: 'Books orders & Lulu', url: '/admin/books-orders', capability: 'orders.view', icon: BookOpen, code: 'A4', group: 'Members & orders' },
    {
        title: 'Shopify clothing orders',
        url: '/admin/shopify-orders',
        capability: 'orders.view',
        icon: ShoppingBag,
        code: 'A5',
        group: 'Members & orders',
    },
    { title: 'Commission ledger', url: '/admin/ledger', capability: 'ledger.view', icon: BadgeDollarSign, code: 'A6', group: 'Money' },
    { title: 'Escrow & payouts', url: '/admin/payouts', capability: 'payouts.manage', icon: Wallet, code: 'A7', group: 'Money' },
    { title: 'Refunds & clawbacks', url: '/admin/refunds', capability: 'orders.refund', icon: RotateCcw, code: 'A8', group: 'Money' },
    {
        title: 'Member overrides',
        url: '/admin/overrides',
        capability: 'overrides.set',
        icon: SlidersHorizontal,
        code: 'A9',
        group: 'Members & orders',
    },
    { title: 'Comp plan settings', url: '/admin/comp-plan', capability: 'comp_plan.view', icon: Settings2, code: 'A10', group: 'Money' },
    { title: 'KYC & retail logs', url: '/admin/kyc', capability: 'kyc.review', icon: FileCheck2, code: 'A11', group: 'Compliance' },
    { title: 'Tax: Avalara & 1099', url: '/admin/tax', capability: 'tax.view', icon: Scale, code: 'A12', group: 'Money' },
    { title: 'Privacy requests', url: '/admin/privacy', capability: 'privacy.manage', icon: KeyRound, code: 'A13', group: 'Compliance' },
    { title: 'Staff roles', url: '/admin/staff', capability: 'staff.manage', icon: UserCog, code: 'A14', group: 'Platform' },
    { title: 'Integrations health', url: '/admin/integrations', capability: 'integrations.view', icon: HeartPulse, code: 'A15', group: 'Platform' },
    { title: 'Audit log', url: '/admin/audit-log', capability: 'audit_log.view', icon: FileSearch, code: 'A16', group: 'Compliance' },
    { title: 'Risk review', url: '/admin/risk', capability: 'risk.review', icon: ShieldAlert, code: 'A17', group: 'Compliance' },
    {
        title: 'Income disclosure',
        url: '/admin/income-disclosure',
        capability: 'income_disclosure.manage',
        icon: BarChart3,
        code: 'A18',
        group: 'Compliance',
    },
    { title: 'Member websites', url: '/admin/sites', capability: 'sites.review', icon: Globe, code: 'A19', group: 'Website & growth' },
    { title: 'Academy', url: '/admin/academy', capability: 'academy.manage', icon: GraduationCap, code: 'A20', group: 'Website & growth' },
    { title: 'Recognition', url: '/admin/recognition', capability: 'recognition.manage', icon: PartyPopper, code: 'A21', group: 'Website & growth' },
    { title: 'Communications', url: '/admin/comms', capability: 'comms.manage', icon: Megaphone, code: 'A22', group: 'Website & growth' },
    { title: 'Support tickets', url: '/admin/support', capability: 'support.answer', icon: LifeBuoy, code: 'A27', group: 'Members & orders' },
    { title: 'Help center', url: '/admin/help', capability: 'help.manage', icon: MessageCircleQuestion, code: 'A23', group: 'Website & growth' },
    { title: 'API & webhooks', url: '/admin/api', capability: 'api.manage', icon: Webhook, code: 'A24', group: 'Platform' },
    { title: 'Countries', url: '/admin/countries', capability: 'markets.manage', icon: Globe2, code: 'A25', group: 'Platform' },
    { title: 'Website & blog', url: '/admin/website', capability: 'website.manage', icon: PanelsTopLeft, code: 'A26', group: 'Website & growth' },
];

export type BackOffice = 'member' | 'admin';

/** Only the Super Admin items this staff user's role allows. */
export function adminNavFor(capabilities: string[]): NavItem[] {
    return adminNav.filter((item) => item.capability === undefined || capabilities.includes(item.capability));
}

export function backOfficeFor(url: string): BackOffice {
    return url === '/admin' || url.startsWith('/admin/') || url.startsWith('/admin?') ? 'admin' : 'member';
}

/**
 * Whether a menu item is the current section. Sub-pages count too (/academy/first-7-days keeps Academy lit),
 * unless another item matches more closely (/team/health lights Team health, not My team).
 */
export function isActive(itemUrl: string, currentUrl: string, allUrls: string[] = []): boolean {
    const path = currentUrl.split('?')[0].replace(/\/+$/, '') || '/';
    const covers = (url: string) => path === url || (url !== '/' && path.startsWith(url + '/'));
    if (!covers(itemUrl)) return false;
    return !allUrls.some((other) => other.length > itemUrl.length && covers(other));
}

/** The order of the Super Admin menu sections. */
export const ADMIN_GROUPS = ['Overview', 'Members & orders', 'Money', 'Website & growth', 'Compliance', 'Platform'];
