import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Inbox, LifeBuoy, Search, Send, UserRound } from 'lucide-react';
import { useState } from 'react';

type Status = 'open' | 'pending' | 'solved';

interface Row {
    id: number;
    reference: string;
    subject: string;
    category: string;
    order: string | null;
    status: string;
    waiting: boolean;
    member: { name: string; email: string; id: number | null };
    at: string | null;
    lastReplyAt: string | null;
}

interface Current extends Row {
    body: string;
    zendeskId: number | null;
    replies: { id: number; staff: boolean; author: string; body: string; at: string | null }[];
}

interface Props {
    filter: 'waiting' | 'pending' | 'solved' | 'all';
    search: string;
    counts: { waiting: number; pending: number };
    tickets: Row[];
    current: Current | null;
    statuses: Status[];
    zendesk: boolean;
}

const FILTERS = [
    ['waiting', 'Waiting for us'],
    ['pending', 'Waiting for member'],
    ['solved', 'Solved'],
    ['all', 'All'],
] as const;

const STATUS_LABEL: Record<string, string> = {
    received: 'New',
    new: 'New',
    open: 'Open',
    pending: 'Waiting for member',
    hold: 'On hold',
    solved: 'Solved',
    closed: 'Closed',
};

function StatusBadge({ row }: { row: Row }) {
    const solved = row.status === 'solved' || row.status === 'closed';

    return (
        <Badge
            variant="outline"
            className={cn(
                row.waiting && 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200',
                solved && 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200',
            )}
        >
            {STATUS_LABEL[row.status] ?? row.status}
        </Badge>
    );
}

