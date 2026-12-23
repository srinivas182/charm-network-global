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
import { AlertTriangle, CheckCircle2, Clock, ShieldCheck, Trash2, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    month: string;
    meter: { month: string; retailCents: number; personalCents: number; percent: number; target: number };
    sales: {
        id: number;
        soldOn: string;
        customer: string;
        email: string | null;
        items: string;
        cents: number;
        method: string;
        confirmation: string | null;
        receipt: 'awaiting' | 'verified' | 'disputed' | 'unconfirmed' | null;
        removable: boolean;
    }[];
    attestedAt: string | null;
    statement: string;
    receipts: { recorded: number; verified: number; awaiting: number; disputed: number; unconfirmed: number };
    certification: string;
    daysLeftInMonth: number;
}

const methods = [
    ['cash', 'Cash'],
    ['check', 'Check'],
    ['money_order', 'Money order'],
    ['card', 'Credit / debit card'],
] as const;

const methodLabel: Record<string, string> = Object.fromEntries([...methods, ['transfer', 'Transfer'], ['shopify', 'Shopify'], ['other', 'Other']]);

const receiptBadge = {
    verified: { label: 'Verified by customer', icon: ShieldCheck, className: 'bg-emerald-50 text-emerald-800 ring-emerald-200' },
    awaiting: { label: 'Waiting for customer', icon: Clock, className: 'bg-slate-50 text-slate-700 ring-slate-200' },
    disputed: { label: 'Customer said No', icon: XCircle, className: 'bg-red-50 text-red-800 ring-red-200' },
    unconfirmed: { label: 'Customer did not answer', icon: AlertTriangle, className: 'bg-amber-50 text-amber-800 ring-amber-200' },
} as const;

