import { DateTile, type EventRow, when } from '@/components/cng/event-bits';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { __, useLocaleTag } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { CalendarPlus, CheckCircle2, ExternalLink, KeyRound, MapPin, PlayCircle, Users, Video, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    event: EventRow & {
        description: string;
        address: string | null;
        meetingUrl: string | null;
        replay: string | null;
        checkinCode: string | null;
        note: string | null;
        count: number;
        checkinOpen: boolean;
    };
    going: boolean;
    attended: boolean;
    isHost: boolean;
    attendees: { id: number; name: string; attended: boolean }[];
}

/** D22 · One event. */
export default function EventPage({ event: e, going, attended, isHost, attendees }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const locale = useLocaleTag();
    const [code, setCode] = useState('');
    const [replay, setReplay] = useState(e.replay ?? '');
    const [reason, setReason] = useState('');
    const ended = new Date(e.startsAt).getTime() + e.minutes * 60000 < Date.now();
    const full = e.capacity !== null && e.count >= e.capacity && !going;

    return (
        <AppLayout
            breadcrumbs={[
                { title: __('Events'), href: '/events' },
                { title: e.title, href: `/events/${e.id}` },
            ]}
        >
            <Head title={e.title} />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex gap-4">
                    <DateTile iso={e.startsAt} />
                    <div className="grid gap-1">
                        <h1 className="text-3xl font-semibold tracking-tight">{e.title}</h1>
                        <p className="text-muted-foreground">
                            {when(e.startsAt, locale)} · {__(':minutes min', { minutes: e.minutes })} ·{' '}
                            {e.company ? __('By CNG') : __('Hosted by :name', { name: e.host })}
                        </p>
                        {e.status === 'cancelled' && <Badge className="w-fit bg-red-700">{__('Cancelled')}</Badge>}
                        {e.status === 'pending_review' && <Badge className="w-fit bg-amber-600">{__('Waiting for CNG')}</Badge>}
                    </div>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <InputError message={errors.event} />
                {isHost && e.note && e.status !== 'published' && (
                    <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                        {__('Note from CNG:')} {e.note}
                    </p>
                )}

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <Card>
                        <CardContent className="grid gap-4 pt-6">
                            <p className="leading-relaxed whitespace-pre-line">{e.description}</p>
                            <p className="flex items-center gap-2 text-sm">
                                {e.kind === 'online' ? <Video className="size-4" aria-hidden /> : <MapPin className="size-4" aria-hidden />}
                                {e.kind === 'online' ? (
                                    e.meetingUrl ? (
                                        <a
                                            href={e.meetingUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="text-primary font-medium underline underline-offset-4"
                                        >
                                            {__('Join the meeting')} <ExternalLink className="inline size-3.5" />
                                        </a>
                                    ) : (
                                        __('Online. The link appears here after you sign up.')
                                    )
                                ) : (
                                    e.address
                                )}
                            </p>
                            {e.replay && (
                                <a
                                    href={e.replay}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-primary flex items-center gap-2 text-sm font-medium underline underline-offset-4"
                                >
                                    <PlayCircle className="size-4" aria-hidden /> {__('Watch the replay')}
                                </a>
                            )}
                        </CardContent>
                    </Card>

                    <div className="grid content-start gap-4">
                        {e.status === 'published' && !ended && (
                            <Card>
                                <CardContent className="grid gap-3 pt-6">
                                    <p className="flex items-center gap-2 text-sm">
                                        <Users className="size-4" aria-hidden /> {__(':count going', { count: e.count })}
                                        {e.capacity ? ` · ${__(':left places left', { left: Math.max(0, e.capacity - e.count) })}` : ''}
                                    </p>
                                    {isHost ? null : going ? (
                                        <>
                                            <p className="flex items-center gap-2 font-medium text-emerald-700">
                                                <CheckCircle2 className="size-5" aria-hidden /> {__('You are going')}
                                            </p>
                                            <Button
                                                variant="outline"
                                                onClick={() => router.post(`/events/${e.id}/rsvp`, { going: false }, { preserveScroll: true })}
                                            >
                                                <XCircle className="size-4" /> {__('I can’t make it')}
                                            </Button>
                                        </>
                                    ) : (
                                        <Button
                                            disabled={full}
                                            onClick={() => router.post(`/events/${e.id}/rsvp`, { going: true }, { preserveScroll: true })}
                                        >
                                            {full ? __('Full') : __('Sign me up')}
                                        </Button>
                                    )}
                                    <Button variant="ghost" asChild>
                                        <a href={`/events/${e.id}/calendar.ics`}>
                                            <CalendarPlus className="size-4" /> {__('Add to my calendar')}
                                        </a>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                        {going && e.checkinOpen && !attended && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">{__('Check in')}</CardTitle>
                                    <CardDescription>{__('Enter the code the host shares at the event.')}</CardDescription>
                                </CardHeader>
                                <CardContent className="flex gap-2">
                                    <Input
                                        aria-label={__('Check-in code')}
                                        value={code}
                                        onChange={(x) => setCode(x.target.value.toUpperCase())}
                                        maxLength={6}
                                        className="font-mono uppercase"
                                    />
                                    <Button onClick={() => router.post(`/events/${e.id}/check-in`, { code }, { preserveScroll: true })}>
                                        {__('Check in')}
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                        {attended && (
                            <p className="flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                <CheckCircle2 className="size-4" aria-hidden /> {__('You attended this event.')}
                            </p>
                        )}
                    </div>
                </div>

                {isHost && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('For you as the host')}</CardTitle>
                            <CardDescription>{__('Who is coming and who checked in. Their contact details stay private.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {e.checkinCode && (
                                <p className="flex items-center gap-2 text-sm">
                                    <KeyRound className="size-4" aria-hidden /> {__('Check-in code to share at the event:')}{' '}
                                    <span className="bg-muted rounded px-2 py-1 font-mono text-base font-bold tracking-widest">{e.checkinCode}</span>
                                </p>
                            )}
                            {attendees.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{__('Nobody has signed up yet.')}</p>
                            ) : (
                                <ul className="grid gap-1 text-sm sm:grid-cols-2">
                                    {attendees.map((a) => (
                                        <li key={a.id} className="flex items-center gap-2">
                                            {a.attended ? (
                                                <CheckCircle2 className="size-4 text-emerald-700" aria-label={__('Attended')} />
                                            ) : (
                                                <span className="bg-muted size-4 rounded-full" />
                                            )}
                                            {a.name}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {e.status === 'published' && (
                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                    <Input
                                        aria-label={__('Replay link')}
                                        placeholder={__('Replay link (https://…)')}
                                        value={replay}
                                        onChange={(x) => setReplay(x.target.value)}
                                    />
                                    <Button
                                        variant="outline"
                                        onClick={() => router.put(`/events/${e.id}/replay`, { replay_url: replay }, { preserveScroll: true })}
                                    >
                                        {__('Save replay link')}
                                    </Button>
                                </div>
                            )}
                            {e.status !== 'cancelled' && !ended && (
                                <div className="grid gap-2 sm:grid-cols-[1fr_auto]">
                                    <Input
                                        aria-label={__('Reason for cancelling')}
                                        placeholder={__('Reason for cancelling (sent to people who signed up)')}
                                        value={reason}
                                        onChange={(x) => setReason(x.target.value)}
                                    />
                                    <Button
                                        variant="destructive"
                                        disabled={reason.trim().length < 5}
                                        onClick={() => router.post(`/events/${e.id}/cancel`, { reason })}
                                    >
                                        {__('Cancel event')}
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
