import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { centsToInput, formatCents } from '@/lib/money';
import { Link } from '@inertiajs/react';
import { Download, PackageX } from 'lucide-react';

export interface Buyback {
    months: { month: string; sold: number; salesCents: number; refunded: number; refundedCents: number }[];
    repeat: { memberId: number; name: string; refunds: number; refundedCents: number }[];
    items: { date: string; order: string; memberId: number; name: string; books: number; cents: number; type: string }[];
}

const monthName = (ym: string) => new Date(`${ym}-15T12:00:00Z`).toLocaleDateString('en-US', { month: 'short', year: 'numeric' });

/** Rate in tenths of a percent from integers: 1 of 3 → "33.3%". */
const rate = (part: number, whole: number) => (whole === 0 ? '—' : `${Math.floor((part * 1000) / whole) / 10}%`);

/** A11 · Sprint 24d: Books bought back each month against sales, and members with repeated refunds. */
export default function BuybackCard({ b }: { b: Buyback }) {
    const sold = b.months.reduce((n, m) => n + m.sold, 0);
    const back = b.months.reduce((n, m) => n + m.refunded, 0);
    const csv = () => {
        const cell = (v: string) => (/[",\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v);
        const rows = [
            ['Month', 'Books sold', 'Sales', 'Books bought back', 'Refunded'],
            ...b.months.map((m) => [m.month, String(m.sold), centsToInput(m.salesCents), String(m.refunded), centsToInput(m.refundedCents)]),
            [],
            ['Date', 'Type', 'Order', 'Member', 'Member name', 'Books', 'Amount'],
            ...b.items.map((i) => [i.date, i.type, i.order, `#${i.memberId}`, i.name, String(i.books), centsToInput(i.cents)]),
        ].map((r) => r.map(cell));
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([rows.map((r) => r.join(',')).join('\n')], { type: 'text/csv' }));
        a.download = 'cng-buyback-report.csv';
        a.click();
        URL.revokeObjectURL(a.href);
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <PackageX className="size-4" /> Buyback report (last 12 months)
                </CardTitle>
                <CardDescription>
                    {back} of {sold} Books Packages refunded ({rate(back, sold)}). Members with more than one refund are listed for a closer look. The
                    CSV also lists every refund and chargeback ({b.items.length}) with its order and amount.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[560px] text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-1">Month</th>
                                <th className="text-right">Books sold</th>
                                <th className="text-right">Sales</th>
                                <th className="text-right">Bought back</th>
                                <th className="text-right">Refunded</th>
                                <th className="text-right">Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            {b.months.map((m) => (
                                <tr key={m.month} className="border-t">
                                    <td className="py-1.5">{monthName(m.month)}</td>
                                    <td className="text-right tabular-nums">{m.sold}</td>
                                    <td className="text-right tabular-nums">{formatCents(m.salesCents)}</td>
                                    <td className="text-right tabular-nums">{m.refunded}</td>
                                    <td className="text-right tabular-nums">{formatCents(m.refundedCents)}</td>
                                    <td className="text-right tabular-nums">{rate(m.refunded, m.sold)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {b.repeat.length > 0 && (
                    <div>
                        <p className="mb-1 text-sm font-medium">Members with more than one refund</p>
                        <ul className="grid gap-1 text-sm">
                            {b.repeat.map((r) => (
                                <li key={r.memberId}>
                                    <Link href={`/admin/members/${r.memberId}`} className="underline underline-offset-4">
                                        {r.name} #{r.memberId}
                                    </Link>{' '}
                                    · {r.refunds} refunds · {formatCents(r.refundedCents)}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <button type="button" onClick={csv} className="inline-flex w-fit items-center gap-1 text-sm underline underline-offset-4">
                    <Download className="size-3.5" /> Download CSV
                </button>
            </CardContent>
        </Card>
    );
}
