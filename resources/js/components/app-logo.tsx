import { __ } from '@/lib/i18n';
export default function AppLogo({ subtitle }: { subtitle?: string }) {
    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md text-sm font-bold">
                C
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="truncate leading-tight font-semibold">{__('Charm Network Global')}</span>
                {subtitle && <span className="text-sidebar-foreground/70 truncate text-xs leading-tight">{subtitle}</span>}
            </div>
        </>
    );
}
