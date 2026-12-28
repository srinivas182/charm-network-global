import EventForm from '@/components/cng/event-form';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';

type T = { en: string; es: string };
type Flag = { field: string; phrase: string; label: string };
interface Msg {
    id: number;
    from: string;
    subject: T;
    body: T;
    scope: string;
    segment: string;
    status: string;
    flags: Flag[];
    recipients: number;
    read: number;
    sendAt: string | null;
    sentAt: string | null;
    note: string | null;
}
interface Ev {
    id: number;
    title: string;
    description: string;
    host: string;
    kind: string;
    startsAt: string;
    status: string;
    flags: Flag[];
    going: number;
    attended: number;
    firstTime: boolean;
}
interface Props {
    tab: 'review' | 'messages' | 'events' | 'settings';
    pendingBroadcasts: Msg[];
    pendingEvents: Ev[];
    messages: Msg[];
    events: Ev[];
    audience: Record<string, number>;
    settings: { min_directs: number; weekly_limit: number; leader_in_person: boolean };
}

function Flags({ flags }: { flags: Flag[] }) {
    if (flags.length === 0) return null;
    return (
        <ul className="grid gap-1 text-xs">
            {flags.map((f, i) => (
                <li key={i} className="flex items-center gap-1 text-amber-800">
                    <AlertTriangle className="size-3.5" aria-hidden /> “{f.phrase}” · {f.label}
                </li>
            ))}
        </ul>
    );
}

function Decide({ url, actions }: { url: string; actions: [string, string, 'default' | 'outline' | 'destructive'][] }) {
    const [reason, setReason] = useState('');
    return (
        <div className="flex flex-wrap gap-2">
            <Input
                aria-label="Reason"
                placeholder="Reason (kept in the audit log)"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                className="max-w-sm"
            />
            {actions.map(([action, label, variant]) => (
                <Button
                    key={action}
                    size="sm"
                    variant={variant}
                    disabled={reason.trim().length < 5}
                    onClick={() => router.post(url, { action, reason }, { preserveScroll: true })}
                >
                    {label}
                </Button>
            ))}
        </div>
    );
}

