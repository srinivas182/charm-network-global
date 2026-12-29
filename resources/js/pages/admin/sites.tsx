import Pager, { type Paginated } from '@/components/cng/pager';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ExternalLink } from 'lucide-react';
import { useState } from 'react';

interface Row {
    id: number;
    memberId: number;
    name: string;
    status: string;
    flags: number;
    firstTime: boolean;
    submittedAt: string | null;
    publishedAt: string | null;
    reviewedAt: string | null;
    savedAt: string | null;
    reviewNote: string | null;
    link: string;
    live: boolean;
    blockedAt: string | null;
    blocked: string[];
}

const LABELS: Record<string, string> = {
    recent: 'Recently published',
    blocked: 'Blocked at publish',
    in_review: 'Waiting for review',
    published: 'Live',
    changes_requested: 'Changes requested',
    unpublished: 'Offline',
    draft: 'Draft',
    all: 'All',
};

/** The date that matters for each state, with what happened then. */
function when(s: Row, tab: string): string {
    if (tab === 'blocked' && s.blockedAt) return `Blocked ${formatDateTime(s.blockedAt)}`;
    if (s.status === 'in_review' && s.submittedAt) return `Sent ${formatDateTime(s.submittedAt)}`;
    if (s.status === 'published' && s.publishedAt) return `Live since ${formatDateTime(s.publishedAt)}`;
    if (s.status === 'changes_requested' && s.reviewedAt) return `Changes asked ${formatDateTime(s.reviewedAt)}`;
    if (s.status === 'unpublished' && s.reviewedAt) return `Offline since ${formatDateTime(s.reviewedAt)}`;
    if (s.savedAt) return `Draft saved ${formatDateTime(s.savedAt)}`;
    return '—';
}

