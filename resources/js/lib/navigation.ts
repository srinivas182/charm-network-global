import { type NavItem } from '@/types';
import {
    BadgeDollarSign,
    BookOpen,
    CircleHelp,
    ClipboardList,
    FileCheck2,
    FileSearch,
    Gauge,
    HeartPulse,
    History,
    IdCard,
    KeyRound,
    LayoutGrid,
    Network,
    Receipt,
    RotateCcw,
    Scale,
    Settings2,
    ShieldCheck,
    Shirt,
    ShoppingBag,
    SlidersHorizontal,
    UserCog,
    Users,
    Wallet,
} from 'lucide-react';

/**
 * Menus for the two back offices. Codes (D3, A10 ...) match the screen IDs in the
 * Distributor and Super Admin user-journey documents, so design, docs and code line up.
 */
export const memberNav: NavItem[] = [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid, code: 'D3' },
    { title: 'My team', url: '/team', icon: Network, code: 'D5' },
    { title: 'Books & auto-ship', url: '/books', icon: BookOpen, code: 'D6' },
    { title: 'Shop clothing', url: '/shop', icon: Shirt, code: 'D7' },
    { title: 'Wallet & payouts', url: '/wallet', icon: Wallet, code: 'D8' },
    { title: 'Commission history', url: '/commissions', icon: History, code: 'D9' },
    { title: 'Retail sales log', url: '/retail-log', icon: ClipboardList, code: 'D10' },
    { title: 'KYC & tax forms', url: '/kyc-tax', icon: IdCard, code: 'D11' },
    { title: 'Annual fee', url: '/annual-fee', icon: Receipt, code: 'D12' },
    { title: 'Security & privacy', url: '/security', icon: ShieldCheck, code: 'D13' },
    { title: 'Support', url: '/support', icon: CircleHelp, code: 'D14' },
];

export const adminNav: NavItem[] = [
    { title: 'Overview', url: '/admin', icon: Gauge, code: 'A1' },
    { title: 'Members', url: '/admin/members', icon: Users, code: 'A2' },
    { title: 'Genealogy', url: '/admin/genealogy', icon: Network, code: 'A3' },
    { title: 'Books orders & Lulu', url: '/admin/books-orders', icon: BookOpen, code: 'A4' },
    { title: 'Shopify clothing orders', url: '/admin/shopify-orders', icon: ShoppingBag, code: 'A5' },
    { title: 'Commission ledger', url: '/admin/ledger', icon: BadgeDollarSign, code: 'A6' },
    { title: 'Escrow & payouts', url: '/admin/payouts', icon: Wallet, code: 'A7' },
    { title: 'Refunds & clawbacks', url: '/admin/refunds', icon: RotateCcw, code: 'A8' },
    { title: 'Member overrides', url: '/admin/overrides', icon: SlidersHorizontal, code: 'A9' },
    { title: 'Comp plan settings', url: '/admin/comp-plan', icon: Settings2, code: 'A10' },
    { title: 'KYC & retail logs', url: '/admin/kyc', icon: FileCheck2, code: 'A11' },
    { title: 'Tax: Avalara & 1099', url: '/admin/tax', icon: Scale, code: 'A12' },
    { title: 'Privacy requests', url: '/admin/privacy', icon: KeyRound, code: 'A13' },
    { title: 'Staff roles', url: '/admin/staff', icon: UserCog, code: 'A14' },
    { title: 'Integrations health', url: '/admin/integrations', icon: HeartPulse, code: 'A15' },
    { title: 'Audit log', url: '/admin/audit-log', icon: FileSearch, code: 'A16' },
];

export type BackOffice = 'member' | 'admin';

export function backOfficeFor(url: string): BackOffice {
    return url === '/admin' || url.startsWith('/admin/') || url.startsWith('/admin?') ? 'admin' : 'member';
}

export function isActive(itemUrl: string, currentUrl: string): boolean {
    const path = currentUrl.split('?')[0];
    return path === itemUrl;
}
