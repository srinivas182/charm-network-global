import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import HelpButton from '@/components/cng/help-button';
import MobileTabBar from '@/components/cng/mobile-tab-bar';
import { __ } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    return (
        <AppShell variant="sidebar">
            <a
                href="#main-content"
                className="sr-only z-50 rounded-md bg-white font-medium text-[#231F20] shadow focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:px-4 focus:py-3"
            >
                {__('Skip to main content')}
            </a>
            <AppSidebar />
            <AppContent variant="sidebar">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div id="main-content" tabIndex={-1} className="flex min-w-0 flex-1 flex-col pb-36 outline-none md:pb-20">
                    {children}
                </div>
            </AppContent>
            <HelpButton />
            <MobileTabBar />
        </AppShell>
    );
}
