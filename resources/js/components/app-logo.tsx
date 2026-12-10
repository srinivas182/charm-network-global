import AppLogoIcon from '@/components/app-logo-icon';
import { __ } from '@/lib/i18n';

export default function AppLogo({ subtitle }: { subtitle?: string }) {
    return (
        <>
            <AppLogoIcon className="size-8 shrink-0 ring-1 ring-white/20" alt="" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="truncate leading-tight font-semibold tracking-wide">{__('Charm Network Global')}</span>
                {subtitle && <span className="text-sidebar-foreground/70 truncate text-xs leading-tight">{subtitle}</span>}
            </div>
        </>
    );
}
