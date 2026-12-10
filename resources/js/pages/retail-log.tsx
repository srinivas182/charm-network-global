import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    month: string;
    meter: { month: string; retailCents: number; personalCents: number; percent: number; target: number };
    sales: { id: number; soldOn: string; customer: string; items: string; cents: number; method: string; confirmation: string | null }[];
    attestedAt: string | null;
    statement: string;
}

/** D10 · Retail sales log and the monthly attestation. */
export default function RetailLog({ month, meter, sales, attestedAt, statement }: Props) {
    const { flash } = usePage<SharedData>().props;
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({ sold_on: today, customer_name: '', items: '', amount: '', payment_method: 'cash', confirmation: '' });
    const e = form.errors as Record<string, string>;
    const [confirm, setConfirm] = useState(false);
    const onTarget = meter.percent >= meter.target;
    const current = month === today.slice(0, 7);

    return (
        <AppLayout breadcrumbs={[{ title: __('Retail log'), href: '/retail-log' }]}>
            <Head title={__('Retail log')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">{__('Retail sales log')}</h1>
                        <p className="text-muted-foreground text-sm">
                            {__('Record what you sell to customers. It shows that commissions come from real retail sales, not stockpiling.')}
                        </p>
                    </div>
                    <Input
                        type="month"
                        aria-label={__('Month')}
                        className="w-44"
                        value={month}
                        onChange={(ev) => router.get('/retail-log', { month: ev.target.value }, { preserveState: true })}
                    />
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <Card>
                    <CardHeader>
                        <CardDescription className="text-xs font-semibold tracking-wide uppercase">
                            {__('Retail share,')} {month}
                        </CardDescription>
                        <CardTitle className={cn('text-3xl', onTarget ? 'text-emerald-700' : 'text-amber-700')}>{meter.percent}%</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-2">
                        <div className="bg-muted relative h-3 overflow-hidden rounded-full">
                            <div
                                className={cn('h-full', onTarget ? 'bg-emerald-600' : 'bg-amber-500')}
                                style={{ width: `${Math.min(100, meter.percent)}%` }}
                            />
                            <div
                                className="absolute top-0 h-full w-0.5 bg-black/60"
                                style={{ left: `${meter.target}%` }}
                                title={`Target ${meter.target}%`}
                            />
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {__('Retail sales')} {formatCents(meter.retailCents)} {__('· your own purchases')} {formatCents(meter.personalCents)}{' '}
                            {__('· target')} {meter.target}
                            {__('% retail')}
                        </p>
                    </CardContent>
                </Card>

                <div className="grid gap-4 lg:grid-cols-[22rem_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Add a sale')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-3"
                                onSubmit={(ev) => {
                                    ev.preventDefault();
                                    form.post('/retail-log', {
                                        preserveScroll: true,
                                        onSuccess: () => form.reset('customer_name', 'items', 'amount', 'confirmation'),
                                    });
                                }}
                            >
                                {(
                                    [
                                        ['sold_on', __('Date'), 'date'],
                                        ['customer_name', __('Customer'), 'text'],
                                        ['items', __('What they bought'), 'text'],
                                        ['amount', __('Amount ($)'), 'text'],
                                        ['confirmation', __('Receipt or confirmation no. (optional)'), 'text'],
                                    ] as const
                                ).map(([key, label, type]) => (
                                    <div key={key} className="grid gap-1.5">
                                        <Label htmlFor={key}>{label}</Label>
                                        <Input
                                            id={key}
                                            type={type}
                                            inputMode={key === 'amount' ? 'decimal' : undefined}
                                            value={form.data[key]}
                                            onChange={(ev) => form.setData(key, ev.target.value)}
                                        />
                                        <InputError message={e[key]} />
                                    </div>
                                ))}
                                <div className="grid gap-1.5">
                                    <Label htmlFor="method">{__('Paid by')}</Label>
                                    <select
                                        id="method"
                                        className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                        value={form.data.payment_method}
                                        onChange={(ev) => form.setData('payment_method', ev.target.value)}
                                    >
                                        {['cash', 'card', 'transfer', 'shopify', 'other'].map((m) => (
                                            <option key={m} value={m}>
                                                {m}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button type="submit" disabled={form.processing}>
                                    {__('Record sale')}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    {__('Sales in')} {month}
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {sales.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">{__('No sales recorded for this month.')}</p>
                                ) : (
                                    <table className="w-full text-sm">
                                        <tbody>
                                            {sales.map((s) => (
                                                <tr key={s.id} className="border-t align-top">
                                                    <td className="py-1.5 whitespace-nowrap">{formatDate(s.soldOn)}</td>
                                                    <td className="py-1.5">
                                                        {s.customer}
                                                        <span className="text-muted-foreground block text-xs">
                                                            {s.items} · {s.method}
                                                            {s.confirmation && ` · ${s.confirmation}`}
                                                        </span>
                                                    </td>
                                                    <td className="py-1.5 text-right">{formatCents(s.cents)}</td>
                                                    <td className="py-1.5 text-right">
                                                        <button
                                                            aria-label={__('Remove sale')}
                                                            className="text-muted-foreground hover:text-red-600"
                                                            onClick={() => router.delete(`/retail-log/${s.id}`, { preserveScroll: true })}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">{__('Monthly attestation')}</CardTitle>
                                <CardDescription>{__('Sign once a month, for the current month.')}</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3 text-sm">
                                <p className="bg-muted/40 rounded-md p-3">{statement}</p>
                                {attestedAt ? (
                                    <p className="flex items-center gap-2 text-emerald-700">
                                        <CheckCircle2 className="size-4" /> {__('Signed')} {formatDateTime(attestedAt)}
                                    </p>
                                ) : current ? (
                                    <>
                                        <label className="flex items-center gap-2">
                                            <input type="checkbox" checked={confirm} onChange={(ev) => setConfirm(ev.target.checked)} />{' '}
                                            {__('I confirm the statement above.')}
                                        </label>
                                        <Button
                                            className="justify-self-start"
                                            disabled={!confirm}
                                            onClick={() => router.post('/retail-log/attest', { confirm }, { preserveScroll: true })}
                                        >
                                            {__('Sign for')} {month}
                                        </Button>
                                    </>
                                ) : (
                                    <p className="text-muted-foreground">{__('Not signed for this month.')}</p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
