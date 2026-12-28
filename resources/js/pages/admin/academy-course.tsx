import LessonBody from '@/components/cng/lesson-body';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowDown, ArrowUp, Eye, Pencil, Plus, Trash2, X } from 'lucide-react';
import { useState } from 'react';

type T = { en: string; es: string };
interface Question {
    q: T;
    options: T[];
    answer: number;
}
interface LessonRow {
    id: number;
    title: T;
    body: T;
    video_url: string;
    minutes: number;
    quiz: Question[];
    done: number;
    avgScore: number | null;
}
interface Props {
    course: {
        id: number;
        slug: string;
        title: T;
        summary: T;
        path: string;
        status: string;
        required: boolean;
        flags: { field: string; phrase: string; label: string }[];
    };
    lessons: LessonRow[];
    paths: Record<string, string>;
}

const blank = (): Omit<LessonRow, 'id' | 'done' | 'avgScore'> => ({
    title: { en: '', es: '' },
    body: { en: '', es: '' },
    video_url: '',
    minutes: 5,
    quiz: [],
});

function Bilingual({ label, value, onChange, rows }: { label: string; value: T; onChange: (v: T) => void; rows?: number }) {
    return (
        <div className="grid gap-2 md:grid-cols-2">
            {(['en', 'es'] as const).map((lang) => (
                <label key={lang} className="grid gap-1 text-sm font-medium">
                    {label} · {lang === 'en' ? 'English' : 'Español'}
                    {rows ? (
                        <textarea
                            className="rounded-md border px-3 py-2 font-normal"
                            rows={rows}
                            value={value[lang]}
                            onChange={(e) => onChange({ ...value, [lang]: e.target.value })}
                        />
                    ) : (
                        <Input value={value[lang]} onChange={(e) => onChange({ ...value, [lang]: e.target.value })} />
                    )}
                </label>
            ))}
        </div>
    );
}

