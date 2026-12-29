import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { formatDate } from '@/types/commerce';
import { Head } from '@inertiajs/react';

interface Row {
    kind: 'join_fee' | 'instalment' | 'lump_sum' | 'monthly_fee';
    sequence: number;
    dueOn: string;
    amountCents: number;
    status: 'due' | 'paid' | 'failed' | 'waived';
    paidVia: string | null;
}

interface Props {
    plan: 'lump_sum' | 'instalments' | 'monthly';
    paidCents: number;
    totalCents: number;
    renewsOn: string;
    schedule: Row[];
    nextCharge: { dueOn: string; amountCents: number } | null;
    paidThisYearCents: number;
    yearStartedOn: string;
    monthlyOffered: number | null;
}

const kindLabel = (r: Row) =>
    r.kind === 'join_fee'
        ? __('Join fee')
        : r.kind === 'lump_sum'
          ? __('Annual membership')
          : r.kind === 'monthly_fee'
            ? __('Month :n', { n: r.sequence })
            : __('Installment :n', { n: r.sequence });
const statusStyle = { paid: 'text-emerald-700', due: 'text-slate-600', failed: 'text-red-700', waived: 'text-slate-500' } as const;
const viaLabel: Record<string, string> = { card: 'Card', commissions: 'Commissions', 'commissions+card': 'Commissions + card' };
const planLabel = { lump_sum: 'Annual, paid once', instalments: 'Annual, in installments', monthly: 'Monthly membership' } as const;

/** D12 · Membership fees: annual (paid once or in installments) or monthly (Sprint 29e). */
export default function AnnualFee({ plan, paidCents, totalCents, renewsOn, schedule, nextCharge, paidThisYearCents, yearStartedOn }: Props) {
    const monthly = plan === 'monthly';
    const tiles = [
        { label: __('Plan'), value: __(planLabel[plan]) },
        monthly
            ? {
                  label: __('Next monthly charge'),
                  value: nextCharge ? `${formatCents(nextCharge.amountCents)} · ${formatDate(nextCharge.dueOn)}` : '—',
              }
            : { label: __('Paid so far'), value: `${formatCents(paidCents)} of ${formatCents(totalCents)}` },
        monthly
            ? {
                  label: __('Paid this membership year'),
                  value: formatCents(paidThisYearCents),
                  note: __('Since :date', { date: formatDate(yearStartedOn) }),
              }
            : {
                  label: __('Renews on'),
                  value: formatDate(renewsOn),
                  note: nextCharge
                      ? __('Next installment :amount on :date', { amount: formatCents(nextCharge.amountCents), date: formatDate(nextCharge.dueOn) })
                      : null,
              },
    ];

    return (
        <AppLayout breadcrumbs={[{ title: __('Membership fees'), href: '/annual-fee' }]}>
            <Head title={__('Membership fees')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">{__('Membership fees')}</h1>
                <div className="grid gap-4 sm:grid-cols-3">
                    {tiles.map((s) => (
                        <Card key={s.label}>
                            <CardHeader>
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{s.label}</CardDescription>
                                <CardTitle className="text-xl">{s.value}</CardTitle>
                                {'note' in s && s.note && <p className="text-muted-foreground text-xs">{s.note}</p>}
                            </CardHeader>
                        </Card>
                    ))}
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{__('Schedule')}</CardTitle>
                        <CardDescription>
                            {monthly
                                ? __(
                                      'Each month is taken from your available commissions first; anything left is charged to your saved card on the same day each month. Membership fees never earn commission for anyone.',
                                  )
                                : __(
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
                                        <td className="py-2">{kindLabel(r)}</td>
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
