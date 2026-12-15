import Pager, { type Paginated } from '@/components/cng/pager';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ExternalLink } from 'lucide-react';

interface Row {
    id: number;
    memberId: number;
    name: string;
    status: string;
    flags: number;
    firstTime: boolean;
    submittedAt: string | null;
    publishedAt: string | null;
    link: string;
}

const LABELS: Record<string, string> = {
    in_review: 'Waiting for review',
    published: 'Live',
    changes_requested: 'Changes requested',
    unpublished: 'Offline',
    draft: 'Draft',
    all: 'All',
};

/** A19 · Member websites. */
export default function Sites({ status, counts, sites }: { status: string; counts: Record<string, number>; sites: Paginated<Row> }) {
    const { flash } = usePage<SharedData>().props;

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
                    A member&apos;s first website, a new photo, or wording the checker flags (income, lifestyle or health claims, guarantees) waits
                    here before it goes live. Other edits publish straight away. Every decision needs a reason and the member is told.
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                <Card>
                    <CardHeader className="flex-row flex-wrap items-center gap-2 space-y-0">
                        <CardTitle className="mr-auto text-base">Websites</CardTitle>
                        {['in_review', 'published', 'changes_requested', 'unpublished', 'all'].map((s) => (
                            <Button
                                key={s}
                                size="sm"
                                variant={status === s ? 'default' : 'outline'}
                                aria-pressed={status === s}
                                onClick={() => router.get('/admin/sites', { status: s })}
                            >
                                {LABELS[s]} {s !== 'all' && `(${counts[s] ?? 0})`}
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
                                            <th className="px-4 py-2 font-medium">Why it needs a look</th>
                                            <th className="px-4 py-2 font-medium">Sent</th>
                                            <th className="px-4 py-2 font-medium">Website</th>
                                            <th className="px-4 py-2 font-medium" />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sites.data.map((s) => (
                                            <tr key={s.id} className="border-b last:border-0">
                                                <td className="px-4 py-3">
                                                    <Link href={`/admin/sites/${s.id}`} className="font-medium underline-offset-4 hover:underline">
                                                        {s.name} #{s.memberId}
                                                    </Link>{' '}
                                                    <Badge variant="outline">{LABELS[s.status] ?? s.status}</Badge>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {s.firstTime && <span className="mr-2">First website</span>}
                                                    {s.flags > 0 && (
                                                        <span className="inline-flex items-center gap-1 text-amber-800">
                                                            <AlertTriangle className="size-4" aria-hidden /> {s.flags} flagged phrase
                                                            {s.flags > 1 ? 's' : ''}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {s.submittedAt
                                                        ? formatDateTime(s.submittedAt)
                                                        : s.publishedAt
                                                          ? `Live since ${formatDateTime(s.publishedAt)}`
                                                          : '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <a
                                                        href={s.link}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 underline underline-offset-4"
                                                    >
                                                        Open <ExternalLink className="size-3.5" aria-hidden />
                                                    </a>
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <Button asChild size="sm" variant={s.status === 'in_review' ? 'default' : 'outline'}>
                                                        <Link href={`/admin/sites/${s.id}`}>{s.status === 'in_review' ? 'Review' : 'View'}</Link>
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
            </div>
        </AppLayout>
    );
}
