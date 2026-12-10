import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { __ } from '@/lib/i18n';
import { adminNavFor, backOfficeFor, memberNav } from '@/lib/navigation';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, ShieldCheck } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const page = usePage<SharedData>();
    const area = backOfficeFor(page.url);
    const { isAdmin, capabilities, member } = page.props.auth;

    const switchItems: NavItem[] = isAdmin
        ? area === 'admin'
            ? member
                ? [{ title: __('Member back office'), url: '/dashboard', icon: LayoutGrid }]
                : []
            : [{ title: __('Super Admin'), url: '/admin', icon: ShieldCheck }]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={area === 'admin' || !member ? '/admin' : '/dashboard'} prefetch>
                                <AppLogo subtitle={area === 'admin' ? __('Super Admin') : __('Distributor back office')} />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain
                    items={area === 'admin' ? adminNavFor(capabilities) : memberNav}
                    label={area === 'admin' ? __('Super Admin') : __('Back office')}
                />
            </SidebarContent>

            <SidebarFooter>
                {switchItems.length > 0 && <NavFooter items={switchItems} className="mt-auto" />}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
