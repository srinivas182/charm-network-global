import { Breadcrumbs } from '@/components/breadcrumbs';
import AlertsBell from '@/components/cng/alerts-bell';
import LanguageSwitch from '@/components/cng/language-switch';
import ViewSwitch from '@/components/cng/view-switch';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Fixed top bar of both back offices: menu toggle, where you are, the view switch, language and alerts. */
export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    return (
        <header className="bg-background/90 supports-[backdrop-filter]:bg-background/75 sticky top-0 z-30 flex h-14 shrink-0 items-center gap-2 border-b px-3 backdrop-blur sm:h-16 sm:px-6">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <div className="hidden min-w-0 sm:block">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>
            <div className="ml-auto flex items-center gap-1.5 sm:gap-3">
                <ViewSwitch />
                <LanguageSwitch className="hidden lg:flex" />
                <AlertsBell />
            </div>
        </header>
    );
}
