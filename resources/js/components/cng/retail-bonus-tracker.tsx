import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { formatDate } from '@/types/commerce';
import { Receipt } from 'lucide-react';

export interface RetailTracker {
    percent: number;
    months: { month: string; orders: number; salesCents: number; bonusCents: number; releaseOn: string | null; paid: boolean }[];
    thisMonth: { orders: { name: string; orderedAt: string; salesCents: number; bonusCents: number; status: 'paid' | 'cancelled' }[] };
}

const monthName = (m: string) => new Date(`${m}-15T12:00:00`).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });

/** Sprint 29d · Customer clothing sales through the member's link, and the month-end retail bonus, month by month. */
export default function RetailBonusTracker({ data }: { data: RetailTracker }) {
    const current = data.months[0];

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Receipt className="size-4" /> {__('Retail bonus tracker')}
                </CardTitle>
                <CardDescription>
                    {data.percent > 0
                        ? __(
                              'Clothing your customers bought through your link or website, and the :percent% bonus paid on the last day of the month.',
                              {
                                  percent: data.percent,
                              },
                          )
                        : __('The retail bonus is switched off at the moment. Your customer sales are still tracked here.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4 text-sm">
                {current && (
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-lg border p-3">
                            <p className="text-muted-foreground text-xs">{__('Customer sales this month')}</p>
                            <p className="text-xl font-semibold tabular-nums">{formatCents(current.salesCents)}</p>
                            <p className="text-muted-foreground text-xs">{__(':count orders', { count: current.orders })}</p>
                        </div>
                        <div className="rounded-lg border p-3">
                            <p className="text-muted-foreground text-xs">{__('Bonus this month so far')}</p>
                            <p className="text-xl font-semibold text-emerald-700 tabular-nums">{formatCents(current.bonusCents)}</p>
                            <p className="text-muted-foreground text-xs">
                                {current.releaseOn
                                    ? __('Paid :date', { date: formatDate(current.releaseOn) })
                                    : __('Paid on the last day of the month')}
                            </p>
                        </div>
                        <div className="rounded-lg border p-3">
                            <p className="text-muted-foreground text-xs">{__('Last 12 months')}</p>
                            <p className="text-xl font-semibold tabular-nums">{formatCents(data.months.reduce((t, m) => t + m.bonusCents, 0))}</p>
                            <p className="text-muted-foreground text-xs">
                                {__('on :sales of customer sales', { sales: formatCents(data.months.reduce((t, m) => t + m.salesCents, 0)) })}
                            </p>
                        </div>
                    </div>
                )}

                {data.thisMonth.orders.length > 0 && (
                    <div>
                        <p className="mb-1 font-medium">{__('This month’s customer orders')}</p>
                        <ul className="divide-y">
                            {data.thisMonth.orders.map((o) => (
                                <li key={o.name} className="flex flex-wrap justify-between gap-2 py-1.5">
                                    <span>
                                        {o.name} · {formatDate(o.orderedAt)}
                                        {o.status === 'cancelled' && (
                                            <Badge variant="outline" className="ml-2">
                                                {__('Canceled')}
                                            </Badge>
                                        )}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatCents(o.salesCents)} → <span className="text-emerald-700">{formatCents(o.bonusCents)}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left text-xs">
                            <tr>
                                <th className="py-1.5 font-semibold">{__('Month')}</th>
                                <th className="py-1.5 text-right font-semibold">{__('Orders')}</th>
                                <th className="py-1.5 text-right font-semibold">{__('Customer sales')}</th>
                                <th className="py-1.5 text-right font-semibold">{__('Bonus')}</th>
                                <th className="py-1.5 pl-3 font-semibold">{__('Status')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.months.map((m) => (
                                <tr key={m.month} className="border-t">
                                    <td className="py-1.5">{monthName(m.month)}</td>
                                    <td className="py-1.5 text-right tabular-nums">{m.orders}</td>
                                    <td className="py-1.5 text-right tabular-nums">{formatCents(m.salesCents)}</td>
                                    <td className="py-1.5 text-right tabular-nums">{formatCents(m.bonusCents)}</td>
                                    <td className="py-1.5 pl-3">
                                        {m.bonusCents === 0
                                            ? '—'
                                            : m.paid
                                              ? __('Added to your wallet')
                                              : __('Paid :date', { date: m.releaseOn ? formatDate(m.releaseOn) : '' })}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    );
}