/** A27 · Support tickets: what members asked on D14, the conversation, and the reply box. */
export default function SupportTickets({ filter, search, counts, tickets, current, statuses, zendesk }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [q, setQ] = useState(search);
    const query = (extra: Record<string, string | number>) => ({ filter, ...(search ? { q: search } : {}), ...extra });

    return (
        <AppLayout breadcrumbs={[{ title: 'Support tickets', href: '/admin/support' }]}>
            <Head title="Support tickets" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="flex items-center gap-2 text-2xl font-semibold tracking-tight">
                        <LifeBuoy className="size-6 text-[#990000] dark:text-red-400" aria-hidden /> Support tickets
                    </h1>
                    <p className="text-muted-foreground text-sm">
                        Every ticket members open on Support (D14). Reply here: the member gets an email and an alert, and sees the answer on their
                        Support page. {counts.waiting} waiting for us · {counts.pending} waiting for the member.
                        {zendesk && ' Zendesk is connected too, so tickets also appear there.'}
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-1">
                        {FILTERS.map(([key, label]) => (
                            <Button key={key} size="sm" variant={filter === key ? 'default' : 'outline'} asChild>
                                <Link href="/admin/support" data={{ filter: key, ...(search ? { q: search } : {}) }}>
                                    {label}
                                    {key === 'waiting' && counts.waiting > 0 && (
                                        <span className="ml-1 rounded-full bg-white/20 px-1.5 text-xs">{counts.waiting}</span>
                                    )}
                                </Link>
                            </Button>
                        ))}
                    </div>
                    <form
                        className="flex gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get('/admin/support', { filter, ...(q.trim() ? { q: q.trim() } : {}) }, { preserveState: true });
                        }}
                    >
                        <Input
                            className="h-9 w-64"
                            placeholder="Ticket, member ID, name, email, or order"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            aria-label="Search tickets"
                        />
                        <Button size="sm" variant="outline" type="submit">
                            <Search className="size-4" /> Search
                        </Button>
                    </form>
                </div>

                <div className="grid gap-4 lg:grid-cols-[24rem_minmax(0,1fr)]">
                    <Card className="overflow-hidden p-0">
                        {tickets.length === 0 ? (
                            <p className="text-muted-foreground flex items-center gap-2 p-6 text-sm">
                                <Inbox className="size-5" aria-hidden /> No tickets here.
                            </p>
                        ) : (
                            <ul>
                                {tickets.map((t) => (
                                    <li key={t.id}>
                                        <Link
                                            href="/admin/support"
                                            data={query({ open: t.id })}
                                            preserveScroll
                                            className={cn('hover:bg-muted/60 grid gap-1 border-b px-4 py-3', current?.id === t.id && 'bg-muted')}
                                        >
                                            <span className="flex items-center gap-2 text-xs">
                                                {t.waiting && <span className="size-2 rounded-full bg-amber-500" aria-label="Waiting for us" />}
                                                <span className="font-mono">{t.reference}</span>
                                                <span className="text-muted-foreground ml-auto">
                                                    {t.at ? formatDateTime(t.lastReplyAt ?? t.at) : ''}
                                                </span>
                                            </span>
                                            <span className={cn('truncate text-sm', t.waiting && 'font-semibold')}>{t.subject}</span>
                                            <span className="text-muted-foreground flex items-center gap-2 truncate text-xs">
                                                {t.member.name}
                                                {t.member.id !== null && ` · #${t.member.id}`} · {t.category}
                                                <span className="ml-auto">
                                                    <StatusBadge row={t} />
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {current ? (
                        <TicketView ticket={current} statuses={statuses} />
                    ) : (
                        <Card>
                            <CardContent className="text-muted-foreground p-8 text-sm">Choose a ticket to read it and reply.</CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

function TicketView({ ticket, statuses }: { ticket: Current; statuses: Status[] }) {
    const form = useForm({ body: '', status: 'pending' as Status });
    const [reason, setReason] = useState('');
    const [newStatus, setNewStatus] = useState<Status>('solved');
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="font-mono">{ticket.reference}</span>
                    <StatusBadge row={ticket} />
                    <span className="text-muted-foreground">{ticket.category}</span>
                    {ticket.order && <span className="text-muted-foreground">· Order {ticket.order}</span>}
                    {ticket.zendeskId && <span className="text-muted-foreground">· Zendesk #{ticket.zendeskId}</span>}
                </div>
                <CardTitle className="text-xl">{ticket.subject}</CardTitle>
                <CardDescription className="flex flex-wrap items-center gap-1">
                    <UserRound className="size-4" aria-hidden /> {ticket.member.name} · {ticket.member.email}
                    {ticket.member.id !== null && (
                        <Link href={`/admin/members/${ticket.member.id}`} className="ml-1 underline underline-offset-2">
                            Member #{ticket.member.id}
                        </Link>
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <ol className="grid gap-3">
                    <li className="bg-muted/50 rounded-lg border p-3">
                        <p className="text-muted-foreground mb-1 text-xs">
                            {ticket.member.name} · {ticket.at ? formatDateTime(ticket.at) : ''}
                        </p>
                        <p className="text-sm leading-relaxed whitespace-pre-line">{ticket.body}</p>
                    </li>
                    {ticket.replies.map((r) => (
                        <li
                            key={r.id}
                            className={cn(
                                'rounded-lg border p-3',
                                r.staff ? 'ml-6 border-[#990000]/20 bg-[#990000]/[0.04] dark:bg-[#990000]/15' : 'bg-muted/50 mr-6',
                            )}
                        >
                            <p className="text-muted-foreground mb-1 text-xs">
                                {r.staff ? `${r.author} (CNG support)` : r.author} · {r.at ? formatDateTime(r.at) : ''}
                            </p>
                            <p className="text-sm leading-relaxed whitespace-pre-line">{r.body}</p>
                        </li>
                    ))}
                </ol>

                <form
                    className="grid gap-2 border-t pt-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/admin/support/${ticket.id}/reply`, {
                            preserveScroll: true,
                            onSuccess: () => form.reset('body'),
                        });
                    }}
                >
                    <label htmlFor="reply" className="text-sm font-medium">
                        Reply to {ticket.member.name}
                    </label>
                    <textarea
                        id="reply"
                        rows={5}
                        maxLength={5000}
                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        placeholder="Write your answer. The member reads it on their Support page and by email."
                    />
                    <InputError message={form.errors.body} />
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="text-muted-foreground text-sm" htmlFor="after">
                            After sending
                        </label>
                        <select
                            id="after"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={form.data.status}
                            onChange={(e) => form.setData('status', e.target.value as Status)}
                        >
                            <option value="pending">Wait for the member</option>
                            <option value="solved">Mark solved</option>
                            <option value="open">Keep open (we still owe an answer)</option>
                        </select>
                        <Button type="submit" className="ml-auto" disabled={form.processing || form.data.body.trim().length < 2}>
                            <Send className="size-4" /> Send reply
                        </Button>
                    </div>
                </form>

                <div className="grid gap-2 border-t pt-4">
                    <p className="text-sm font-medium">Change status without replying</p>
                    <div className="flex flex-wrap gap-2">
                        <select
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={newStatus}
                            onChange={(e) => setNewStatus(e.target.value as Status)}
                            aria-label="New status"
                        >
                            {statuses.map((s) => (
                                <option key={s} value={s}>
                                    {STATUS_LABEL[s]}
                                </option>
                            ))}
                        </select>
                        <Input
                            className="h-9 min-w-48 flex-1"
                            placeholder="Reason (kept in the audit log)"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                        />
                        <Button
                            size="sm"
                            variant="outline"
                            className="h-9"
                            disabled={reason.trim().length < 3}
                            onClick={() =>
                                router.put(
                                    `/admin/support/${ticket.id}/status`,
                                    { status: newStatus, reason },
                                    { preserveScroll: true, onSuccess: () => setReason('') },
                                )
                            }
                        >
                            Save status
                        </Button>
                    </div>
                    <InputError message={errors.reason} />
                </div>
            </CardContent>
        </Card>
    );
}