function LessonForm({
    courseId,
    lesson,
    onClose,
}: {
    courseId: number;
    lesson: (Omit<LessonRow, 'id' | 'done' | 'avgScore'> & { id?: number }) | null;
    onClose: () => void;
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [l, setL] = useState(lesson ?? blank());
    const [preview, setPreview] = useState<'en' | 'es' | null>(null);
    const setQ = (i: number, q: Question) => setL({ ...l, quiz: l.quiz.map((x, j) => (j === i ? q : x)) });
    const save = () =>
        lesson?.id
            ? router.put(`/admin/academy/${courseId}/lessons/${lesson.id}`, l as never, { preserveScroll: true, onSuccess: onClose })
            : router.post(`/admin/academy/${courseId}/lessons`, l as never, { preserveScroll: true, onSuccess: onClose });

    return (
        <Card className="border-primary">
            <CardHeader className="flex-row items-center space-y-0">
                <CardTitle className="mr-auto text-base">{lesson?.id ? 'Edit lesson' : 'New lesson'}</CardTitle>
                <Button size="sm" variant="ghost" onClick={onClose} aria-label="Close">
                    <X className="size-4" />
                </Button>
            </CardHeader>
            <CardContent className="grid gap-4">
                <Bilingual label="Title" value={l.title} onChange={(title) => setL({ ...l, title })} />
                <Bilingual label="Text" value={l.body} onChange={(body) => setL({ ...l, body })} rows={8} />
                <p className="text-muted-foreground text-xs">
                    Blank line = new paragraph · “## ” at the start of a line = heading · “- ” = bullet point.
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" onClick={() => setPreview(preview === 'en' ? null : 'en')}>
                        <Eye className="size-4" /> Preview English
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => setPreview(preview === 'es' ? null : 'es')}>
                        <Eye className="size-4" /> Preview Spanish
                    </Button>
                </div>
                {preview && (
                    <div className="bg-muted/30 rounded-lg border p-4">
                        <LessonBody text={l.body[preview]} />
                    </div>
                )}
                <div className="grid gap-3 md:grid-cols-[1fr_8rem]">
                    <label className="grid gap-1 text-sm font-medium">
                        Video (YouTube or Vimeo link, optional)
                        <Input
                            value={l.video_url}
                            onChange={(e) => setL({ ...l, video_url: e.target.value })}
                            placeholder="https://www.youtube.com/watch?v=…"
                        />
                    </label>
                    <label className="grid gap-1 text-sm font-medium">
                        Minutes
                        <Input
                            inputMode="numeric"
                            value={String(l.minutes)}
                            onChange={(e) => setL({ ...l, minutes: Number(e.target.value.replace(/\D/g, '')) || 1 })}
                        />
                    </label>
                </div>
                <div className="grid gap-3">
                    <div className="flex items-center">
                        <span className="mr-auto text-sm font-semibold">Questions ({l.quiz.length})</span>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={l.quiz.length >= 10}
                            onClick={() =>
                                setL({
                                    ...l,
                                    quiz: [
                                        ...l.quiz,
                                        {
                                            q: { en: '', es: '' },
                                            options: [
                                                { en: '', es: '' },
                                                { en: '', es: '' },
                                            ],
                                            answer: 0,
                                        },
                                    ],
                                })
                            }
                        >
                            <Plus className="size-4" /> Add question
                        </Button>
                    </div>
                    {l.quiz.map((q, i) => (
                        <div key={i} className="grid gap-2 rounded-lg border p-3">
                            <div className="flex items-center">
                                <span className="mr-auto text-sm font-medium">Question {i + 1}</span>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setL({ ...l, quiz: l.quiz.filter((_, j) => j !== i) })}
                                    aria-label={`Remove question ${i + 1}`}
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                            <Bilingual label="Question" value={q.q} onChange={(v) => setQ(i, { ...q, q: v })} />
                            {q.options.map((o, j) => (
                                <div key={j} className="flex items-start gap-2">
                                    <label className="mt-8 flex items-center gap-1 text-xs whitespace-nowrap">
                                        <input
                                            type="radio"
                                            name={`answer-${i}`}
                                            checked={q.answer === j}
                                            onChange={() => setQ(i, { ...q, answer: j })}
                                        />{' '}
                                        correct
                                    </label>
                                    <div className="flex-1">
                                        <Bilingual
                                            label={`Answer ${j + 1}`}
                                            value={o}
                                            onChange={(v) => setQ(i, { ...q, options: q.options.map((x, k) => (k === j ? v : x)) })}
                                        />
                                    </div>
                                </div>
                            ))}
                            {q.options.length < 5 && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="w-fit"
                                    onClick={() => setQ(i, { ...q, options: [...q.options, { en: '', es: '' }] })}
                                >
                                    <Plus className="size-4" /> Add an answer
                                </Button>
                            )}
                        </div>
                    ))}
                </div>
                <InputError message={errors.lesson} />
                <Button className="w-fit" onClick={save}>
                    Save lesson
                </Button>
            </CardContent>
        </Card>
    );
}

