import LessonBody from '@/components/cng/lesson-body';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { HttpError, postJson } from '@/lib/http';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Award, CheckCircle2, RotateCcw, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    course: { slug: string; title: string; count: number };
    lesson: {
        id: number;
        number: number;
        title: string;
        body: string;
        video: string | null;
        minutes: number;
        translated: boolean;
        quiz: { q: string; options: { i: number; text: string }[] }[];
        done: boolean;
        score: number | null;
    };
    previous: number | null;
    next: number | null;
    passMark: number;
}

interface Result {
    score: number;
    passed: boolean;
    wrong: number[];
    courseDone: boolean;
}

/** D18 · A lesson: read or watch, then answer a few questions. */
export default function AcademyLesson({ course, lesson, previous, next, passMark }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [answers, setAnswers] = useState<Record<number, number>>({});
    const [result, setResult] = useState<Result | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const base = `/academy/${course.slug}`;
    const allAnswered = lesson.quiz.every((_, i) => answers[i] !== undefined);

    const submit = () => {
        setSending(true);
        postJson<Result>(`${base}/lessons/${lesson.id}/answer`, { answers: lesson.quiz.map((_, i) => answers[i]) })
            .then((r) => {
                setResult(r);
                setError(null);
            })
            .catch((e: unknown) => setError(e instanceof HttpError ? e.message : __('Could not send your answers. Try again.')))
            .finally(() => setSending(false));
    };
    // "Try again" clears the answers so the member starts the questions afresh.
    const retry = () => {
        setAnswers({});
        setResult(null);
        setError(null);
        document.getElementById('lesson-quiz')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: __('Academy'), href: '/academy' },
                { title: course.title, href: base },
                { title: lesson.title, href: `${base}/lessons/${lesson.id}` },
            ]}
        >
            <Head title={lesson.title} />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="grid gap-1">
                    <span className="text-muted-foreground text-sm">
                        {__('Lesson :n of :count', { n: lesson.number, count: course.count })} · {__(':minutes min', { minutes: lesson.minutes })}
                        {lesson.done && (
                            <span className="ml-2 inline-flex items-center gap-1 text-emerald-700">
                                <CheckCircle2 className="size-4" aria-hidden /> {__('Complete')}
                            </span>
                        )}
                    </span>
                    <h1 className="text-3xl font-semibold tracking-tight">{lesson.title}</h1>
                    {!lesson.translated && (
                        <p className="text-sm text-amber-800">{__('This lesson is not translated yet, so it is shown in English.')}</p>
                    )}
                </div>

                {lesson.video && (
                    <div className="aspect-video overflow-hidden rounded-xl bg-black">
                        <iframe
                            src={lesson.video}
                            title={lesson.title}
                            className="size-full"
                            allow="encrypted-media; picture-in-picture"
                            allowFullScreen
                            referrerPolicy="strict-origin-when-cross-origin"
                        />
                    </div>
                )}
                {lesson.body && <LessonBody text={lesson.body} />}

                {lesson.quiz.length > 0 && lesson.done ? (
                    <Card>
                        <CardContent className="flex items-center gap-3 pt-6 text-sm">
                            <CheckCircle2 className="size-5 shrink-0 text-emerald-600" />
                            <span>
                                {lesson.score === null
                                    ? __('You passed this lesson.')
                                    : __('You passed this lesson with :score%.', { score: lesson.score })}{' '}
                                {__('Your result counts towards the certificate, so the quiz is closed. You can still read the lesson.')}
                            </span>
                        </CardContent>
                    </Card>
                ) : lesson.quiz.length > 0 ? (
                    <Card id="lesson-quiz" className="scroll-mt-20">
                        <CardHeader>
                            <CardTitle className="text-base">{__('Check what you learned')}</CardTitle>
                            <p className="text-muted-foreground text-sm">
                                {__('Get :mark% or more to finish the lesson. You can try again as often as you like.', { mark: passMark })}
                            </p>
                        </CardHeader>
                        <CardContent className="grid gap-5">
                            {lesson.quiz.map((q, i) => {
                                const wrong = result?.wrong.includes(i);
                                return (
                                    <fieldset
                                        key={i}
                                        className={cn(
                                            'grid gap-2 rounded-lg border p-4',
                                            result && (wrong ? 'border-red-300 bg-red-50' : 'border-emerald-300 bg-emerald-50'),
                                        )}
                                    >
                                        <legend className="px-1 font-medium">
                                            {i + 1}. {q.q}
                                        </legend>
                                        {q.options.map((o) => (
                                            <label key={o.i} className="flex cursor-pointer items-start gap-2 text-sm">
                                                <input
                                                    type="radio"
                                                    name={`q${i}`}
                                                    className="mt-1"
                                                    checked={answers[i] === o.i}
                                                    disabled={result?.passed}
                                                    onChange={() => {
                                                        setAnswers({ ...answers, [i]: o.i });
                                                        setResult(null);
                                                    }}
                                                />
                                                {o.text}
                                            </label>
                                        ))}
                                        {result && (
                                            <span className={cn('flex items-center gap-1 text-sm', wrong ? 'text-red-800' : 'text-emerald-800')}>
                                                {wrong ? <XCircle className="size-4" /> : <CheckCircle2 className="size-4" />}{' '}
                                                {wrong ? __('Not quite. Read the lesson again and try once more.') : __('Correct')}
                                            </span>
                                        )}
                                    </fieldset>
                                );
                            })}
                            {error && <p className="text-sm text-red-700">{error}</p>}
                            {result && (
                                <p
                                    role="status"
                                    className={cn(
                                        'rounded-md px-3 py-2 text-sm font-medium',
                                        result.passed ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900',
                                    )}
                                >
                                    {result.passed
                                        ? __('You scored :score%. Lesson complete!', { score: result.score })
                                        : __('You scored :score%. You need :mark% to pass.', { score: result.score, mark: passMark })}
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2">
                                {!result?.passed && (
                                    <Button disabled={result ? sending : !allAnswered || sending} onClick={result ? retry : submit}>
                                        {result ? <RotateCcw className="size-4" /> : null} {result ? __('Try again') : __('Check my answers')}
                                    </Button>
                                )}
                                {result?.passed &&
                                    (result.courseDone || next === null ? (
                                        <Button asChild>
                                            <Link href={base}>
                                                <Award className="size-4" />{' '}
                                                {result.courseDone ? __('See your certificate') : __('Back to the course')}
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button asChild>
                                            <Link href={`${base}/lessons/${next}`}>
                                                {__('Next lesson')} <ArrowRight className="size-4" />
                                            </Link>
                                        </Button>
                                    ))}
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        <Button onClick={() => router.post(`${base}/lessons/${lesson.id}/complete`)}>
                            <CheckCircle2 className="size-4" />{' '}
                            {lesson.done ? (next ? __('Next lesson') : __('Back to the course')) : __('Mark as done and continue')}
                        </Button>
                        <InputError message={errors.lesson} />
                    </div>
                )}

                <nav aria-label={__('Lessons')} className="flex justify-between border-t pt-4 text-sm">
                    {previous ? (
                        <Link href={`${base}/lessons/${previous}`} className="inline-flex items-center gap-1 underline-offset-4 hover:underline">
                            <ArrowLeft className="size-4" /> {__('Previous lesson')}
                        </Link>
                    ) : (
                        <span />
                    )}
                    <Link href={base} className="underline-offset-4 hover:underline">
                        {__('All lessons')}
                    </Link>
                </nav>
            </div>
        </AppLayout>
    );
}
