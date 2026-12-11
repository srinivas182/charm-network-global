import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { __ } from '@/lib/i18n';
import { adminNavFor, backOfficeFor, memberNav } from '@/lib/navigation';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const page = usePage<SharedData>();
    const area = backOfficeFor(page.url);
    const { capabilities, member } = page.props.auth;

    return (
        <Sidebar collapsible="icon" variant="sidebar">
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

            <SidebarContent className="cng-scroll">
                <NavMain
                    items={area === 'admin' ? adminNavFor(capabilities) : memberNav}
                    label={area === 'admin' ? __('Super Admin') : __('Back office')}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
