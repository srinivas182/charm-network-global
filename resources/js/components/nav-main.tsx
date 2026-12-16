import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { __ } from '@/lib/i18n';
import { isActive } from '@/lib/navigation';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [], label = __('Platform'), allUrls }: { items: NavItem[]; label?: string; allUrls?: string[] }) {
    const page = usePage();
    // Every menu item across groups, so only the closest match lights up (Overview /admin must not light on /admin/ledger).
    const urls = allUrls ?? items.map((i) => i.url);
    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.url}>
                        <SidebarMenuButton asChild isActive={isActive(item.url, page.url, urls)} tooltip={{ children: __(item.title) }}>
                            <Link href={item.url} prefetch>
                                {item.icon && <item.icon />}
                                <span>{__(item.title)}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
