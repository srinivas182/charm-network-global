import { __, useLocaleTag } from '@/lib/i18n';
import { centsToLocalMinor, formatLocal } from '@/lib/money';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** "about MX$2,315" next to a US-dollar amount, for members outside the US. Display only. */
export default function LocalAmount({ cents, className }: { cents: number; className?: string }) {
    const fx = usePage<SharedData>().props.auth.member?.fx;
    const locale = useLocaleTag();
    if (!fx || cents === 0) return null;

    return (
        <span
            className={className ?? 'text-muted-foreground text-xs'}
            title={__('Approximate, at the exchange rate of :date. Paid in US dollars.', { date: new Date(fx.asOf).toLocaleDateString(locale) })}
        >
            {__('about :amount', { amount: formatLocal(centsToLocalMinor(cents, fx.microPerUsd, fx.decimals), fx.currency, fx.decimals, locale) })}
        </span>
    );
}
