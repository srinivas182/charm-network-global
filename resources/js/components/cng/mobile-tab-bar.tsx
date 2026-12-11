import { useSidebar } from '@/components/ui/sidebar';
import { __ } from '@/lib/i18n';
import { adminNavFor, backOfficeFor, isActive } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { BookOpen, Gauge, LayoutGrid, Menu, Network, PanelsTopLeft, Share2, ShoppingBag, Users, Wallet, type LucideIcon } from 'lucide-react';

type Tab = { title: string; url: string; icon: LucideIcon };

const MEMBER_TABS: Tab[] = [
    { title: 'Home', url: '/dashboard', icon: LayoutGrid },
    { title: 'Team', url: '/team', icon: Network },
    { title: 'Share', url: '/share', icon: Share2 },
    { title: 'Wallet', url: '/wallet', icon: Wallet },
];

const ADMIN_TABS: (Tab & { capability: string })[] = [
    { title: 'Overview', url: '/admin', icon: Gauge, capability: 'dashboard.view' },
    { title: 'Members', url: '/admin/members', icon: Users, capability: 'members.view' },
    { title: 'Books', url: '/admin/books-orders', icon: BookOpen, capability: 'orders.view' },
    { title: 'Clothing', url: '/admin/shopify-orders', icon: ShoppingBag, capability: 'orders.view' },
    { title: 'Website', url: '/admin/website', icon: PanelsTopLeft, capability: 'website.manage' },
];

/** Phone-only bar at the bottom of both back offices: the most used screens, plus "More" for the full menu. */
export default function MobileTabBar() {
    const page = usePage<SharedData>();
    const { setOpenMobile } = useSidebar();
    const area = backOfficeFor(page.url);
    const allowed = adminNavFor(page.props.auth.capabilities).map((i) => i.url);
    const tabs: Tab[] = area === 'admin' ? ADMIN_TABS.filter((t) => allowed.includes(t.url)).slice(0, 4) : MEMBER_TABS;

    return (
        <nav
            aria-label={__('Quick menu')}
            className="bg-background/95 supports-[backdrop-filter]:bg-background/85 fixed inset-x-0 bottom-0 z-40 border-t pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden print:hidden"
        >
            <ul className="grid grid-cols-5">
                {tabs.map(({ title, url, icon: Icon }) => {
                    const active = isActive(url, page.url);
                    return (
                        <li key={url}>
                            <Link
                                href={url}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium',
                                    active ? 'text-[#990000]' : 'text-muted-foreground',
                                )}
                            >
                                <Icon className="size-5" aria-hidden="true" />
                                {__(title)}
                            </Link>
                        </li>
                    );
                })}
                <li className={cn(tabs.length < 4 && 'col-start-5')}>
                    <button
                        type="button"
                        onClick={() => setOpenMobile(true)}
                        className="text-muted-foreground flex h-16 w-full flex-col items-center justify-center gap-1 text-[11px] font-medium"
                    >
                        <Menu className="size-5" aria-hidden="true" />
                        {__('More')}
                    </button>
                </li>
            </ul>
        </nav>
    );
}
