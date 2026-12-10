import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CircleCheck, MessageSquareText, Moon, UserPlus } from 'lucide-react';
import { useState } from 'react';

interface Person {
    id: number;
    name: string;
    level: number;
    reason: string;
    detail: string;
    notedAt: string | null;
}

interface Props {
    groups: { autoship_failed: Person[]; near_dormant: Person[]; dormant: Person[]; new_joins: Person[]; stalled_joins: number };
    templates: Record<string, string>;
    maxExtra: number;
}

const sections = [
    {
        key: 'autoship_failed',
        title: 'Auto-ship payment declined',
        hint: 'Their card was declined. A quick note often gets the card updated before the retries run out.',
        icon: AlertTriangle,
        tone: 'text-red-700',
    },
    {
        key: 'near_dormant',
        title: 'About to go dormant',
        hint: 'No Books purchase yet and their cycle resets within 5 days.',
        icon: CalendarClock,
        tone: 'text-amber-700',
    },
    { key: 'dormant', title: 'Dormant, can still restart', hint: 'Their place is kept until the restart date.', icon: Moon, tone: 'text-slate-700' },
    {
        key: 'new_joins',
        title: 'New in the last 7 days',
        hint: 'Say welcome and help with their first steps.',
        icon: UserPlus,
        tone: 'text-emerald-700',
    },
] as const;

function NoteForm({
    person,
    templates,
    maxExtra,
    onDone,
}: {
    person: Person;
    templates: Record<string, string>;
    maxExtra: number;
    onDone: () => void;
}) {
    const first = person.name.split(' ')[0];
    const form = useForm({ reason: person.reason in templates ? person.reason : 'welcome', extra: '' });
    const preview = (templates[form.data.reason] ?? '').replaceAll('{first}', first);

    return (
        <form
            className="mt-3 grid gap-2 rounded-md border bg-white p-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/team/${person.id}/note`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <label className="text-xs font-medium" htmlFor={`reason-${person.id}`}>
                {__('Message')}
            </label>
            <select
                id={`reason-${person.id}`}
                className="border-input min-h-11 rounded-md border bg-transparent px-3 text-sm"
                value={form.data.reason}
                onChange={(e) => form.setData('reason', e.target.value)}
            >
                {Object.keys(templates).map((k) => (
                    <option key={k} value={k}>
                        {{ autoship_failed: __('Card declined'), near_dormant: __('Cycle ending'), dormant: __('Restart'), welcome: __('Welcome') }[
                            k
                        ] ?? k}
                    </option>
                ))}
            </select>
            <p className="bg-muted rounded-md p-2 text-sm">{preview}</p>
            <label className="text-xs font-medium" htmlFor={`extra-${person.id}`}>
                {__('Add a line of your own (optional)')}
            </label>
            <textarea
                id={`extra-${person.id}`}
                className="border-input min-h-20 rounded-md border bg-transparent p-2 text-sm"
                maxLength={maxExtra}
                value={form.data.extra}
                onChange={(e) => form.setData('extra', e.target.value)}
            />
            <p className="text-muted-foreground text-xs">
                {__(
                    "It arrives as an alert in their back office. Your phone number and email are not shared, and neither are theirs. Please don't mention money amounts or income.",
                )}
            </p>
            <InputError message={(form.errors as Record<string, string>).note ?? form.errors.extra} />
            <div className="flex gap-2">
                <Button type="submit" className="min-h-11 bg-[#0F7B6C] hover:bg-[#0c6a5d]" disabled={form.processing}>
                    {__('Send note')}
                </Button>
                <Button type="button" variant="ghost" className="min-h-11" onClick={onDone}>
                    {__('Cancel')}
                </Button>
            </div>
        </form>
    );
}

/** D16 · Team follow-ups. */
export default function TeamFollowUps({ groups, templates, maxExtra }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [open, setOpen] = useState<string | null>(null);
    const total = groups.autoship_failed.length + groups.near_dormant.length + groups.dormant.length;

    return (
        <AppLayout breadcrumbs={[{ title: __('Team follow-ups'), href: '/team/follow-ups' }]}>
            <Head title={__('Team follow-ups')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Team follow-ups')}</h1>
                    <p className="text-muted-foreground text-sm">
                        {total === 0
                            ? __('Nobody in your team needs a nudge right now.')
                            : total === 1
                              ? __('1 person needs a nudge.')
                              : __(':total people need a nudge.', { total })}{' '}
                        {__('Covers your five levels.')}
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900" role="status">
                        {flash.status}
                    </p>
                )}

                {sections.map(({ key, title, hint, icon: Icon, tone }) => {
                    const people = groups[key];

                    return (
                        <Card key={key}>
                            <CardHeader className="pb-2">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Icon className={cn('size-4', tone)} aria-hidden /> {__(title)}
                                    <Badge variant="outline">{people.length}</Badge>
                                </CardTitle>
                                <CardDescription>{__(hint)}</CardDescription>
                            </CardHeader>
                            <CardContent>
                                {people.length === 0 ? (
                                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                                        <CircleCheck className="size-4 text-emerald-600" aria-hidden /> {__('Nobody right now.')}
                                    </p>
                                ) : (
                                    <ul className="divide-y">
                                        {people.map((p) => (
                                            <li key={p.id} className="py-3">
                                                <div className="flex flex-wrap items-center gap-3">
                                                    <div className="min-w-0 flex-1">
                                                        <p className="font-medium">
                                                            {p.name}{' '}
                                                            <span className="text-muted-foreground text-sm font-normal">
                                                                #{p.id} {__('· level')} {p.level}
                                                            </span>
                                                        </p>
                                                        <p className="text-muted-foreground text-sm">{p.detail}</p>
                                                        {p.notedAt && (
                                                            <p className="text-xs text-emerald-700">
                                                                {__('You sent a note')} {formatDateTime(p.notedAt)}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <Button
                                                        variant="outline"
                                                        className="min-h-11"
                                                        aria-expanded={open === `${key}-${p.id}`}
                                                        onClick={() => setOpen(open === `${key}-${p.id}` ? null : `${key}-${p.id}`)}
                                                    >
                                                        <MessageSquareText className="size-4" aria-hidden /> {__('Send a note')}
                                                    </Button>
                                                </div>
                                                {open === `${key}-${p.id}` && (
                                                    <NoteForm person={p} templates={templates} maxExtra={maxExtra} onDone={() => setOpen(null)} />
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>
                    );
                })}

                {groups.stalled_joins > 0 && (
                    <Card>
                        <CardContent className="py-4 text-sm">
                            <strong>{groups.stalled_joins}</strong> {groups.stalled_joins === 1 ? 'person' : 'people'}{' '}
                            {__(
                                'started joining with your link but did not finish. We emailed them a link to carry on. If you know who it is, check in with them yourself.',
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
