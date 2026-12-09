import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDate } from '@/types/commerce';
import { Head } from '@inertiajs/react';

interface Row {
    kind: 'join_fee' | 'instalment' | 'lump_sum';
    sequence: number;
    dueOn: string;
    amountCents: number;
    status: 'due' | 'paid' | 'failed' | 'waived';
    paidVia: string | null;
}

interface Props {
    plan: 'lump_sum' | 'instalments';
    paidCents: number;
    totalCents: number;
    renewsOn: string;
    schedule: Row[];
}

const kindLabel = (r: Row) => (r.kind === 'join_fee' ? 'Join fee' : r.kind === 'lump_sum' ? 'Annual membership' : `Instalment ${r.sequence}`);
const statusStyle = { paid: 'text-emerald-700', due: 'text-slate-600', failed: 'text-red-700', waived: 'text-slate-500' } as const;
const viaLabel: Record<string, string> = { card: 'Card', commissions: 'Commissions', 'commissions+card': 'Commissions + card' };

/** D12 · Annual fee. */
export default function AnnualFee({ plan, paidCents, totalCents, renewsOn, schedule }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Annual fee', href: '/annual-fee' }]}>
            <Head title="Annual fee" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">Annual fee</h1>
                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        { label: 'Plan', value: plan === 'lump_sum' ? 'Paid once' : 'Instalments' },
                        { label: 'Paid so far', value: `${formatCents(paidCents)} of ${formatCents(totalCents)}` },
                        { label: 'Renews on', value: formatDate(renewsOn) },
                    ].map((s) => (
                        <Card key={s.label}>
                            <CardHeader>
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{s.label}</CardDescription>
                                <CardTitle className="text-xl">{s.value}</CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Schedule</CardTitle>
                        <CardDescription>
                            Instalments are taken from your available commissions first; anything left is charged to your saved card. Membership fees
                            never earn commission for anyone.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[480px] text-sm">
                            <thead className="text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="py-2 font-semibold">Payment</th>
                                    <th className="py-2 font-semibold">Due</th>
                                    <th className="py-2 text-right font-semibold">Amount</th>
                                    <th className="py-2 pl-4 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {schedule.map((r) => (
                                    <tr key={`${r.kind}-${r.sequence}`} className="border-t">
                                        <td className="py-2">{kindLabel(r)}</td>
                                        <td className="py-2">{formatDate(r.dueOn)}</td>
                                        <td className="py-2 text-right tabular-nums">{formatCents(r.amountCents)}</td>
                                        <td className={cn('py-2 pl-4 font-medium capitalize', statusStyle[r.status])}>
                                            {r.status}
                                            {r.paidVia && (
                                                <span className="text-muted-foreground font-normal normal-case">
                                                    {' '}
                                                    · {viaLabel[r.paidVia] ?? r.paidVia}
                                                </span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
