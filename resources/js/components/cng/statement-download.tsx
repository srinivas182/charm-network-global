import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { FileDown } from 'lucide-react';
import { useState } from 'react';

function monthLabel(ym: string): string {
    const [y, m] = ym.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, 1)).toLocaleDateString(document.documentElement.lang || 'en-US', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

/** Pick a month and download its commission statement (PDF). */
export default function StatementDownload({
    months,
    label = __('Monthly statement (PDF)'),
    download = __('Download'),
}: {
    months: string[];
    label?: string;
    download?: string;
}) {
    const [month, setMonth] = useState(months[0] ?? '');

    if (months.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-end gap-2">
            <div className="grid gap-1">
                <label htmlFor="statement-month" className="text-xs font-medium">
                    {label}
                </label>
                <select
                    id="statement-month"
                    className="border-input min-h-11 rounded-md border bg-transparent px-3 text-sm"
                    value={month}
                    onChange={(e) => setMonth(e.target.value)}
                >
                    {months.map((m) => (
                        <option key={m} value={m}>
                            {monthLabel(m)}
                        </option>
                    ))}
                </select>
            </div>
            <Button asChild variant="outline" className="min-h-11">
                <a href={`/commissions/statement/${month}`} download>
                    <FileDown className="size-4" aria-hidden /> {download}
                </a>
            </Button>
        </div>
    );
}
