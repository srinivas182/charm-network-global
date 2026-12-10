import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __, useLocaleTag } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, BookOpenCheck, CreditCard, GraduationCap, MoonStar, Send, Sparkles, Users } from 'lucide-react';

interface Person {
    id: number;
    name: string;
    level: number;
    reason: string;
    detail: string;
}

interface Props {
    size: number;
    counts: { active: number; atRisk: number; dormant: number; pending: number; new30: number };
    trend: { month: string; active: number; joined: number }[];
    academy: { directs: number; finishedStart: number };
    suggestions: { autoship_failed: Person[]; near_dormant: Person[]; dormant: Person[]; academy: Person[] };
    notedToday: number[];
}

const GROUPS = [
    { key: 'autoship_failed', title: 'Auto-ship payment declined', icon: CreditCard, note: 'autoship_failed' },
    { key: 'near_dormant', title: 'Cycle ends soon with no Books purchase', icon: AlertTriangle, note: 'near_dormant' },
    { key: 'dormant', title: 'Dormant, can still restart', icon: MoonStar, note: 'dormant' },
    { key: 'academy', title: 'Has not started “First 7 days”', icon: GraduationCap, note: 'academy' },
] as const;

/** D20 · Team health: how the team is doing and who to help today. */
export default function TeamHealth({ size, counts, trend, academy, suggestions, notedToday }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const locale = useLocaleTag();
    const max = Math.max(1, ...trend.map((t) => Math.max(t.active, t.joined)));
    const month = (m: string) => new Date(`${m}-01T12:00:00`).toLocaleDateString(locale, { month: 'short' });
    const total = GROUPS.reduce((n, g) => n + suggestions[g.key].length, 0);
    const pct = academy.directs === 0 ? 0 : Math.round((academy.finishedStart / academy.directs) * 100);

    return (
        <AppLayout breadcrumbs={[{ title: __('Team health'), href: '/team/health' }]}>
            <Head title={__('Team health')} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Team health')}</h1>
                    <span className="text-muted-foreground text-sm">{__(':count people in your team (5 levels)', { count: size })}</span>
                </div>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {(errors.note || errors.reason) && (
                    <p className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">{errors.note ?? errors.reason}</p>
                )}

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    {(
                        [
                            [__('Active'), counts.active, Users, 'text-emerald-700'],
                            [__('Need help now'), counts.atRisk, AlertTriangle, 'text-amber-700'],
                            [__('Dormant'), counts.dormant, MoonStar, 'text-slate-600'],
                            [__('Joined in 30 days'), counts.new30, Sparkles, 'text-sky-700'],
                            [__('Finished “First 7 days”'), `${pct}%`, BookOpenCheck, 'text-violet-700'],
                        ] as const
                    ).map(([label, value, Icon, color]) => (
                        <Card key={label}>
                            <CardHeader className="pb-2">
                                <CardDescription className="flex items-center gap-2 text-xs font-semibold uppercase">
                                    <Icon className={cn('size-4', color)} aria-hidden /> {label}
                                </CardDescription>
                                <CardTitle className="text-3xl tabular-nums">{value}</CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Last 6 months')}</CardTitle>
                            <CardDescription>{__('Active members at the end of each month, and people who joined that month.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="flex h-48 items-end gap-3" role="img" aria-label={__('Active members and joins per month')}>
                                {trend.map((t) => (
                                    <div key={t.month} className="flex flex-1 flex-col items-center gap-1">
                                        <div className="flex h-40 w-full items-end justify-center gap-1">
                                            <div
                                                className="bg-primary w-1/2 rounded-t"
                                                style={{ height: `${(t.active / max) * 100}%`, minHeight: 2 }}
                                                title={`${t.active}`}
                                            />
                                            <div
                                                className="w-1/3 rounded-t bg-sky-300"
                                                style={{ height: `${(t.joined / max) * 100}%`, minHeight: 2 }}
                                                title={`${t.joined}`}
                                            />
                                        </div>
                                        <span className="text-muted-foreground text-xs">{month(t.month)}</span>
                                    </div>
                                ))}
                            </div>
                            <div className="text-muted-foreground mt-3 flex gap-4 text-xs">
                                <span className="flex items-center gap-1">
                                    <span className="bg-primary size-3 rounded-sm" /> {__('Active')}
                                </span>
                                <span className="flex items-center gap-1">
                                    <span className="size-3 rounded-sm bg-sky-300" /> {__('Joined')}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{__('Who to help today')}</CardTitle>
                            <CardDescription>
                                {__('One tap sends a friendly note through the platform. Their phone and email stay private.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            {total === 0 && <p className="text-muted-foreground text-sm">{__('Nobody needs a nudge right now. Nice work!')}</p>}
                            {GROUPS.map((g) =>
                                suggestions[g.key].length === 0 ? null : (
                                    <section key={g.key} className="grid gap-2">
                                        <h2 className="flex items-center gap-2 text-sm font-semibold">
                                            <g.icon className="size-4" aria-hidden /> {__(g.title)} ({suggestions[g.key].length})
                                        </h2>
                                        <ul className="grid gap-2">
                                            {suggestions[g.key].map((p) => (
                                                <li key={p.id} className="flex items-center gap-3 rounded-lg border p-2.5 text-sm">
                                                    <div className="mr-auto">
                                                        <p className="font-medium">
                                                            {p.name}{' '}
                                                            <span className="text-muted-foreground text-xs">
                                                                · {__('Level :level', { level: p.level })}
                                                            </span>
                                                        </p>
                                                        <p className="text-muted-foreground text-xs">{p.detail}</p>
                                                    </div>
                                                    {notedToday.includes(p.id) ? (
                                                        <span className="text-muted-foreground text-xs">{__('Note sent')}</span>
                                                    ) : (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.post(`/team/${p.id}/note`, { reason: g.note }, { preserveScroll: true })
                                                            }
                                                        >
                                                            <Send className="size-4" /> {__('Send note')}
                                                        </Button>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </section>
                                ),
                            )}
                            <Link href="/team/follow-ups" className="text-sm underline underline-offset-4">
                                {__('See the full follow-up list')}
                            </Link>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
