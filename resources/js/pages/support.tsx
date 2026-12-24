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

interface Ticket {
    id: number;
    reference: string;
    subject: string;
    category: string;
    order: string | null;
    status: string;
    at: string | null;
    body: string;
    replies: { id: number; staff: boolean; body: string; at: string | null }[];
}

interface Props {
    faqs: { q: string; a: string }[];
    categories: Record<string, string>;
    orders: string[];
    tickets: Ticket[];
    replyByEmail: boolean;
}

const statusLabel: Record<string, { label: string; cls: string }> = {
    received: { label: 'Received', cls: 'border-sky-300 text-sky-800 dark:border-sky-700 dark:text-sky-300' },
    new: { label: 'Received', cls: 'border-sky-300 text-sky-800 dark:border-sky-700 dark:text-sky-300' },
    open: { label: 'Being looked at', cls: 'border-amber-300 text-amber-800 dark:border-amber-700 dark:text-amber-300' },
    pending: { label: 'Waiting for you', cls: 'border-violet-300 text-violet-800 dark:border-violet-700 dark:text-violet-300' },
    hold: { label: 'Being looked at', cls: 'border-amber-300 text-amber-800 dark:border-amber-700 dark:text-amber-300' },
    solved: { label: 'Solved', cls: 'border-emerald-300 text-emerald-700 dark:border-emerald-700 dark:text-emerald-300' },
    closed: { label: 'Closed', cls: 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300' },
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
                                <Button type="submit" disabled={form.processing} className="justify-self-start bg-[#990000] hover:bg-[#7a0000]">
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
                            <ul className="grid">
                                {tickets.map((t) => (
                                    <TicketRow key={t.id} ticket={t} />
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

/** One ticket: tap to read the conversation with CNG support and add a message. */
function TicketRow({ ticket: t }: { ticket: Ticket }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ body: '' });
    const answered = t.replies.filter((r) => r.staff).length;
    const status = statusLabel[t.status] ?? statusLabel.received;

    return (
        <li className="border-t">
            <button
                type="button"
                className="flex w-full items-center gap-3 py-2 text-left text-sm"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                <span className="min-w-0 flex-1">
                    <span className="font-medium">{t.subject}</span>
                    <span className="text-muted-foreground block text-xs">
                        {t.reference} · {t.category}
                        {t.order && ` · ${t.order}`} · {formatDateTime(t.at)}
                        {answered > 0 && ` · ${__('Support has answered')}`}
                    </span>
                </span>
                <Badge variant="outline" className={status.cls}>
                    {__(status.label)}
                </Badge>
                <ChevronDown className={cn('size-4 shrink-0 transition-transform', open && 'rotate-180')} aria-hidden />
            </button>
            {open && (
                <div className="grid gap-2 pb-4">
                    <div className="bg-muted/50 rounded-lg border p-3 text-sm">
                        <p className="text-muted-foreground mb-1 text-xs">{__('You wrote')}</p>
                        <p className="whitespace-pre-line">{t.body}</p>
                    </div>
                    {t.replies.map((r) => (
                        <div
                            key={r.id}
                            className={cn(
                                'rounded-lg border p-3 text-sm',
                                r.staff ? 'mr-6 border-[#990000]/20 bg-[#990000]/[0.04] dark:bg-[#990000]/15' : 'bg-muted/50 ml-6',
                            )}
                        >
                            <p className="text-muted-foreground mb-1 text-xs">
                                {r.staff ? __('CNG support') : __('You')} · {formatDateTime(r.at)}
                            </p>
                            <p className="whitespace-pre-line">{r.body}</p>
                        </div>
                    ))}
                    <form
                        className="grid gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/support/${t.id}/reply`, { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        <textarea
                            rows={3}
                            maxLength={5000}
                            aria-label={__('Add a message to :reference', { reference: t.reference })}
                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            placeholder={__('Add more details or answer support here.')}
                        />
                        <InputError message={form.errors.body} />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            className="w-fit"
                            disabled={form.processing || form.data.body.trim().length < 2}
                        >
                            {__('Send')}
                        </Button>
                    </form>
                </div>
            )}
        </li>
    );
}
