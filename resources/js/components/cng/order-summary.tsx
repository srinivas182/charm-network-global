import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { type Quote } from '@/types/commerce';

/** Order summary: every line that will be charged, tax and the total due today. */
export default function OrderSummary({ quote, loading, note }: { quote: Quote | null; loading?: boolean; note?: string }) {
    if (!quote) {
        return (
            <p className="text-muted-foreground text-sm">
                {loading ? __('Working out tax and total…') : __('Enter your shipping address to see the total.')}
            </p>
        );
    }

    return (
        <dl className={`grid gap-1.5 text-sm ${loading ? 'opacity-60' : ''}`}>
            {quote.lines.map((line) => (
                <div key={line.kind} className="flex justify-between gap-4">
                    <dt className="text-muted-foreground">{__(line.description)}</dt>
                    <dd className="tabular-nums">{formatCents(line.amount_cents)}</dd>
                </div>
            ))}
            <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">{__('Sales tax')}</dt>
                <dd className="tabular-nums">{formatCents(quote.tax_cents)}</dd>
            </div>
            <div className="mt-1 flex justify-between gap-4 border-t pt-2 text-base font-semibold">
                <dt>{__('Due today')}</dt>
                <dd className="tabular-nums">{formatCents(quote.total_cents)}</dd>
            </div>
            {note && <p className="text-muted-foreground mt-1 text-xs">{note}</p>}
        </dl>
    );
}