/** A19 · Member websites. */
export default function Sites({
    status,
    counts,
    sites,
    reviewFirstSite,
    banners,
    messages,
    slots,
}: {
    status: string;
    counts: Record<string, number>;
    sites: Paginated<Row>;
    reviewFirstSite: boolean;
    banners: Banner[];
    messages: Message[];
    slots: Record<string, string>;
}) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [reason, setReason] = useState('');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Member websites', href: '/admin/sites' },
            ]}
        >
            <Head title="Member websites" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Member websites</h1>
                    <Badge variant="secondary">Screen A19</Badge>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Members publish straight away. Income, lifestyle, or health claims and guarantees are blocked at publish, and the member is told
                    what to change. Check what went live recently and take a site offline if needed; a site you take offline is reviewed before it
                    goes live again. Every decision needs a reason and the member is told.
                </p>
                <div className="bg-card flex flex-wrap items-end gap-3 rounded-xl border p-4 text-sm">
                    <div className="mr-auto">
                        <p className="font-medium">Review a member&apos;s first website before it goes live</p>
                        <p className="text-muted-foreground text-xs">
                            {reviewFirstSite
                                ? 'On: first websites wait here for review.'
                                : 'Off: first websites publish straight away (recommended).'}
                        </p>
                    </div>
                    <div className="grid gap-1">
                        <Input
                            aria-label="Reason for the change"
                            placeholder="Reason (kept in the audit log)"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            className="w-64"
                        />
                        <InputError message={errors.reason} />
                    </div>
                    <Button
                        variant="outline"
                        disabled={reason.trim().length < 5}
                        onClick={() =>
                            router.post(
                                '/admin/sites/settings',
                                { review_first_site: !reviewFirstSite, reason },
                                { preserveScroll: true, onSuccess: () => setReason('') },
                            )
                        }
                    >
                        {reviewFirstSite ? 'Turn off' : 'Turn on'}
                    </Button>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <Card>
                    <CardHeader className="flex-row flex-wrap items-center gap-2 space-y-0">
                        <CardTitle className="mr-auto text-base">Websites</CardTitle>
                        {['recent', 'blocked', 'in_review', 'published', 'unpublished', 'all'].map((s) => (
                            <Button
                                key={s}
                                size="sm"
                                variant={status === s ? 'default' : 'outline'}
                                aria-pressed={status === s}
                                onClick={() => router.get('/admin/sites', { status: s })}
                            >
                                {LABELS[s]} ({counts[s] ?? 0})
                            </Button>
                        ))}
                    </CardHeader>
                    <CardContent className="p-0">
                        {sites.data.length === 0 ? (
                            <p className="text-muted-foreground p-6 text-sm">Nothing here.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[760px] text-sm">
                                    <thead className="text-muted-foreground border-y text-left text-xs">
                                        <tr>
                                            <th className="px-4 py-2 font-medium">Member</th>
                                            <th className="px-4 py-2 font-medium">{status === 'blocked' ? 'What the checker blocked' : 'Notes'}</th>
                                            <th className="px-4 py-2 font-medium">When</th>
                                            <th className="px-4 py-2 font-medium">Website</th>
                                            <th className="px-4 py-2 text-right font-medium">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sites.data.map((s) => (
                                            <tr key={s.id} className="border-b last:border-0">
                                                <td className="px-4 py-3">
                                                    <Link
                                                        href={`/admin/sites/${s.id}?from=${status}`}
                                                        className="font-medium underline-offset-4 hover:underline"
                                                    >
                                                        {s.name} #{s.memberId}
                                                    </Link>{' '}
                                                    <Badge variant="outline">{LABELS[s.status] ?? s.status}</Badge>
                                                </td>
                                                <td className="max-w-xs px-4 py-3">
                                                    {status === 'blocked' &&
                                                        s.blocked.map((b) => (
                                                            <span key={b} className="block text-xs text-amber-800">
                                                                {b}
                                                            </span>
                                                        ))}
                                                    {s.status === 'in_review' && s.firstTime && <span className="mr-2">First website</span>}
                                                    {status !== 'blocked' && s.flags > 0 && (
                                                        <span className="inline-flex items-center gap-1 text-amber-800">
                                                            <AlertTriangle className="size-4" aria-hidden /> {s.flags} flagged phrase
                                                            {s.flags > 1 ? 's' : ''}
                                                        </span>
                                                    )}
                                                    {/* What was asked for, without opening the site (test observation). */}
                                                    {(s.status === 'changes_requested' || s.status === 'unpublished') && s.reviewNote && (
                                                        <span className="text-muted-foreground mt-1 block text-xs">Note sent: “{s.reviewNote}”</span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">{when(s, status)}</td>
                                                <td className="px-4 py-3">
                                                    <a
                                                        href={s.link}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 underline underline-offset-4"
                                                    >
                                                        {s.live ? 'Open' : 'Preview'} <ExternalLink className="size-3.5" aria-hidden />
                                                    </a>
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <Button asChild size="sm" variant={s.status === 'in_review' ? 'default' : 'outline'}>
                                                        <Link href={`/admin/sites/${s.id}?from=${status}`}>
                                                            {s.status === 'in_review' ? 'Review' : s.live ? 'View or take offline' : 'View'}
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <div className="p-3">
                            <Pager page={sites} />
                        </div>
                    </CardContent>
                </Card>

                <MessageLibrary messages={messages} slots={slots} errors={errors} />
                <BannerLibrary banners={banners} errors={errors} />
            </div>
        </AppLayout>
    );
}

interface Banner {
    id: number;
    title: { en: string; es: string };
    text: { en: string; es: string };
    tone: string;
    cta: string | null;
    active: boolean;
    startsOn: string | null;
    endsOn: string | null;
    showing: boolean;
}

const TONES: Record<string, string> = { accent: 'Website color', dark: 'Dark', light: 'Light', celebrate: 'Celebration' };
const BUTTONS: Record<string, string> = {
    books: 'Get the Books Package',
    shop: 'Shop the collection',
    join: 'Join my team',
    contact: 'Ask me a question',
};

/** Sprint 25g · Banners and messages members can place on their website (they cannot reword them). */
function BannerLibrary({ banners, errors }: { banners: Banner[]; errors: Record<string, string> }) {
    const [editing, setEditing] = useState<number | 'new' | null>(null);

    return (
        <Card>
            <CardHeader className="flex-row flex-wrap items-center gap-2 space-y-0">
                <div className="mr-auto">
                    <CardTitle className="text-base">Banners &amp; messages</CardTitle>
                    <p className="text-muted-foreground text-sm">
                        Pre-approved banners members can add to their website and move anywhere. Members cannot change the wording. Wording is checked
                        for income and health claims when you save. A banner outside its dates or switched off disappears from every site.
                    </p>
                </div>
                <Button size="sm" onClick={() => setEditing('new')}>
                    New banner
                </Button>
            </CardHeader>
            <CardContent className="grid gap-3">
                <InputError message={errors.banner} />
                {editing === 'new' && <BannerForm onClose={() => setEditing(null)} errors={errors} />}
                {banners.map((b) =>
                    editing === b.id ? (
                        <BannerForm key={b.id} banner={b} onClose={() => setEditing(null)} errors={errors} />
                    ) : (
                        <div key={b.id} className="flex flex-wrap items-start gap-3 rounded-lg border p-3">
                            <div className="min-w-0 flex-1">
                                <p className="font-semibold">{b.title.en}</p>
                                <p className="text-muted-foreground text-sm">{b.text.en}</p>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    {TONES[b.tone] ?? b.tone} · {b.cta ? BUTTONS[b.cta] : 'No button'}
                                    {(b.startsOn || b.endsOn) && ` · ${b.startsOn ?? '…'} to ${b.endsOn ?? '…'}`}
                                    {!b.title.es && ' · no Spanish yet (English is shown)'}
                                </p>
                            </div>
                            <Badge variant={b.showing ? 'default' : 'secondary'}>
                                {b.showing ? 'Showing' : b.active ? 'Outside its dates' : 'Off'}
                            </Badge>
                            <Button size="sm" variant="outline" onClick={() => setEditing(b.id)}>
                                Edit
                            </Button>
                        </div>
                    ),
                )}
            </CardContent>
        </Card>
    );
}

function BannerForm({ banner, onClose, errors }: { banner?: Banner; onClose: () => void; errors: Record<string, string> }) {
    const [form, setForm] = useState({
        title_en: banner?.title.en ?? '',
        title_es: banner?.title.es ?? '',
        text_en: banner?.text.en ?? '',
        text_es: banner?.text.es ?? '',
        tone: banner?.tone ?? 'accent',
        cta: banner?.cta ?? '',
        active: banner?.active ?? true,
        starts_on: banner?.startsOn ?? '',
        ends_on: banner?.endsOn ?? '',
        reason: '',
    });
    const field = (key: keyof typeof form, label: string, max: number) => (
        <label className="grid gap-1 text-sm">
            {label}
            <Input value={String(form[key])} maxLength={max} onChange={(e) => setForm({ ...form, [key]: e.target.value })} />
            <InputError message={errors[key]} />
        </label>
    );
    const save = () =>
        (banner ? router.put : router.post)(
            banner ? `/admin/sites/banners/${banner.id}` : '/admin/sites/banners',
            { ...form, cta: form.cta || null, starts_on: form.starts_on || null, ends_on: form.ends_on || null },
            { preserveScroll: true, onSuccess: onClose },
        );

    return (
        <div className="border-primary/40 grid gap-3 rounded-lg border p-3 md:grid-cols-2">
            {field('title_en', 'Title (English)', 60)}
            {field('title_es', 'Title (Spanish)', 60)}
            {field('text_en', 'Message (English)', 200)}
            {field('text_es', 'Message (Spanish)', 200)}
            <label className="grid gap-1 text-sm">
                Style
                <select className="rounded-md border px-3 py-2" value={form.tone} onChange={(e) => setForm({ ...form, tone: e.target.value })}>
                    {Object.entries(TONES).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="grid gap-1 text-sm">
                Button
                <select className="rounded-md border px-3 py-2" value={form.cta} onChange={(e) => setForm({ ...form, cta: e.target.value })}>
                    <option value="">No button</option>
                    {Object.entries(BUTTONS).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label className="grid gap-1 text-sm">
                Show from (optional)
                <Input type="date" value={form.starts_on} onChange={(e) => setForm({ ...form, starts_on: e.target.value })} />
            </label>
            <label className="grid gap-1 text-sm">
                Show until (optional)
                <Input type="date" value={form.ends_on} onChange={(e) => setForm({ ...form, ends_on: e.target.value })} />
                <InputError message={errors.ends_on} />
            </label>
            <label className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={form.active} onChange={(e) => setForm({ ...form, active: e.target.checked })} /> Available to members
            </label>
            {field('reason', 'Reason for the change', 300)}
            <div className="flex gap-2 md:col-span-2">
                <Button onClick={save} disabled={form.reason.trim().length < 5}>
                    Save
                </Button>
                <Button variant="ghost" onClick={onClose}>
                    Cancel
                </Button>
            </div>
        </div>
    );
}

interface Message {
    id: number;
    slot: string;
    language: 'en' | 'es';
    text: string;
    active: boolean;
}

/** Sprint 29b · Approved wording members choose from on their websites. */
function MessageLibrary({ messages, slots, errors }: { messages: Message[]; slots: Record<string, string>; errors: Record<string, string> }) {
    const [slot, setSlot] = useState(Object.keys(slots)[0] ?? 'hero.headline');
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const shown = messages.filter((m) => m.slot === slot);

    return (
        <Card>
            <CardHeader className="gap-2">
                <CardTitle className="text-base">Approved website messages</CardTitle>
                <p className="text-muted-foreground text-sm">
                    Members choose each piece of website text from these messages and publish straight away. Text a member writes themselves waits for
                    review here before it goes live. Use {'{first_name}'} for the member’s first name.
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    <select
                        className="rounded-md border px-3 py-2 text-sm"
                        value={slot}
                        onChange={(e) => setSlot(e.target.value)}
                        aria-label="Place on the website"
                    >
                        {Object.entries(slots).map(([k, label]) => (
                            <option key={k} value={k}>
                                {label} ({messages.filter((m) => m.slot === k && m.active).length})
                            </option>
                        ))}
                    </select>
                    <Button size="sm" variant="outline" onClick={() => setEditing('new')}>
                        Add a message
                    </Button>
                </div>
            </CardHeader>
            <CardContent className="grid gap-2 text-sm">
                {editing === 'new' && <MessageForm slot={slot} onClose={() => setEditing(null)} errors={errors} />}
                {shown.length === 0 && <p className="text-muted-foreground">No messages for this place yet.</p>}
                {shown.map((m) =>
                    editing === m.id ? (
                        <MessageForm key={m.id} slot={slot} message={m} onClose={() => setEditing(null)} errors={errors} />
                    ) : (
                        <div key={m.id} className="flex items-start gap-3 rounded-md border p-2">
                            <Badge variant="outline">{m.language.toUpperCase()}</Badge>
                            <p className={m.active ? 'flex-1' : 'text-muted-foreground flex-1 line-through'}>{m.text}</p>
                            <Button size="sm" variant="ghost" onClick={() => setEditing(m.id)}>
                                Edit
                            </Button>
                        </div>
                    ),
                )}
            </CardContent>
        </Card>
    );
}

function MessageForm({ slot, message, onClose, errors }: { slot: string; message?: Message; onClose: () => void; errors: Record<string, string> }) {
    const [language, setLanguage] = useState<'en' | 'es'>(message?.language ?? 'en');
    const [text, setText] = useState(message?.text ?? '');
    const [active, setActive] = useState(message?.active ?? true);
    const [reason, setReason] = useState('');
    const save = () => {
        const data = { slot, language, text, active, reason };
        const options = { preserveScroll: true, onSuccess: onClose };
        if (message) {
            router.put(`/admin/sites/messages/${message.id}`, data, options);
        } else {
            router.post('/admin/sites/messages', data, options);
        }
    };

    return (
        <div className="grid gap-2 rounded-md border p-3">
            <div className="flex flex-wrap gap-2">
                <select
                    className="rounded-md border px-3 py-2 text-sm"
                    value={language}
                    onChange={(e) => setLanguage(e.target.value as 'en' | 'es')}
                    aria-label="Language"
                >
                    <option value="en">English</option>
                    <option value="es">Spanish</option>
                </select>
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} /> Members can choose it
                </label>
            </div>
            <textarea
                className="rounded-md border px-3 py-2 text-sm"
                rows={3}
                value={text}
                onChange={(e) => setText(e.target.value)}
                aria-label="Message"
            />
            <InputError message={errors.text} />
            <Input value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Reason (kept in the audit log)" />
            <InputError message={errors.reason} />
            <div className="flex gap-2">
                <Button size="sm" onClick={save}>
                    Save
                </Button>
                <Button size="sm" variant="ghost" onClick={onClose}>
                    Cancel
                </Button>
            </div>
        </div>
    );
}
