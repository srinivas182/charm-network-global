import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type MemberStatus } from '@/types';

const styles: Record<MemberStatus, string> = {
    active: 'bg-emerald-50 text-emerald-800 ring-emerald-600/20',
    pending: 'bg-slate-100 text-slate-700 ring-slate-500/20',
    dormant: 'bg-amber-50 text-amber-800 ring-amber-600/25',
    forfeited: 'bg-red-50 text-red-800 ring-red-600/20',
    cancelled: 'bg-slate-100 text-slate-600 ring-slate-500/20',
};

const labels: Record<MemberStatus, string> = {
    active: 'Active',
    pending: 'Pending first Books',
    dormant: 'Dormant',
    forfeited: 'Forfeited',
    cancelled: 'Cancelled',
};

export function statusLabel(status: MemberStatus): string {
    return labels[status];
}

export default function StatusBadge({ status, className }: { status: MemberStatus; className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset',
                styles[status],
                className,
            )}
        >
            <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
            {__(labels[status])}
        </span>
    );
}
