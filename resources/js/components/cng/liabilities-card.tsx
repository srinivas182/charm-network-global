import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { centsToInput, formatCents } from '@/lib/money';
import { formatDate } from '@/types/commerce';
import { Download, Scale } from 'lucide-react';

export interface Liabilities {
    availableCents: number;
    releasingCents: number;
    totalCents: number;
    days: { day: string; cents: number; runningCents: number }[];
}

/** A7 · Sprint 24d: the 14-day liabilities report, for funding the payout provider ahead of time. */
export default function LiabilitiesCard({ l }: { l: Liabilities }) {
    const csv = () => {
        const rows = [
            ['Date', 'Releasing', 'Owed by end of day'],
            ...l.days.map((d) => [d.day, centsToInput(d.cents), centsToInput(d.runningCents)]),
        ];
        const blob = new Blob([rows.map((r) => r.join(',')).join('\n')], { type: 'text/csv' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `cng-liabilities-${l.days[0]?.day ?? 'today'}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Scale className="size-4" /> Next 14 days: what CNG owes members
                </CardTitle>
                <CardDescription>
                    Owed now {formatCents(l.availableCents)} + releasing in the next 14 days {formatCents(l.releasingCents)} ={' '}
                    <strong>{formatCents(l.totalCents)}</strong>. Fund the payout provider ahead of the payout day.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[420px] text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-1">Date</th>
                                <th className="text-right">Releasing</th>
                                <th className="text-right">Owed by end of day</th>
                            </tr>
                        </thead>
                        <tbody>
                            {l.days.map((d) => (
                                <tr key={d.day} className="border-t">
                                    <td className="py-1.5">{formatDate(d.day)}</td>
                                    <td className="text-right tabular-nums">{d.cents === 0 ? '—' : formatCents(d.cents)}</td>
                                    <td className="text-right tabular-nums">{formatCents(d.runningCents)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <button type="button" onClick={csv} className="inline-flex w-fit items-center gap-1 text-sm underline underline-offset-4">
                    <Download className="size-3.5" /> Download CSV
                </button>
            </CardContent>
        </Card>
    );
}
