import { __ } from '@/lib/i18n';
import { backOfficeFor } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, ShieldCheck } from 'lucide-react';

/**
 * Top-bar switch for staff who are also members (the Owner is root member 3333):
 * "Back office" ↔ "Super Admin", plus a badge with their staff role.
 */
export default function ViewSwitch() {
    const page = usePage<SharedData>();
    const { isAdmin, member, staffRole } = page.props.auth;

    if (!isAdmin) {
        return null;
    }

    const area = backOfficeFor(page.url);
    const options = [
        ...(member ? [{ key: 'member', label: __('Back office'), href: '/dashboard', icon: LayoutGrid }] : []),
        { key: 'admin', label: __('Super Admin'), href: '/admin', icon: ShieldCheck },
    ];

    return (
        <div className="flex items-center gap-2">
            {options.length > 1 && (
                <nav aria-label={__('Viewing as')} className="bg-muted inline-flex items-center rounded-lg p-0.5">
                    {options.map(({ key, label, href, icon: Icon }) => {
                        const active = (key === 'admin') === (area === 'admin');
                        return (
                            <Link
                                key={key}
                                href={href}
                                prefetch
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-medium transition-colors sm:text-sm',
                                    active ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon className="size-4" aria-hidden="true" />
                                <span className="hidden sm:inline">{label}</span>
                                <span className="sr-only sm:hidden">{label}</span>
                            </Link>
                        );
                    })}
                </nav>
            )}
            {staffRole && (
                <span className="hidden rounded-full border border-[#990000]/25 bg-[#990000]/8 px-2.5 py-1 text-xs font-semibold text-[#990000] md:inline-flex dark:text-[#ff8a8a]">
                    {staffRole}
                </span>
            )}
        </div>
    );
}