/** A20 · Edit one course. */
export default function AdminAcademyCourse({ course, lessons, paths }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [details, setDetails] = useState({ title: course.title, summary: course.summary, path: course.path, required: course.required });
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [reason, setReason] = useState('');
    const published = course.status === 'published';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Academy', href: '/admin/academy' },
                { title: course.title.en, href: `/admin/academy/${course.id}` },
            ]}
        >
            <Head title={`Academy · ${course.title.en}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{course.title.en}</h1>
                    <Badge className={published ? 'bg-emerald-700' : 'bg-slate-600'}>{readable(course.status)}</Badge>
                    {published && (
                        <a href={`/academy/${course.slug}`} target="_blank" rel="noreferrer" className="ml-auto text-sm underline underline-offset-4">
                            View as a member
                        </a>
                    )}
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {course.flags.length > 0 && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
                        <p className="flex items-center gap-2 font-medium">
                            <AlertTriangle className="size-4" aria-hidden /> Flagged wording. Check it is a rule or an example, not a claim.
                        </p>
                        <ul className="mt-1 list-disc pl-5">
                            {course.flags.map((f, i) => (
                                <li key={i}>
                                    “{f.phrase}” · {f.label} ({f.field})
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid content-start gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Course details</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <Bilingual label="Title" value={details.title} onChange={(title) => setDetails({ ...details, title })} />
                                <Bilingual
                                    label="Summary"
                                    value={details.summary}
                                    onChange={(summary) => setDetails({ ...details, summary })}
                                    rows={2}
                                />
                                <div className="flex flex-wrap items-center gap-4">
                                    <select
                                        aria-label="Path"
                                        className="rounded-md border px-3 py-2 text-sm"
                                        value={details.path}
                                        onChange={(e) => setDetails({ ...details, path: e.target.value })}
                                    >
                                        {Object.entries(paths).map(([k, l]) => (
                                            <option key={k} value={k}>
                                                {l}
                                            </option>
                                        ))}
                                    </select>
                                    <label className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={details.required}
                                            onChange={(e) => setDetails({ ...details, required: e.target.checked })}
                                        />
                                        Required before publishing a website (when that setting is on)
                                    </label>
                                </div>
                                <InputError message={errors.title} />
                                <Button
                                    className="w-fit"
                                    variant="outline"
                                    onClick={() => router.put(`/admin/academy/${course.id}`, details as never, { preserveScroll: true })}
                                >
                                    Save details
                                </Button>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="flex-row items-center space-y-0">
                                <CardTitle className="mr-auto text-base">Lessons</CardTitle>
                                <Button size="sm" onClick={() => setEditing('new')}>
                                    <Plus className="size-4" /> Add lesson
                                </Button>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                {editing === 'new' && <LessonForm courseId={course.id} lesson={null} onClose={() => setEditing(null)} />}
                                {lessons.map((l, i) =>
                                    editing === l.id ? (
                                        <LessonForm key={l.id} courseId={course.id} lesson={l} onClose={() => setEditing(null)} />
                                    ) : (
                                        <div key={l.id} className="flex items-center gap-2 rounded-lg border p-3 text-sm">
                                            <span className="text-muted-foreground w-6">{i + 1}.</span>
                                            <span className="mr-auto">
                                                <span className="font-medium">{l.title.en}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {l.minutes} min · {l.quiz.length} question{l.quiz.length === 1 ? '' : 's'}{' '}
                                                    {l.video_url && '· video'} ·{' '}
                                                    <span className={cn(!l.title.es && 'text-amber-700')}>
                                                        {l.title.es ? 'Spanish ✓' : 'no Spanish'}
                                                    </span>{' '}
                                                    · {l.done} completed
                                                    {l.avgScore !== null && ` · avg ${l.avgScore}%`}
                                                </span>
                                            </span>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="size-8"
                                                disabled={i === 0}
                                                aria-label="Move up"
                                                onClick={() =>
                                                    router.post(
                                                        `/admin/academy/${course.id}/lessons/${l.id}/move`,
                                                        { direction: 'up' },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                <ArrowUp className="size-4" />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="size-8"
                                                disabled={i === lessons.length - 1}
                                                aria-label="Move down"
                                                onClick={() =>
                                                    router.post(
                                                        `/admin/academy/${course.id}/lessons/${l.id}/move`,
                                                        { direction: 'down' },
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                <ArrowDown className="size-4" />
                                            </Button>
                                            <Button size="icon" variant="ghost" className="size-8" aria-label="Edit" onClick={() => setEditing(l.id)}>
                                                <Pencil className="size-4" />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="size-8"
                                                aria-label="Delete"
                                                onClick={() => router.delete(`/admin/academy/${course.id}/lessons/${l.id}`, { preserveScroll: true })}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                    ),
                                )}
                                {lessons.length === 0 && editing !== 'new' && <p className="text-muted-foreground text-sm">No lessons yet.</p>}
                                <InputError message={errors.lesson} />
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="content-start">
                        <CardHeader>
                            <CardTitle className="text-base">{published ? 'Published' : 'Publish'}</CardTitle>
                            <CardDescription>
                                {published
                                    ? 'Members see changes as soon as you save them. Unpublishing hides the course and keeps everyone’s progress.'
                                    : 'Members can take the course once it is published.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-2">
                            <Input
                                aria-label="Reason"
                                placeholder={course.flags.length > 0 ? 'Reason, e.g. "Checked: examples of what not to say"' : 'Reason'}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                            />
                            <InputError message={errors.reason} />
                            <Button
                                variant={published ? 'outline' : 'default'}
                                disabled={reason.trim().length < 5}
                                onClick={() =>
                                    router.post(
                                        `/admin/academy/${course.id}/publish`,
                                        { action: published ? 'unpublish' : 'publish', reason },
                                        { preserveScroll: true, onSuccess: () => setReason('') },
                                    )
                                }
                            >
                                {published ? 'Unpublish' : 'Publish'}
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