/** D10 · Retail sales log and the monthly attestation. */
export default function RetailLog({ month, meter, sales, attestedAt, statement, receipts, certification, daysLeftInMonth }: Props) {
    const { flash } = usePage<SharedData>().props;
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        sold_on: today,
        customer_name: '',
        customer_email: '',
        product: 'book',
        quantity: '1',
        amount: '',
        payment_method: 'cash',
        certify: false,
    });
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
                {current && receipts.recorded - receipts.disputed === 0 && (
                    <p
                        role="status"
                        className={cn(
                            'flex gap-2 rounded-md border px-3 py-2 text-sm',
                            daysLeftInMonth <= 7 ? 'border-red-200 bg-red-50 text-red-900' : 'border-amber-200 bg-amber-50 text-amber-900',
                        )}
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                        {daysLeftInMonth <= 7
                            ? __('Urgent: :days days left. Record at least one Honesty Receipt this month.', { days: daysLeftInMonth })
                            : __('Record at least one Honesty Receipt each month: a sale to a retail customer outside the network.')}
                    </p>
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
                            <CardTitle className="text-base">{__('Honesty Receipt')}</CardTitle>
                            <CardDescription>
                                {__('Verified end-user retail sale. Your customer gets a receipt by email to confirm it.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-3"
                                onSubmit={(ev) => {
                                    ev.preventDefault();
                                    form.post('/retail-log', {
                                        preserveScroll: true,
                                        onSuccess: () => form.reset('customer_name', 'customer_email', 'quantity', 'amount', 'certify'),
                                    });
                                }}
                            >
                                <Field id="sold_on" label={__('Sale date')} error={e.sold_on}>
                                    <Input
                                        id="sold_on"
                                        type="date"
                                        max={today}
                                        value={form.data.sold_on}
                                        onChange={(ev) => form.setData('sold_on', ev.target.value)}
                                    />
                                </Field>
                                <Field id="customer_name" label={__('Customer full name')} error={e.customer_name}>
                                    <Input
                                        id="customer_name"
                                        autoComplete="off"
                                        placeholder={__('First and last name')}
                                        value={form.data.customer_name}
                                        onChange={(ev) => form.setData('customer_name', ev.target.value)}
                                    />
                                </Field>
                                <Field
                                    id="customer_email"
                                    label={__('Customer email')}
                                    hint={__('Required: we email the customer their receipt.')}
                                    error={e.customer_email}
                                >
                                    <Input
                                        id="customer_email"
                                        type="email"
                                        autoComplete="off"
                                        value={form.data.customer_email}
                                        onChange={(ev) => form.setData('customer_email', ev.target.value)}
                                    />
                                </Field>
                                <fieldset className="grid gap-1.5">
                                    <legend className="mb-1.5 text-sm font-medium">{__('Product sold')}</legend>
                                    <div className="flex gap-2">
                                        {(
                                            [
                                                ['book', __('Book')],
                                                ['clothing', __('Clothing')],
                                            ] as const
                                        ).map(([value, label]) => (
                                            <label
                                                key={value}
                                                className={cn(
                                                    'flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-2 rounded-md border px-3 text-sm',
                                                    form.data.product === value && 'border-[#990000] bg-[#990000]/5 font-medium',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name="product"
                                                    value={value}
                                                    checked={form.data.product === value}
                                                    onChange={() => form.setData('product', value)}
                                                />
                                                {label}
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={e.product} />
                                </fieldset>
                                <div className="grid grid-cols-2 gap-3">
                                    <Field id="quantity" label={__('Quantity')} error={e.quantity}>
                                        <Input
                                            id="quantity"
                                            type="number"
                                            min={1}
                                            max={99}
                                            inputMode="numeric"
                                            value={form.data.quantity}
                                            onChange={(ev) => form.setData('quantity', ev.target.value)}
                                        />
                                    </Field>
                                    <Field id="amount" label={__('Amount ($)')} error={e.amount}>
                                        <Input
                                            id="amount"
                                            inputMode="decimal"
                                            value={form.data.amount}
                                            onChange={(ev) => form.setData('amount', ev.target.value)}
                                        />
                                    </Field>
                                </div>
                                <fieldset className="grid gap-1.5">
                                    <legend className="mb-1.5 text-sm font-medium">{__('Payment method')}</legend>
                                    <div className="grid grid-cols-2 gap-2">
                                        {methods.map(([value, label]) => (
                                            <label
                                                key={value}
                                                className="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm"
                                            >
                                                <input
                                                    type="radio"
                                                    name="payment_method"
                                                    value={value}
                                                    checked={form.data.payment_method === value}
                                                    onChange={() => form.setData('payment_method', value)}
                                                />
                                                {__(label)}
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={e.payment_method} />
                                </fieldset>
                                <div className={cn('grid gap-2 rounded-md border p-3', e.certify && 'border-red-300 bg-red-50/50')}>
                                    <label className="flex items-start gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="mt-1"
                                            name="certify"
                                            checked={form.data.certify}
                                            onChange={(ev) => form.setData('certify', ev.target.checked)}
                                        />
                                        <span>
                                            <span className="font-semibold">{__('Record Sale — Distributor Certification:')}</span>{' '}
                                            {__(certification)}
                                        </span>
                                    </label>
                                    <InputError message={e.certify} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={form.processing || !form.data.certify}
                                    className="min-h-11 bg-[#990000] hover:bg-[#7a0000]"
                                >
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
                                <CardDescription>
                                    {__(':verified verified by the customer · :awaiting waiting · :disputed disputed', {
                                        verified: receipts.verified,
                                        awaiting: receipts.awaiting,
                                        disputed: receipts.disputed,
                                    })}
                                </CardDescription>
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
                                                            {s.items} · {__(methodLabel[s.method] ?? s.method)}
                                                            {s.email && ` · ${s.email}`}
                                                            {s.confirmation && ` · ${s.confirmation}`}
                                                        </span>
                                                        {s.receipt && <ReceiptBadge status={s.receipt} />}
                                                    </td>
                                                    <td className="py-1.5 text-right">{formatCents(s.cents)}</td>
                                                    <td className="py-1.5 text-right">
                                                        {s.removable && (
                                                            <button
                                                                aria-label={__('Remove sale')}
                                                                className="text-muted-foreground hover:text-red-600"
                                                                onClick={() => router.delete(`/retail-log/${s.id}`, { preserveScroll: true })}
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </button>
                                                        )}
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

function Field({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string; children: React.ReactNode }) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function ReceiptBadge({ status }: { status: keyof typeof receiptBadge }) {
    const b = receiptBadge[status];
    const Icon = b.icon;

    return (
        <span className={cn('mt-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs ring-1', b.className)}>
            <Icon className="size-3" aria-hidden /> {__(b.label)}
        </span>
    );
}