/** A22 · Communications. */
export default function Comms(p: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [a, setA] = useState({ segment: 'any', subject: { en: '', es: '' }, body: { en: '', es: '' }, send_at: '' });
    const [s, setS] = useState({ ...p.settings, reason: '' });
    const pending = p.pendingBroadcasts.length + p.pendingEvents.length;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Communications', href: '/admin/comms' },
            ]}
        >
            <Head title="Communications" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Communications</h1>
                    <Badge variant="secondary">Screen A22</Badge>
                    <nav className="ml-auto flex gap-1 rounded-lg border p-1">
                        {(
                            [
                                ['review', `To review (${pending})`],
                                ['messages', 'Announcements & messages'],
                                ['events', 'Events'],
                                ['settings', 'Settings'],
                            ] as const
                        ).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/admin/comms?tab=${key}`}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    p.tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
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
                <InputError message={errors.reason} />

                {p.tab === 'review' && (
                    <>
                        <p className="text-muted-foreground max-w-3xl text-sm">
                            Leader messages with flagged wording, and a leader&apos;s first event (or flagged events), wait here. Approve if they talk
                            about products, events, and learning, with no income, lifestyle, or health claims.
                        </p>
                        {pending === 0 && <p className="text-muted-foreground text-sm">Nothing to review.</p>}
                        {p.pendingBroadcasts.map((m) => (
                            <Card key={`b${m.id}`}>
                                <CardHeader>
                                    <CardDescription>
                                        Team message from {m.from} · to {m.scope === 'directs' ? 'personal enrollees' : 'their team'} ({m.segment})
                                    </CardDescription>
                                    <CardTitle className="text-base">{m.subject.en || m.subject.es}</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-3">
                                    <p className="text-sm whitespace-pre-line">{m.body.en || m.body.es}</p>
                                    <Flags flags={m.flags} />
                                    <Decide
                                        url={`/admin/comms/broadcasts/${m.id}/decide`}
                                        actions={[
                                            ['approve', 'Approve and send', 'default'],
                                            ['reject', 'Don’t send', 'outline'],
                                        ]}
                                    />
                                </CardContent>
                            </Card>
                        ))}
                        {p.pendingEvents.map((e) => (
                            <Card key={`e${e.id}`}>
                                <CardHeader>
                                    <CardDescription>
                                        Event by {e.host} · {formatDateTime(e.startsAt)} · {e.kind === 'online' ? 'online' : 'in person'}{' '}
                                        {e.firstTime && '· first event'}
                                    </CardDescription>
                                    <CardTitle className="text-base">{e.title}</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-3">
                                    <p className="text-sm whitespace-pre-line">{e.description}</p>
                                    <Flags flags={e.flags} />
                                    <Decide
                                        url={`/admin/comms/events/${e.id}/decide`}
                                        actions={[
                                            ['approve', 'Approve', 'default'],
                                            ['reject', 'Reject', 'outline'],
                                        ]}
                                    />
                                </CardContent>
                            </Card>
                        ))}
                    </>
                )}

                {p.tab === 'messages' && (
                    <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">New announcement</CardTitle>
                                <CardDescription>
                                    To all members: {p.audience.any} · active {p.audience.active} · joined in 30 days {p.audience.new}. Members read
                                    it in their language.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <select
                                    aria-label="Who"
                                    className="w-fit rounded-md border px-3 py-2 text-sm"
                                    value={a.segment}
                                    onChange={(e) => setA({ ...a, segment: e.target.value })}
                                >
                                    <option value="any">All members</option>
                                    <option value="active">Active members</option>
                                    <option value="new">Joined in the last 30 days</option>
                                </select>
                                {(['en', 'es'] as const).map((l) => (
                                    <div key={l} className="grid gap-2 rounded-lg border p-3">
                                        <span className="text-xs font-semibold uppercase">{l === 'en' ? 'English' : 'Español'}</span>
                                        <Input
                                            aria-label={`Subject ${l}`}
                                            placeholder="Subject"
                                            value={a.subject[l]}
                                            onChange={(e) => setA({ ...a, subject: { ...a.subject, [l]: e.target.value } })}
                                        />
                                        <textarea
                                            aria-label={`Message ${l}`}
                                            className="rounded-md border px-3 py-2 text-sm"
                                            rows={4}
                                            placeholder="Message"
                                            value={a.body[l]}
                                            onChange={(e) => setA({ ...a, body: { ...a.body, [l]: e.target.value } })}
                                        />
                                    </div>
                                ))}
                                <label className="grid gap-1 text-sm font-medium">
                                    Send later (optional, your time)
                                    <input
                                        type="datetime-local"
                                        className="w-fit rounded-md border px-3 py-2"
                                        value={a.send_at}
                                        onChange={(e) => setA({ ...a, send_at: e.target.value })}
                                    />
                                </label>
                                <InputError message={errors.announce} />
                                <Button
                                    className="w-fit"
                                    onClick={() =>
                                        router.post('/admin/comms/announcements', {
                                            ...a,
                                            send_at: a.send_at ? new Date(a.send_at).toISOString() : null,
                                        })
                                    }
                                >
                                    {a.send_at ? 'Schedule' : 'Send now'}
                                </Button>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Recent messages</CardTitle>
                                <CardDescription>Announcements and leader messages. Removing one takes it out of every inbox.</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {p.messages.length === 0 && <p className="text-muted-foreground text-sm">Nothing yet.</p>}
                                {p.messages.map((m) => (
                                    <div key={m.id} className="grid gap-2 rounded-lg border p-3 text-sm">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">{m.subject.en || m.subject.es}</span>
                                            <Badge
                                                className={
                                                    m.status === 'sent' ? 'bg-emerald-700' : m.status === 'scheduled' ? 'bg-sky-700' : 'bg-slate-600'
                                                }
                                            >
                                                {readable(m.status)}
                                            </Badge>
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            {m.from} ·{' '}
                                            {m.status === 'scheduled' && m.sendAt
                                                ? `sends ${formatDateTime(m.sendAt)}`
                                                : m.sentAt
                                                  ? formatDateTime(m.sentAt)
                                                  : ''}{' '}
                                            · {m.read} of {m.recipients} read
                                        </p>
                                        {m.status === 'sent' && (
                                            <Decide
                                                url={`/admin/comms/broadcasts/${m.id}/decide`}
                                                actions={[['remove', 'Remove from inboxes', 'destructive']]}
                                            />
                                        )}
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {p.tab === 'events' && (
                    <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">New CNG event</CardTitle>
                                <CardDescription>Visible to all members and published straight away.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <EventForm action="/admin/comms/events" translate={false} />
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Events</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                {p.events.length === 0 && <p className="text-muted-foreground text-sm">No events.</p>}
                                {p.events.map((e) => (
                                    <div key={e.id} className="grid gap-2 rounded-lg border p-3 text-sm">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">{e.title}</span>
                                            <Badge variant="outline">{readable(e.status)}</Badge>
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            {e.host} · {formatDateTime(e.startsAt)} · {e.going} going · {e.attended} attended
                                        </p>
                                        {e.status === 'published' && (
                                            <Decide
                                                url={`/admin/comms/events/${e.id}/decide`}
                                                actions={[['cancel', 'Cancel event', 'destructive']]}
                                            />
                                        )}
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {p.tab === 'settings' && (
                    <Card className="max-w-xl">
                        <CardHeader>
                            <CardTitle className="text-base">Who can message and host</CardTitle>
                            <CardDescription>TO BE CONFIRMED by CNG. Every change is audited.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <label className="grid gap-1 text-sm font-medium">
                                Personal enrollees needed to message the team or host events
                                <Input
                                    inputMode="numeric"
                                    value={String(s.min_directs)}
                                    onChange={(e) => setS({ ...s, min_directs: Number(e.target.value.replace(/\D/g, '')) || 0 })}
                                />
                            </label>
                            <label className="grid gap-1 text-sm font-medium">
                                Team messages per leader per week
                                <Input
                                    inputMode="numeric"
                                    value={String(s.weekly_limit)}
                                    onChange={(e) => setS({ ...s, weekly_limit: Number(e.target.value.replace(/\D/g, '')) || 1 })}
                                />
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={s.leader_in_person}
                                    onChange={(e) => setS({ ...s, leader_in_person: e.target.checked })}
                                />{' '}
                                Leaders may host in-person events
                            </label>
                            <Input
                                aria-label="Reason"
                                placeholder="Reason (kept in the audit log)"
                                value={s.reason}
                                onChange={(e) => setS({ ...s, reason: e.target.value })}
                            />
                            <Button
                                className="w-fit"
                                variant="outline"
                                disabled={s.reason.trim().length < 5}
                                onClick={() => router.put('/admin/comms/settings', s, { preserveScroll: true })}
                            >
                                Save settings
                            </Button>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
