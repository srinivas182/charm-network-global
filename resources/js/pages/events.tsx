import { DateTile, type EventRow, when } from '@/components/cng/event-bits';
import EventForm from '@/components/cng/event-form';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __, useLocaleTag } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, MapPin, PlayCircle, Users, Video } from 'lucide-react';
import { useState } from 'react';

function EventCard({ e }: { e: EventRow }) {
    const locale = useLocaleTag();

    return (
        <Link href={`/events/${e.id}`} className="group">
            <Card className="group-hover:border-primary h-full transition">
                <CardContent className="flex gap-4 pt-6">
                    <DateTile iso={e.startsAt} />
                    <div className="grid min-w-0 gap-1">
                        <p className="font-semibold">{e.title}</p>
                        <p className="text-muted-foreground text-sm">{when(e.startsAt, locale)}</p>
                        <p className="text-muted-foreground flex flex-wrap items-center gap-3 text-xs">
                            <span className="flex items-center gap-1">
                                {e.kind === 'online' ? <Video className="size-3.5" aria-hidden /> : <MapPin className="size-3.5" aria-hidden />}
                                {e.kind === 'online' ? __('Online') : __('In person')}
                            </span>
                            <span>{e.company ? __('By CNG') : __('Hosted by :name', { name: e.host })}</span>
                            {e.count !== undefined && (
                                <span className="flex items-center gap-1">
                                    <Users className="size-3.5" aria-hidden /> {e.count}
                                    {e.capacity ? `/${e.capacity}` : ''}
                                </span>
                            )}
                        </p>
                        <div className="flex flex-wrap gap-1">
                            {e.going && (
                                <Badge className="bg-emerald-700">
                                    <CheckCircle2 className="size-3" /> {e.attended ? __('Attended') : __('Going')}
                                </Badge>
                            )}
                            {e.hasReplay && (
                                <Badge variant="outline">
                                    <PlayCircle className="size-3" /> {__('Replay')}
                                </Badge>
                            )}
                            <Badge variant="outline" lang={e.language}>
                                {e.language === 'es' ? 'Español' : 'English'}
                            </Badge>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </Link>
    );
}

/** D22 · Events. */
export default function Events({
    upcoming,
    past,
    hosting,
    canHost,
    inPerson,
}: {
    upcoming: EventRow[];
    past: EventRow[];
    hosting: EventRow[];
    canHost: boolean;
    inPerson: boolean;
}) {
    const { flash, locale: language } = usePage<SharedData>().props;
    const [host, setHost] = useState(false);
    const locale = useLocaleTag();
    // Test observation 27 Dec: Spanish events showed while English was chosen. The list follows the chosen
    // language by default; "All languages" shows the rest, each card labeled with its language.
    const [allLanguages, setAllLanguages] = useState(false);
    const mine = (list: EventRow[]) => (allLanguages ? list : list.filter((e) => e.language === language));
    const shownUpcoming = mine(upcoming);
    const shownPast = mine(past);
    const hidden = upcoming.length + past.length - shownUpcoming.length - shownPast.length;

    return (
        <AppLayout breadcrumbs={[{ title: __('Events'), href: '/events' }]}>
            <Head title={__('Events')} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Events')}</h1>
                    <span className="text-muted-foreground text-sm">{__('Trainings, launches, and get-togethers from CNG and your leaders.')}</span>
                    {canHost && (
                        <button
                            type="button"
                            onClick={() => setHost(!host)}
                            className="bg-primary text-primary-foreground ml-auto rounded-md px-3 py-2 text-sm font-medium"
                        >
                            {host ? __('Close') : __('Host an event')}
                        </button>
                    )}
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {host && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Host an event for your team')}</CardTitle>
                            <CardDescription>
                                {__('Your team (5 levels) can see it. Your first event is checked by CNG before it appears.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <EventForm action="/events" inPerson={inPerson} />
                        </CardContent>
                    </Card>
                )}

                <div className="flex flex-wrap items-center gap-2 text-sm" role="group" aria-label={__('Event language')}>
                    {[false, true].map((all) => (
                        <button
                            key={String(all)}
                            type="button"
                            aria-pressed={allLanguages === all}
                            onClick={() => setAllLanguages(all)}
                            className={cn(
                                'rounded-full border px-3 py-1',
                                allLanguages === all ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted',
                            )}
                        >
                            {all ? __('All languages') : __('In my language')}
                        </button>
                    ))}
                    {!allLanguages && hidden > 0 && (
                        <span className="text-muted-foreground">{__(':count more in another language', { count: hidden })}</span>
                    )}
                </div>

                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{__('Coming up')}</h2>
                    {shownUpcoming.length === 0 ? (
                        <p className="text-muted-foreground flex items-center gap-2 text-sm">
                            <CalendarDays className="size-4" aria-hidden /> {__('No events planned yet.')}
                        </p>
                    ) : (
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {shownUpcoming.map((e) => (
                                <EventCard key={e.id} e={e} />
                            ))}
                        </div>
                    )}
                </section>

                {hosting.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">{__('Events you host')}</h2>
                        <ul className="grid gap-2">
                            {hosting.map((e) => (
                                <li key={e.id}>
                                    <Link
                                        href={`/events/${e.id}`}
                                        className="hover:bg-muted/50 flex flex-wrap items-center gap-3 rounded-lg border p-3 text-sm"
                                    >
                                        <span className="font-medium">{e.title}</span>
                                        <span className="text-muted-foreground">{when(e.startsAt, locale)}</span>
                                        <Badge
                                            className={cn(
                                                'ml-auto',
                                                e.status === 'published'
                                                    ? 'bg-emerald-700'
                                                    : e.status === 'pending_review'
                                                      ? 'bg-amber-600'
                                                      : 'bg-slate-600',
                                            )}
                                        >
                                            {e.status === 'pending_review'
                                                ? __('Waiting for CNG')
                                                : e.status === 'published'
                                                  ? __('Live')
                                                  : e.status === 'rejected'
                                                    ? __('Not approved')
                                                    : __('Canceled')}
                                        </Badge>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {shownPast.length > 0 && (
                    <section className="grid gap-3">
                        <h2 className="text-lg font-semibold">{__('Past events')}</h2>
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {shownPast.map((e) => (
                                <EventCard key={e.id} e={e} />
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
