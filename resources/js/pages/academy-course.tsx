import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { formatDate } from '@/types/commerce';
import { Head, Link, usePage } from '@inertiajs/react';
import { Award, CheckCircle2, Circle, Download, ListChecks, PlayCircle } from 'lucide-react';
import { Progress } from './academy';

interface Props {
    course: { slug: string; title: string; summary: string; path: string; required: boolean; translated: boolean };
    lessons: { id: number; title: string; minutes: number; quiz: boolean; video: boolean; done: boolean; score: number | null }[];
    certificate: { code: string; at: string } | null;
}

/** D18 · One course: its lessons and the certificate. */
export default function AcademyCourse({ course, lessons, certificate }: Props) {
    const { flash } = usePage<SharedData>().props;
    const done = lessons.filter((l) => l.done).length;
    const next = lessons.find((l) => !l.done) ?? lessons[0];

    return (
        <AppLayout
            breadcrumbs={[
                { title: __('Academy'), href: '/academy' },
                { title: course.title, href: `/academy/${course.slug}` },
            ]}
        >
            <Head title={course.title} />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="grid gap-2">
                    <span className="text-muted-foreground text-sm">{course.path}</span>
                    <h1 className="text-3xl font-semibold tracking-tight">{course.title}</h1>
                    <p className="text-muted-foreground">{course.summary}</p>
                    {!course.translated && (
                        <p className="text-sm text-amber-800">{__('This course is not translated yet, so it is shown in English.')}</p>
                    )}
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                {certificate ? (
                    <Card className="border-emerald-300 bg-emerald-50">
                        <CardContent className="flex flex-wrap items-center gap-4 pt-6">
                            <Award className="size-10 text-emerald-700" aria-hidden />
                            <div className="mr-auto">
                                <p className="font-semibold">{__('Course complete')}</p>
                                <p className="text-sm text-emerald-900">
                                    {__('Finished :date · certificate :code', { date: formatDate(certificate.at), code: certificate.code })}
                                </p>
                            </div>
                            <Button asChild>
                                <a href={`/academy/${course.slug}/certificate`}>
                                    <Download className="size-4" /> {__('Download certificate')}
                                </a>
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <CardContent className="flex flex-wrap items-center gap-4 pt-6">
                            <Progress done={done} total={lessons.length} className="min-w-48 flex-1" />
                            {next && (
                                <Button asChild>
                                    <Link href={`/academy/${course.slug}/lessons/${next.id}`}>
                                        <PlayCircle className="size-4" /> {done === 0 ? __('Start') : __('Continue')}
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{__('Lessons')}</CardTitle>
                        <CardDescription>
                            {__('About :minutes minutes in total', { minutes: lessons.reduce((s, l) => s + l.minutes, 0) })}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <ol>
                            {lessons.map((l, i) => (
                                <li key={l.id} className="border-t">
                                    <Link
                                        href={`/academy/${course.slug}/lessons/${l.id}`}
                                        className="hover:bg-muted/50 flex items-center gap-3 px-6 py-4"
                                    >
                                        {l.done ? (
                                            <CheckCircle2 className="size-5 shrink-0 text-emerald-700" aria-label={__('Complete')} />
                                        ) : (
                                            <Circle className="text-muted-foreground size-5 shrink-0" aria-hidden />
                                        )}
                                        <span className="mr-auto">
                                            <span className="text-muted-foreground mr-2 text-sm">{i + 1}.</span>
                                            {l.title}
                                        </span>
                                        {l.quiz && (
                                            <Badge variant="outline">
                                                <ListChecks className="size-3" />{' '}
                                                {l.score !== null ? __('Quiz :score%', { score: l.score }) : __('Quiz')}
                                            </Badge>
                                        )}
                                        <span className="text-muted-foreground text-sm">{__(':minutes min', { minutes: l.minutes })}</span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
