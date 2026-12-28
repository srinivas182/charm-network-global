import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { statusLabel as readable } from '@/lib/status-label';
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

const kindLabel = (r: Row) =>
    r.kind === 'join_fee' ? __('Join fee') : r.kind === 'lump_sum' ? __('Annual membership') : `Installment ${r.sequence}`;
const statusStyle = { paid: 'text-emerald-700', due: 'text-slate-600', failed: 'text-red-700', waived: 'text-slate-500' } as const;
const viaLabel: Record<string, string> = { card: 'Card', commissions: 'Commissions', 'commissions+card': 'Commissions + card' };

/** D12 · Annual fee. */
export default function AnnualFee({ plan, paidCents, totalCents, renewsOn, schedule }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: __('Annual fee'), href: '/annual-fee' }]}>
            <Head title={__('Annual fee')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">{__('Annual fee')}</h1>
                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        { label: __('Plan'), value: plan === 'lump_sum' ? __('Paid once') : __('Installments') },
                        { label: __('Paid so far'), value: `${formatCents(paidCents)} of ${formatCents(totalCents)}` },
                        { label: __('Renews on'), value: formatDate(renewsOn) },
                    ].map((s) => (
                        <Card key={__(s.label)}>
                            <CardHeader>
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__(s.label)}</CardDescription>
                                <CardTitle className="text-xl">{s.value}</CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{__('Schedule')}</CardTitle>
                        <CardDescription>
                            {__(
                                'Installments are taken from your available commissions first; anything left is charged to your saved card. Membership fees never earn commission for anyone.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[480px] text-sm">
                            <thead className="text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="py-2 font-semibold">{__('Payment')}</th>
                                    <th className="py-2 font-semibold">{__('Due')}</th>
                                    <th className="py-2 text-right font-semibold">{__('Amount')}</th>
                                    <th className="py-2 pl-4 font-semibold">{__('Status')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {schedule.map((r) => (
                                    <tr key={`${r.kind}-${r.sequence}`} className="border-t">
                                        <td className="py-2">{__(kindLabel(r))}</td>
                                        <td className="py-2">{formatDate(r.dueOn)}</td>
                                        <td className="py-2 text-right tabular-nums">{formatCents(r.amountCents)}</td>
                                        <td className={cn('py-2 pl-4 font-medium capitalize', statusStyle[r.status])}>
                                            {readable(r.status)}
                                            {r.paidVia && (
                                                <span className="text-muted-foreground font-normal normal-case">
                                                    {' '}
                                                    · {__(viaLabel[r.paidVia] ?? r.paidVia)}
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
