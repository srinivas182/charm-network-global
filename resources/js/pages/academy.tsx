import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDate } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Award, BellRing, CheckCircle2, GraduationCap, ShieldCheck } from 'lucide-react';

interface CourseCard {
    slug: string;
    path: string;
    title: string;
    summary: string;
    lessons: number;
    done: number;
    required: boolean;
    completedAt: string | null;
}

interface TeamRow {
    id: number;
    name: string;
    joinedAt: string;
    done: number;
    total: number;
    paths: Record<string, boolean>;
}

interface Props {
    tab: 'learn' | 'team';
    paths: Record<string, string>;
    courses: CourseCard[];
    team: TeamRow[];
    websiteGate: string | null;
}

export function Progress({ done, total, className }: { done: number; total: number; className?: string }) {
    const pct = total === 0 ? 0 : Math.round((done / total) * 100);

    return (
        <div className={cn('grid gap-1', className)}>
            <div className="bg-muted h-2 overflow-hidden rounded-full" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100}>
                <div className="bg-primary h-full rounded-full transition-all" style={{ width: `${pct}%` }} />
            </div>
            <span className="text-muted-foreground text-xs">{__(':done of :total lessons', { done, total })}</span>
        </div>
    );
}

/** D18 · Academy. */
export default function Academy({ tab, paths, courses, team, websiteGate }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const finished = courses.filter((c) => c.completedAt).length;

    return (
        <AppLayout breadcrumbs={[{ title: __('Academy'), href: '/academy' }]}>
            <Head title={__('Academy')} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Academy')}</h1>
                    <span className="text-muted-foreground text-sm">
                        {__(':done of :total courses complete', { done: finished, total: courses.length })}
                    </span>
                    <nav aria-label={__('Academy sections')} className="ml-auto flex gap-1 rounded-lg border p-1">
                        {(
                            [
                                ['learn', __('My learning')],
                                ['team', __('My team')],
                            ] as const
                        ).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/academy?tab=${key}`}
                                aria-current={tab === key ? 'page' : undefined}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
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
                {errors.nudge && <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">{errors.nudge}</p>}

                {tab === 'learn' ? (
                    <>
                        {websiteGate && (
                            <p className="flex items-center gap-2 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-950">
                                <ShieldCheck className="size-4" aria-hidden /> {__('Finish “Sharing honestly” to publish your website.')}
                            </p>
                        )}
                        {Object.entries(paths).map(([key, label]) => {
                            const list = courses.filter((c) => c.path === key);
                            if (list.length === 0) {
                                return null;
                            }
                            return (
                                <section key={key} className="grid gap-3">
                                    <h2 className="text-lg font-semibold">{label}</h2>
                                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                        {list.map((c) => (
                                            <Link key={c.slug} href={`/academy/${c.slug}`} className="group">
                                                <Card className="group-hover:border-primary h-full transition">
                                                    <CardHeader>
                                                        <div className="flex items-start gap-3">
                                                            <span
                                                                className={cn(
                                                                    'flex size-10 shrink-0 items-center justify-center rounded-lg',
                                                                    c.completedAt ? 'bg-emerald-100 text-emerald-700' : 'bg-primary/10 text-primary',
                                                                )}
                                                            >
                                                                {c.completedAt ? (
                                                                    <Award className="size-5" aria-hidden />
                                                                ) : (
                                                                    <GraduationCap className="size-5" aria-hidden />
                                                                )}
                                                            </span>
                                                            <div className="grid gap-1">
                                                                <CardTitle className="text-base">{c.title}</CardTitle>
                                                                <div className="flex flex-wrap gap-1">
                                                                    {c.required && <Badge variant="outline">{__('Required')}</Badge>}
                                                                    {c.completedAt && (
                                                                        <Badge className="bg-emerald-700">
                                                                            <CheckCircle2 className="size-3" />{' '}
                                                                            {__('Done :date', { date: formatDate(c.completedAt) })}
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <CardDescription>{c.summary}</CardDescription>
                                                    </CardHeader>
                                                    <CardContent>
                                                        <Progress done={c.done} total={c.lessons} />
                                                    </CardContent>
                                                </Card>
                                            </Link>
                                        ))}
                                    </div>
                                </section>
                            );
                        })}
                        {courses.length === 0 && <p className="text-muted-foreground text-sm">{__('No courses yet. Check back soon.')}</p>}
                    </>
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Your personal enrollees')}</CardTitle>
                            <CardDescription>
                                {__('Who has finished their first courses. You see progress only, never quiz answers.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            {team.length === 0 ? (
                                <p className="text-muted-foreground p-6 text-sm">
                                    {__('Nobody yet. When people join with your link, you can follow their learning here.')}
                                </p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground border-y text-left text-xs">
                                        <tr>
                                            <th className="px-4 py-2 font-medium">{__('Member')}</th>
                                            <th className="px-4 py-2 font-medium">{__('Progress')}</th>
                                            {Object.entries(paths).map(([k, l]) => (
                                                <th key={k} className="px-4 py-2 font-medium">
                                                    {l}
                                                </th>
                                            ))}
                                            <th className="px-4 py-2" />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {team.map((m) => (
                                            <tr key={m.id} className="border-b last:border-0">
                                                <td className="px-4 py-3">
                                                    <span className="font-medium">{m.name}</span>
                                                    <span className="text-muted-foreground block text-xs">
                                                        {__('Joined :date', { date: formatDate(m.joinedAt) })}
                                                    </span>
                                                </td>
                                                <td className="w-48 px-4 py-3">
                                                    <Progress done={m.done} total={m.total} />
                                                </td>
                                                {Object.keys(paths).map((k) => (
                                                    <td key={k} className="px-4 py-3">
                                                        {m.paths[k] ? (
                                                            <CheckCircle2 className="size-5 text-emerald-700" aria-label={__('Complete')} />
                                                        ) : (
                                                            <span className="text-muted-foreground">—</span>
                                                        )}
                                                    </td>
                                                ))}
                                                <td className="px-4 py-3 text-right">
                                                    {m.done < m.total && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => router.post(`/academy/team/${m.id}/nudge`, {}, { preserveScroll: true })}
                                                        >
                                                            <BellRing className="size-4" /> {__('Nudge')}
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
