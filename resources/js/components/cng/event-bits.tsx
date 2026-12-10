import { useLocaleTag } from '@/lib/i18n';

export interface EventRow {
    id: number;
    title: string;
    kind: 'online' | 'in_person';
    language: string;
    startsAt: string;
    minutes: number;
    capacity: number | null;
    status: string;
    host: string;
    company: boolean;
    hasReplay: boolean;
    going?: boolean;
    attended?: boolean;
    count?: number;
    mine?: boolean;
    note?: string | null;
}

export function DateTile({ iso }: { iso: string }) {
    const locale = useLocaleTag();
    const d = new Date(iso);

    return (
        <span className="bg-primary/10 text-primary flex w-14 shrink-0 flex-col items-center rounded-lg py-1.5">
            <span className="text-xs font-semibold uppercase">{d.toLocaleDateString(locale, { month: 'short' })}</span>
            <span className="text-2xl leading-none font-bold">{d.getDate()}</span>
        </span>
    );
}

export function when(iso: string, locale: string): string {
    return new Date(iso).toLocaleString(locale, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZoneName: 'short',
    });
}
