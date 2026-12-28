import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Bell, BellOff, Building2, Inbox, PartyPopper, Send, StickyNote } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Message {
    id: number;
    from: string;
    senderId: number | null;
    company: boolean;
    subject: string;
    body: string;
    sentAt: string | null;
    read: boolean;
}

interface Props {
    tab: 'inbox' | 'notes' | 'write';
    notes: { id: number; from: string; congrats: boolean; text: string; at: string }[];
    open: number;
    inbox: Message[];
    muted: number[];
    cannot: string | null;
    counts: Record<string, Record<string, number>>;
    weeklyLimit: number;
    sentThisWeek: number;
    history: {
        id: number;
        subject: string;
        status: string;
        scope: string;
        segment: string;
        recipients: number;
        read: number;
        note: string | null;
        at: string;
    }[];
}

const STATUS: Record<string, { label: string; className: string }> = {
    sent: { label: 'Sent', className: 'bg-emerald-700' },
    pending_review: { label: 'Waiting for CNG', className: 'bg-amber-600' },
    rejected: { label: 'Not sent', className: 'bg-red-700' },
    removed: { label: 'Removed by CNG', className: 'bg-slate-600' },
};

/** D21 · Messages. */
export default function Messages(props: Props) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={[{ title: __('Messages'), href: '/messages' }]}>
            <Head title={__('Messages')} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Messages')}</h1>
                    <nav aria-label={__('Message sections')} className="ml-auto flex gap-1 rounded-lg border p-1">
                        {(
                            [
                                ['inbox', __('Inbox')],
                                ['notes', __('Notes from my team')],
                                ['write', __('Message my team')],
                            ] as const
                        ).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/messages?tab=${key}`}
                                aria-current={props.tab === key ? 'page' : undefined}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    props.tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {label}
                            </Link>
                        ))}
                    </nav>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {props.tab === 'inbox' && <InboxView {...props} />}
                {props.tab === 'notes' && <NotesView notes={props.notes} />}
                {props.tab === 'write' && <Write {...props} />}
            </div>
        </AppLayout>
    );
}

/** Notes and congratulations sent from Team health, Team follow-ups and Celebrations. */
function NotesView({ notes }: { notes: Props['notes'] }) {
    if (notes.length === 0) {
        return (
            <Card>
                <CardContent className="text-muted-foreground flex items-center gap-2 p-8 text-sm">
                    <StickyNote className="size-5" aria-hidden />{' '}
                    {__('No notes yet. Notes and congratulations from your sponsor and upline appear here.')}
                </CardContent>
            </Card>
        );
    }

    return (
        <ul className="grid gap-3">
            {notes.map((n) => (
                <li key={n.id}>
                    <Card>
                        <CardContent className="flex gap-3 p-4">
                            <span className="bg-primary/10 text-primary grid size-10 shrink-0 place-items-center rounded-full" aria-hidden>
                                {n.congrats ? <PartyPopper className="size-5" /> : <StickyNote className="size-5" />}
                            </span>
                            <div className="min-w-0">
                                <p className="text-sm">
                                    <span className="font-semibold">{n.from}</span>
                                    <span className="text-muted-foreground"> · {formatDateTime(n.at)}</span>
                                </p>
                                <p className="mt-1 leading-relaxed whitespace-pre-line">{n.text}</p>
                            </div>
                        </CardContent>
                    </Card>
                </li>
            ))}
        </ul>
    );
}

function InboxView({ inbox, open, muted }: Props) {
    const [openId, setOpenId] = useState<number | null>(open || inbox.find((m) => !m.read)?.id || inbox[0]?.id || null);
    const current = inbox.find((m) => m.id === openId);

    // Mark the message on screen as read, including the one opened automatically.
    useEffect(() => {
        if (current && !current.read) router.reload({ data: { open: current.id }, only: ['inbox'] });
    }, [current]);

    if (inbox.length === 0) {
        return (
            <Card>
                <CardContent className="text-muted-foreground flex items-center gap-2 p-8 text-sm">
                    <Inbox className="size-5" aria-hidden /> {__('No messages yet. Messages from your leaders and from CNG appear here.')}
                </CardContent>
            </Card>
        );
    }

    return (
        <div className="grid gap-4 lg:grid-cols-[22rem_minmax(0,1fr)]">
            <Card className="overflow-hidden p-0">
                <ul>
                    {inbox.map((m) => (
                        <li key={m.id}>
                            <button
                                type="button"
                                onClick={() => setOpenId(m.id)}
                                className={cn('hover:bg-muted/60 grid w-full gap-0.5 border-b px-4 py-3 text-left', openId === m.id && 'bg-muted')}
                            >
                                <span className="flex items-center gap-2 text-sm">
                                    {!m.read && <span className="bg-primary size-2 rounded-full" aria-label={__('Unread')} />}
                                    <span className={cn('truncate', !m.read && 'font-semibold')}>{m.from}</span>
                                    <span className="text-muted-foreground ml-auto shrink-0 text-xs">{m.sentAt ? formatDateTime(m.sentAt) : ''}</span>
                                </span>
                                <span className={cn('truncate text-sm', !m.read ? 'font-medium' : 'text-muted-foreground')}>{m.subject}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            </Card>
            {current && (
                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center gap-2">
                            {current.company && <Building2 className="text-primary size-4" aria-hidden />}
                            <span className="font-medium">{current.from}</span>
                            <span className="text-muted-foreground text-sm">{current.sentAt ? formatDateTime(current.sentAt) : ''}</span>
                            {current.senderId !== null && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="ml-auto"
                                    onClick={() =>
                                        router.put(
                                            `/messages/mute/${current.senderId}`,
                                            { mute: !muted.includes(current.senderId!) },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {muted.includes(current.senderId) ? <Bell className="size-4" /> : <BellOff className="size-4" />}{' '}
                                    {muted.includes(current.senderId) ? __('Unmute') : __('Mute this person')}
                                </Button>
                            )}
                        </div>
                        <CardTitle className="text-xl">{current.subject}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="leading-relaxed whitespace-pre-line">{current.body}</p>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}

function Write({ cannot, counts, weeklyLimit, sentThisWeek, history }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const form = useForm({ scope: 'directs', segment: 'any', subject: '', body: '' });
    const reach = counts[form.data.scope]?.[form.data.segment] ?? 0;
    const left = Math.max(0, weeklyLimit - sentThisWeek);

    return (
        <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_26rem]">
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">{__('Message my team')}</CardTitle>
                    <CardDescription>
                        {__(
                            'Your team reads it in their back office and gets an alert. Their phone numbers and emails stay private. :left of :limit messages left this week.',
                            {
                                left,
                                limit: weeklyLimit,
                            },
                        )}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {cannot ? (
                        <p className="text-muted-foreground text-sm">{cannot}</p>
                    ) : (
                        <form
                            className="grid gap-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post('/messages', { onSuccess: () => form.reset('subject', 'body') });
                            }}
                        >
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="grid gap-1 text-sm font-medium">
                                    {__('Send to')}
                                    <select
                                        className="rounded-md border px-3 py-2"
                                        value={form.data.scope}
                                        onChange={(e) => form.setData('scope', e.target.value)}
                                    >
                                        <option value="directs">{__('People I enrolled')}</option>
                                        <option value="team">{__('My whole team (5 levels)')}</option>
                                    </select>
                                </label>
                                <label className="grid gap-1 text-sm font-medium">
                                    {__('Who')}
                                    <select
                                        className="rounded-md border px-3 py-2"
                                        value={form.data.segment}
                                        onChange={(e) => form.setData('segment', e.target.value)}
                                    >
                                        <option value="any">{__('Everyone')}</option>
                                        <option value="active">{__('Active members only')}</option>
                                        <option value="new">{__('Joined in the last 30 days')}</option>
                                    </select>
                                </label>
                            </div>
                            <p className="text-muted-foreground text-sm">
                                {__('This reaches :count people (fewer if some have muted you).', { count: reach })}
                            </p>
                            <label className="grid gap-1 text-sm font-medium">
                                {__('Subject')}
                                <Input maxLength={120} value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                            </label>
                            <label className="grid gap-1 text-sm font-medium">
                                {__('Message')}
                                <textarea
                                    className="rounded-md border px-3 py-2"
                                    rows={7}
                                    maxLength={2000}
                                    value={form.data.body}
                                    onChange={(e) => form.setData('body', e.target.value)}
                                />
                            </label>
                            <p className="text-muted-foreground text-xs">
                                {__(
                                    'Talk about the products, events, and learning. Messages that mention income or health claims are checked by CNG first.',
                                )}
                            </p>
                            <InputError message={errors.body} />
                            <Button
                                type="submit"
                                className="w-fit"
                                disabled={
                                    form.processing ||
                                    left === 0 ||
                                    reach === 0 ||
                                    form.data.subject.trim() === '' ||
                                    form.data.body.trim().length < 5
                                }
                            >
                                <Send className="size-4" /> {__('Send')}
                            </Button>
                        </form>
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">{__('Sent')}</CardTitle>
                </CardHeader>
                <CardContent>
                    {history.length === 0 ? (
                        <p className="text-muted-foreground text-sm">{__('Nothing sent yet.')}</p>
                    ) : (
                        <ul className="grid gap-3">
                            {history.map((h) => (
                                <li key={h.id} className="rounded-lg border p-3 text-sm">
                                    <div className="flex items-center gap-2">
                                        <span className="mr-auto font-medium">{h.subject}</span>
                                        <Badge className={STATUS[h.status]?.className}>{__(STATUS[h.status]?.label ?? h.status)}</Badge>
                                    </div>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {formatDateTime(h.at)}
                                        {h.status === 'sent' && ` · ${__(':read of :count read', { read: h.read, count: h.recipients })}`}
                                    </p>
                                    {h.note && h.status !== 'sent' && <p className="mt-1 text-xs text-red-800">{h.note}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
