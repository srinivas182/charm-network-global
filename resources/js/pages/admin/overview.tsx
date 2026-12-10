import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';

interface Props {
    members: Record<string, number>;
    joins: { today: number; week: number };
    sales: { booksToday: number; booksTodayCents: number; booksWeek: number; clothingTodayCents: number; clothingWeekCents: number };
    commissions: {
        todayCents: number;
        weekCents: number;
        deflationSavedWeekCents: number;
        heldCents: number;
        availableCents: number;
        negativeBalances: number;
    };
    releases: { day: string; cents: number }[];
    attention: {
        autoshipRetrying: number;
        printProblems: number;
        taxFailed: number;
        unlinkedClothing: number;
        failedJobs: number;
        riskCases: number;
        restartDeadlinesThisWeek: number;
    };
    activity: { id: number; action: string; reason: string | null; at: string }[];
}

function Kpi({ label, value, hint, href }: { label: string; value: string; hint?: string; href?: string }) {
    const body = (
        <Card className={cn('h-full', href && 'hover:border-foreground/30 transition')}>
            <CardHeader className="pb-1">
                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{label}</CardDescription>
                <CardTitle className="text-2xl tabular-nums">{value}</CardTitle>
            </CardHeader>
            {hint && <CardContent className="text-muted-foreground text-sm">{hint}</CardContent>}
        </Card>
    );

    return href ? <Link href={href}>{body}</Link> : body;
}

/** A1 · Overview. */
export default function Overview({ members, joins, sales, commissions, releases, attention, activity }: Props) {
    const total = Object.values(members).reduce((a, b) => a + b, 0);
    const issues = [
        { n: attention.autoshipRetrying, text: 'auto-ship payments being retried', href: '/admin/books-orders?filter=payment_failed' },
        { n: attention.printProblems, text: 'print problems at Lulu', href: '/admin/books-orders?filter=print_problem' },
        { n: attention.taxFailed, text: 'orders not yet recorded with Avalara', href: '/admin/integrations' },
        { n: attention.unlinkedClothing, text: 'clothing orders without a member', href: '/admin/shopify-orders?filter=unlinked' },
        { n: attention.failedJobs, text: 'failed background jobs', href: '/admin/integrations' },
        { n: attention.riskCases, text: 'fraud and abuse cases to review', href: '/admin/risk' },
        {
            n: attention.restartDeadlinesThisWeek,
            text: 'dormant members whose restart deadline is within 7 days',
            href: '/admin/members?status=dormant',
        },
        { n: commissions.negativeBalances, text: 'members with a negative balance', href: '/admin/ledger' },
    ].filter((i) => i.n > 0);
    const maxRelease = Math.max(1, ...releases.map((r) => r.cents));

    return (
        <AppLayout breadcrumbs={[{ title: 'Super Admin', href: '/admin' }]}>
            <Head title="Overview" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Overview</h1>
                    <Badge variant="secondary">A1</Badge>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Kpi
                        label="Members"
                        value={String(total)}
                        hint={`${members.active ?? 0} active · ${members.dormant ?? 0} dormant · ${members.pending ?? 0} pending · ${joins.today} joined today, ${joins.week} this week`}
                        href="/admin/members"
                    />
                    <Kpi
                        label="Books today"
                        value={`${sales.booksToday} · ${formatCents(sales.booksTodayCents)}`}
                        hint={`${sales.booksWeek} in the last 7 days`}
                        href="/admin/books-orders"
                    />
                    <Kpi
                        label="Clothing today"
                        value={formatCents(sales.clothingTodayCents)}
                        hint={`${formatCents(sales.clothingWeekCents)} in the last 7 days`}
                        href="/admin/shopify-orders"
                    />
                    <Kpi
                        label="Commissions today"
                        value={formatCents(commissions.todayCents)}
                        hint={`${formatCents(commissions.weekCents)} in 7 days · deflation kept ${formatCents(commissions.deflationSavedWeekCents)}`}
                        href="/admin/ledger"
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Owed to members</CardTitle>
                            <CardDescription>Summed live from the commission ledger.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-2 text-sm">
                            <div className="flex justify-between">
                                <span>In the 13-day hold</span>
                                <span className="font-semibold tabular-nums">{formatCents(commissions.heldCents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>Released, not yet paid out</span>
                                <span className="font-semibold tabular-nums">{formatCents(commissions.availableCents)}</span>
                            </div>
                            <p className="text-muted-foreground text-xs">Funding and payouts through Paymenture arrive next week (A7).</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Releases in the next 7 days</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {releases.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Nothing scheduled.</p>
                            ) : (
                                <ul className="grid gap-1.5 text-sm">
                                    {releases.map((r) => (
                                        <li key={r.day} className="grid grid-cols-[6rem_1fr_auto] items-center gap-2">
                                            <span>{formatDate(r.day)}</span>
                                            <span className="bg-muted h-2 rounded-full">
                                                <span
                                                    className="block h-2 rounded-full bg-[#990000]"
                                                    style={{ width: `${Math.round((r.cents / maxRelease) * 100)}%` }}
                                                />
                                            </span>
                                            <span className="tabular-nums">{formatCents(r.cents)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                    <Card className={cn(issues.length > 0 && 'border-amber-300')}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                {issues.length > 0 ? (
                                    <AlertTriangle className="size-4 text-amber-600" />
                                ) : (
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                )}{' '}
                                Needs attention
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {issues.length === 0 ? (
                                <p className="text-muted-foreground text-sm">All clear.</p>
                            ) : (
                                <ul className="grid gap-1.5 text-sm">
                                    {issues.map((i) => (
                                        <li key={i.text}>
                                            <Link href={i.href} className="underline">
                                                <strong>{i.n}</strong> {i.text}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Recent admin and system activity</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="divide-y text-sm">
                            {activity.map((a) => (
                                <li key={a.id} className="flex flex-wrap justify-between gap-2 py-2">
                                    <span className="font-mono text-xs">{a.action}</span>
                                    <span className="text-muted-foreground min-w-0 flex-1 truncate">{a.reason}</span>
                                    <span className="text-muted-foreground">{formatDateTime(a.at)}</span>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
