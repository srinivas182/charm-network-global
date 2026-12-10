import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';

/** The alerts bell in the header, with the unread count. Members only. */
export default function AlertsBell() {
    const { auth, unreadAlerts } = usePage<SharedData>().props;

    if (!auth.member) {
        return null;
    }

    const label = unreadAlerts > 0 ? `Alerts, ${unreadAlerts} unread` : __('Alerts');

    return (
        <Button asChild variant="ghost" size="icon" className="relative">
            <Link href="/notifications" aria-label={label}>
                <Bell className="size-5" aria-hidden />
                {unreadAlerts > 0 && (
                    <span
                        className="absolute -top-0.5 -right-0.5 grid min-w-5 place-items-center rounded-full bg-red-600 px-1 text-[11px] leading-5 font-semibold text-white"
                        aria-hidden
                    >
                        {unreadAlerts > 99 ? '99+' : unreadAlerts}
                    </span>
                )}
            </Link>
        </Button>
    );
}
