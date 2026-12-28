import StatusBadge from '@/components/cng/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { statusLabel as readable } from '@/lib/status-label';
import { type MemberNode, type MemberStatus } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Network, Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';

type Row = MemberNode & { email: string };
type Detail = Row & {
    phone: string | null;
    phoneVerified: boolean;
    emailVerified: boolean;
    sponsor: { id: number; name: string } | null;
    annualPlan: string | null;
    levels: Record<string, number>;
    teamSize: number;
    lastLoginAt: string | null;
};

interface Props {
    filters: { q: string; status: string };
    statuses: MemberStatus[];
    members: { items: Row[]; page: number; lastPage: number; total: number };
    selected: Detail | null;
    otherAccount?: string | null;
}

/** A2 · Members — find anyone fast; masked contact details by default. */
export default function Members({ filters, statuses, members, selected, otherAccount }: Props) {
    const [q, setQ] = useState(filters.q);
    // Search as you type (after a short pause), not only on Enter.
    useEffect(() => {
        if (q === filters.q) return;
        const timer = window.setTimeout(() => visit({ q, page: 1, member: undefined }), 400);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);
    const visit = (params: Record<string, string | number | undefined>) =>
        router.get('/admin/members', { q: filters.q, status: filters.status, ...params }, { preserveState: true, preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Members', href: '/admin/members' },
            ]}
        >
            <Head title="Members" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Members</h1>
                    <Badge variant="secondary">Screen A2</Badge>
                    <span className="text-muted-foreground text-sm">{members.total} found</span>
                </div>

                <Card>
                    <CardContent className="flex flex-col gap-3 pt-6 sm:flex-row">
                        <form
                            className="relative flex-1"
                            onSubmit={(e) => {
                                e.preventDefault();
                                visit({ q, page: 1, member: undefined });
                            }}
                        >
                            <Search className="text-muted-foreground absolute top-2.5 left-3 size-4" aria-hidden="true" />
                            <Input
                                aria-label="Search members"
                                className="pl-9"
                                placeholder="Search ID, name, email, link name, or phone"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                            />
                        </form>
                        {(filters.q !== '' || filters.status !== '' || q !== '') && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setQ('');
                                    router.get('/admin/members', {}, { preserveScroll: true });
                                }}
                            >
                                <X /> Clear
                            </Button>
                        )}
                        <select
                            aria-label="Status"
                            className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                            value={filters.status}
                            onChange={(e) => visit({ status: e.target.value, page: 1 })}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((s) => (
                                <option key={s} value={s}>
                                    {readable(s)}
                                </option>
                            ))}
                        </select>
                    </CardContent>
                </Card>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <Card>
                        <CardContent className="overflow-x-auto pt-6">
                            <table className="w-full min-w-[760px] text-sm [&_td]:pr-4 [&_th]:pr-4">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="py-2 font-medium">ID</th>
                                        <th className="py-2 font-medium">Name</th>
                                        <th className="py-2 font-medium">Email</th>
                                        <th className="py-2 font-medium">Sponsor</th>
                                        <th className="py-2 font-medium">Status</th>
                                        <th className="py-2 font-medium">Joined</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {members.items.map((m) => (
                                        <tr
                                            key={m.id}
                                            className={`hover:bg-muted/60 cursor-pointer border-b last:border-0 ${selected?.id === m.id ? 'bg-primary/5' : ''}`}
                                            onClick={() => visit({ member: m.id, page: members.page })}
                                        >
                                            <td className="py-2.5 font-medium tabular-nums">{m.id}</td>
                                            <td className="py-2.5">
                                                <button type="button" className="text-left font-medium hover:underline">
                                                    {m.name}
                                                </button>
                                                {m.username && <span className="text-muted-foreground block text-xs">/{m.username}</span>}
                                            </td>
                                            <td className="text-muted-foreground max-w-64 truncate py-2.5" title={m.email}>
                                                {m.email}
                                            </td>
                                            <td className="py-2.5 tabular-nums">{m.sponsorId ?? 'Root'}</td>
                                            <td className="py-2.5">
                                                <StatusBadge status={m.status} />
                                            </td>
                                            <td className="py-2.5 whitespace-nowrap">{m.joinedAt}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {otherAccount && (
                                <p className="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{otherAccount}</p>
                            )}
                            {members.lastPage > 1 && (
                                <div className="mt-4 flex items-center justify-between text-sm">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={members.page <= 1}
                                        onClick={() => visit({ page: members.page - 1 })}
                                    >
                                        Previous
                                    </Button>
                                    <span>
                                        Page {members.page} of {members.lastPage}
                                    </span>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={members.page >= members.lastPage}
                                        onClick={() => visit({ page: members.page + 1 })}
                                    >
                                        Next
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {selected && (
                        <Card className="h-fit min-w-0">
                            <CardHeader className="flex-row items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <CardTitle className="text-base">
                                        {selected.name} · ID {selected.id}
                                    </CardTitle>
                                    <p className="text-muted-foreground text-xs">
                                        {selected.sponsor ? `Sponsor ${selected.sponsor.id} · ${selected.sponsor.name}` : 'Root member'} · joined{' '}
                                        {selected.joinedAt}
                                    </p>
                                </div>
                                <Button variant="ghost" size="icon" aria-label="Close" onClick={() => visit({ member: undefined })}>
                                    <X className="size-4" />
                                </Button>
                            </CardHeader>
                            <CardContent className="grid gap-4 text-sm">
                                <StatusBadge status={selected.status} />
                                <dl className="divide-y">
                                    {[
                                        ['Email', `${selected.email}${selected.emailVerified ? ' ✓' : ' · not verified'}`],
                                        ['Phone', selected.phone ? `${selected.phone}${selected.phoneVerified ? ' ✓' : ''}` : '—'],
                                        [
                                            'Annual plan',
                                            selected.annualPlan === 'lump_sum'
                                                ? 'Lump sum'
                                                : selected.annualPlan === 'instalments'
                                                  ? 'Installments'
                                                  : '—',
                                        ],
                                        ['Whole team', `${selected.teamSize} members`],
                                        ['Last sign-in', selected.lastLoginAt ? new Date(selected.lastLoginAt).toLocaleString() : 'Never'],
                                    ].map(([k, v]) => (
                                        <div key={k} className="flex justify-between gap-4 py-2">
                                            <dt className="text-muted-foreground shrink-0">{k}</dt>
                                            {/* Long emails wrap inside the card instead of running out of it (test observation). */}
                                            <dd className="min-w-0 text-right font-medium break-all">{v}</dd>
                                        </div>
                                    ))}
                                </dl>
                                <div className="grid grid-cols-5 gap-1.5 text-center sm:gap-2">
                                    {[1, 2, 3, 4, 5].map((l) => (
                                        <div key={l} className="bg-muted rounded-md p-2">
                                            <div className="text-muted-foreground text-[11px]">L{l}</div>
                                            <div className="font-semibold tabular-nums">{selected.levels[l] ?? 0}</div>
                                        </div>
                                    ))}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button asChild>
                                        <Link href={`/admin/members/${selected.id}`}>Open Member 360</Link>
                                    </Button>
                                    <Button asChild variant="outline">
                                        <Link href={`/admin/genealogy?member=${selected.id}`}>
                                            <Network className="size-4" /> Open in genealogy
                                        </Link>
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
