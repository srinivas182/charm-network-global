import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, LifeBuoy } from 'lucide-react';
import { useState } from 'react';

interface Props {
    faqs: { q: string; a: string }[];
    categories: Record<string, string>;
    orders: string[];
    tickets: { id: number; reference: string; subject: string; category: string; order: string | null; status: string; at: string | null }[];
    replyByEmail: boolean;
}

const statusLabel: Record<string, { label: string; cls: string }> = {
    received: { label: 'Received', cls: 'border-sky-300 text-sky-800' },
    new: { label: 'Received', cls: 'border-sky-300 text-sky-800' },
    open: { label: 'Being looked at', cls: 'border-amber-300 text-amber-800' },
    pending: { label: 'Waiting for you', cls: 'border-violet-300 text-violet-800' },
    hold: { label: 'Being looked at', cls: 'border-amber-300 text-amber-800' },
    solved: { label: 'Solved', cls: 'border-emerald-300 text-emerald-700' },
    closed: { label: 'Closed', cls: 'border-slate-300 text-slate-600' },
};

/** D14 · Support. */
export default function Support({ faqs, categories, orders, tickets }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [openFaq, setOpenFaq] = useState<number | null>(0);
    const form = useForm({ category: 'orders', subject: '', body: '', order_reference: '' });
    const e = form.errors as Record<string, string>;

    return (
        <AppLayout breadcrumbs={[{ title: __('Support'), href: '/support' }]}>
            <Head title={__('Support')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Support')}</h1>
                    <p className="text-muted-foreground text-sm">
                        {__("Quick answers first. Still stuck? Send us a ticket and we'll reply by email.")}
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Quick answers')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-1">
                            {faqs.map((f, i) => (
                                <div key={f.q} className="border-t">
                                    <button
                                        className="flex w-full items-center justify-between gap-2 py-2 text-left text-sm font-medium"
                                        onClick={() => setOpenFaq(openFaq === i ? null : i)}
                                    >
                                        {f.q}
                                        <ChevronDown className={cn('size-4 shrink-0 transition', openFaq === i && 'rotate-180')} />
                                    </button>
                                    {openFaq === i && <p className="text-muted-foreground pb-3 text-sm">{f.a}</p>}
                                </div>
                            ))}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <LifeBuoy className="size-4" /> {__('Open a ticket')}
                            </CardTitle>
                            <CardDescription>{__('Choosing the order it is about helps us answer faster.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                className="grid gap-3"
                                onSubmit={(ev) => {
                                    ev.preventDefault();
                                    form.post('/support', {
                                        preserveScroll: true,
                                        onSuccess: () => form.reset('subject', 'body', 'order_reference'),
                                    });
                                }}
                            >
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="cat">{__('About')}</Label>
                                        <select
                                            id="cat"
                                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                            value={form.data.category}
                                            onChange={(ev) => form.setData('category', ev.target.value)}
                                        >
                                            {Object.entries(categories).map(([k, v]) => (
                                                <option key={k} value={k}>
                                                    {v}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="order">{__('Order (optional)')}</Label>
                                        <select
                                            id="order"
                                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                            value={form.data.order_reference}
                                            onChange={(ev) => form.setData('order_reference', ev.target.value)}
                                        >
                                            <option value="">{__('None')}</option>
                                            {orders.map((o) => (
                                                <option key={o} value={o}>
                                                    {o}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={e.order_reference} />
                                    </div>
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="subject">{__('Subject')}</Label>
                                    <Input id="subject" value={form.data.subject} onChange={(ev) => form.setData('subject', ev.target.value)} />
                                    <InputError message={e.subject} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="body">{__('How can we help?')}</Label>
                                    <textarea
                                        id="body"
                                        rows={5}
                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                        value={form.data.body}
                                        onChange={(ev) => form.setData('body', ev.target.value)}
                                    />
                                    <InputError message={e.body} />
                                </div>
                                <Button type="submit" disabled={form.processing} className="justify-self-start bg-[#0F7B6C] hover:bg-[#0c6a5d]">
                                    {__('Send ticket')}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{__('My tickets')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {tickets.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{__('No tickets yet.')}</p>
                        ) : (
                            <table className="w-full text-sm">
                                <tbody>
                                    {tickets.map((t) => (
                                        <tr key={t.id} className="border-t">
                                            <td className="py-2">
                                                <span className="font-medium">{t.subject}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {t.reference} · {t.category}
                                                    {t.order && ` · ${t.order}`} · {formatDateTime(t.at)}
                                                </span>
                                            </td>
                                            <td className="py-2 text-right">
                                                <Badge variant="outline" className={(statusLabel[t.status] ?? statusLabel.received).cls}>
                                                    {__((statusLabel[t.status] ?? statusLabel.received).label)}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
