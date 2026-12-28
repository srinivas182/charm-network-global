import StatusBadge from '@/components/cng/status-badge';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type MemberStatus, type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Network, Pin, PinOff, ShieldAlert } from 'lucide-react';
import { type ReactNode, useState } from 'react';

type Tab = 'summary' | 'orders' | 'clothing' | 'commissions' | 'wallet' | 'compliance' | 'risk' | 'notes' | 'activity';

interface Header {
    id: number;
    name: string;
    username: string | null;
    status: MemberStatus;
    joinedAt: string;
    activatedAt: string | null;
    sponsor: { id: number; name: string } | null;
    cycle: { number: number; startsOn: string; endsOn: string; cpRank: number | null; clothing: string } | null;
    restartDeadline: string | null;
    openRiskCases: number;
    pinnedNotes: string[];
}

const TAB_LABELS: Record<Tab, string> = {
    summary: 'Summary',
    orders: 'Books & auto-ship',
    clothing: 'Clothing',
    commissions: 'Commissions',
    wallet: 'Wallet & payouts',
    compliance: 'Tax, ID & agreements',
    risk: 'Risk',
    notes: 'Notes',
    activity: 'Activity',
};

/* eslint-disable @typescript-eslint/no-explicit-any */
type Data = Record<string, any>;

function Table({ head, rows, empty = 'Nothing yet.' }: { head: string[]; rows: ReactNode[][]; empty?: string }) {
    if (rows.length === 0) {
        return <p className="text-muted-foreground p-4 text-sm">{empty}</p>;
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <thead className="text-muted-foreground border-y text-left text-xs">
                    <tr>
                        {head.map((h) => (
                            <th key={h} className="px-4 py-2 font-medium">
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r, i) => (
                        <tr key={i} className="border-b align-top last:border-0">
                            {r.map((c, j) => (
                                <td key={j} className="px-4 py-2">
                                    {c}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Facts({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            {items.map(([k, v]) => (
                <div key={k} className="flex justify-between gap-3 border-b py-1.5">
                    <dt className="text-muted-foreground">{k}</dt>
                    <dd className="text-right font-medium">{v}</dd>
                </div>
            ))}
        </dl>
    );
}

function Summary({ d }: { d: Data }) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Money</CardTitle>
                </CardHeader>
                <CardContent>
                    <Facts
                        items={[
                            ['Earned (all time)', d.money.earned],
                            ['Available', d.money.available],
                            ['In the 13-day hold', d.money.held],
                            ['Paid out', d.money.paidOut],
                        ]}
                    />
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Account</CardTitle>
                </CardHeader>
                <CardContent>
                    <Facts
                        items={[
                            ['Email', `${d.contact.email}${d.contact.emailVerified ? ' · verified' : ''}`],
                            ['Phone', d.contact.phoneVerified ? 'Verified' : 'Not verified'],
                            ['Last sign-in', d.contact.lastLoginAt ? formatDateTime(d.contact.lastLoginAt) : 'Never'],
                            ['Annual plan', d.annualPlan === 'instalments' ? 'Installments' : d.annualPlan === 'lump_sum' ? 'Paid once' : '—'],
                            [
                                'Auto-ship',
                                d.autoship ? `${readable(d.autoship.status as string)} · next ${formatDate(d.autoship.nextChargeOn)}` : 'None',
                            ],
                            ['Team', `${d.team.directs} personal · ${d.team.size} in total`],
                        ]}
                    />
                </CardContent>
            </Card>
            <Card className="lg:col-span-2">
                <CardHeader>
                    <CardTitle className="text-base">Recent cycles</CardTitle>
                </CardHeader>
                <CardContent className="p-0">
                    <Table
                        head={['Cycle', 'Dates', 'Books', 'Own clothing', 'CP rank', 'Status']}
                        rows={(d.cycles as Data[]).map((c) => [
                            `#${c.number}`,
                            `${formatDate(c.startsOn)} – ${formatDate(c.endsOn)}`,
                            c.books ? 'Bought' : <span className="text-amber-700">Not bought</span>,
                            c.clothing,
                            c.cpRank ? `CP${c.cpRank}` : '—',
                            c.closed ? 'Closed (ended)' : 'Current cycle (open)',
                        ])}
                    />
                </CardContent>
            </Card>
        </div>
    );
}

function Commissions({ d, memberId }: { d: Data; memberId: number }) {
    const kinds = Object.entries(d.kinds as Record<string, number>);
    const go = (params: Record<string, string | number | undefined>) =>
        router.get(`/admin/members/${memberId}`, { tab: 'commissions', ...params }, { preserveScroll: true });

    return (
        <Card>
            <CardHeader className="flex-row flex-wrap items-center gap-2 space-y-0">
                <CardTitle className="mr-auto text-base">Commission lines ({d.total})</CardTitle>
                <Button size="sm" variant={d.kind === null ? 'default' : 'outline'} onClick={() => go({})}>
                    all
                </Button>
                {kinds.map(([k, n]) => (
                    <Button key={k} size="sm" variant={d.kind === k ? 'default' : 'outline'} onClick={() => go({ kind: k })}>
                        {k.replace('_', ' ')} ({n})
                    </Button>
                ))}
            </CardHeader>
            <CardContent className="p-0">
                <Table
                    head={['Earned', 'Kind', 'Level', 'Order', 'Why', 'Net', 'Releases']}
                    rows={(d.entries as Data[]).map((e) => [
                        formatDateTime(e.earnedAt),
                        e.kind,
                        e.level ?? '—',
                        e.source ?? '—',
                        <span key="w" className="block max-w-md text-xs">
                            {e.detail}
                            <span className="text-muted-foreground block">
                                {e.rule} · plan {e.plan}
                            </span>
                        </span>,
                        <span key="n" className={cn('tabular-nums', e.netCents < 0 && 'text-red-700')}>
                            {e.net}
                        </span>,
                        formatDate(e.releaseAt),
                    ])}
                />
                {d.lastPage > 1 && (
                    <div className="flex items-center gap-2 p-3 text-sm">
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={d.page <= 1}
                            onClick={() => go({ kind: d.kind ?? undefined, page: d.page - 1 })}
                        >
                            Previous
                        </Button>
                        <span>
                            Page {d.page} of {d.lastPage}
                        </span>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={d.page >= d.lastPage}
                            onClick={() => go({ kind: d.kind ?? undefined, page: d.page + 1 })}
                        >
                            Next
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function Notes({ d, memberId }: { d: Data; memberId: number }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [body, setBody] = useState('');
    const [pinned, setPinned] = useState(false);

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Staff notes</CardTitle>
                    <CardDescription>Only staff see notes. Pinned notes show at the top of every tab.</CardDescription>
                </CardHeader>
                <CardContent>
                    {(d.notes as Data[]).length === 0 ? (
                        <p className="text-muted-foreground text-sm">No notes yet.</p>
                    ) : (
                        <ul className="grid gap-3">
                            {(d.notes as Data[]).map((n) => (
                                <li key={n.id} className={cn('rounded-lg border p-3 text-sm', n.pinned && 'border-amber-300 bg-amber-50')}>
                                    <p className="whitespace-pre-line">{n.body}</p>
                                    <div className="text-muted-foreground mt-2 flex items-center gap-2 text-xs">
                                        {n.author} · {formatDateTime(n.at)}
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="ml-auto h-7"
                                            onClick={() =>
                                                router.put(
                                                    `/admin/members/${memberId}/notes/${n.id}`,
                                                    { pinned: !n.pinned },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {n.pinned ? <PinOff className="size-3.5" /> : <Pin className="size-3.5" />} {n.pinned ? 'Unpin' : 'Pin'}
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
            <Card className="content-start">
                <CardHeader>
                    <CardTitle className="text-base">Add a note</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-2">
                    <label htmlFor="note" className="sr-only">
                        Note
                    </label>
                    <textarea
                        id="note"
                        rows={5}
                        className="rounded-md border p-2 text-sm"
                        placeholder="e.g. Called about the late book; Lulu reprint ordered."
                        value={body}
                        onChange={(e) => setBody(e.target.value)}
                    />
                    <InputError message={errors.body} />
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={pinned} onChange={(e) => setPinned(e.target.checked)} /> Pin to the top
                    </label>
                    <Button
                        disabled={body.trim().length < 3}
                        onClick={() =>
                            router.post(
                                `/admin/members/${memberId}/notes`,
                                { body, pinned },
                                { preserveScroll: true, onSuccess: () => (setBody(''), setPinned(false)) },
                            )
                        }
                    >
                        Save note
                    </Button>
                </CardContent>
            </Card>
        </div>
    );
}

function TabBody({ tab, d, memberId }: { tab: Tab; d: Data; memberId: number }) {
    switch (tab) {
        case 'summary':
            return <Summary d={d} />;
        case 'commissions':
            return <Commissions d={d} memberId={memberId} />;
        case 'notes':
            return <Notes d={d} memberId={memberId} />;
        case 'orders':
            return (
                <div className="grid gap-4">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Auto-ship</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {d.subscription ? (
                                <Facts
                                    items={[
                                        ['Status', d.subscription.status],
                                        ['Next charge', formatDate(d.subscription.nextChargeOn)],
                                        ['Failed attempts', d.subscription.failedAttempts],
                                        ['Next retry', d.subscription.nextRetryOn ? formatDate(d.subscription.nextRetryOn) : '—'],
                                        ['Skipped until', d.subscription.skipUntil ? formatDate(d.subscription.skipUntil) : '—'],
                                    ]}
                                />
                            ) : (
                                <p className="text-muted-foreground text-sm">No auto-ship.</p>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Books orders</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table
                                head={['Date', 'Order', 'Type', 'Books', 'Total', 'Payment', 'Printing']}
                                rows={(d.orders as Data[]).map((o) => [
                                    o.at ? formatDateTime(o.at) : '—',
                                    <Link key="o" href={`/admin/books-orders?q=${o.reference}`} className="underline-offset-4 hover:underline">
                                        {o.reference}
                                    </Link>,
                                    o.source,
                                    o.books,
                                    o.total,
                                    readable(o.status as string),
                                    o.fulfilment ?? '—',
                                ])}
                            />
                        </CardContent>
                    </Card>
                </div>
            );
        case 'clothing':
            return (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Shopify clothing orders</CardTitle>
                        <CardDescription>Their own purchases and orders credited to them.</CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table
                            head={['Date', 'Order', 'Whose', 'Credited by', 'Volume', 'Refunded', 'Status']}
                            rows={(d.orders as Data[]).map((o) => [
                                formatDateTime(o.at),
                                o.name,
                                o.own ? 'Own purchase' : 'Customer',
                                o.attribution.replace('_', ' '),
                                o.volume,
                                o.refunded,
                                readable(o.status as string),
                            ])}
                        />
                    </CardContent>
                </Card>
            );
        case 'wallet':
            return (
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Balances</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Facts
                                items={[
                                    ['Available', d.available],
                                    ['In the 13-day hold', d.held],
                                    ['Next release', d.nextRelease ? `${d.nextRelease.amount} on ${formatDate(d.nextRelease.at)}` : '—'],
                                    ['Paid out', d.paidOut],
                                    ['Payout account', d.account ? `${d.account.provider} · confirmed ${formatDate(d.account.confirmedAt)}` : 'None'],
                                ]}
                            />
                            {d.frozen && (
                                <p className="mt-3 text-sm text-red-700">
                                    Withdrawals are frozen: the released balance is negative after a clawback.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Why not paid?</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {(d.blockers as string[]).length === 0 ? (
                                <p className="text-sm text-emerald-700">Nothing is stopping the next payout.</p>
                            ) : (
                                <ul className="list-disc pl-5 text-sm">
                                    {(d.blockers as string[]).map((b) => (
                                        <li key={b}>{b}</li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base">Payouts</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table
                                head={['Date', 'Amount', 'Status', 'Problem']}
                                rows={(d.payouts as Data[]).map((p) => [
                                    formatDateTime(p.at),
                                    p.amount,
                                    readable(p.status as string),
                                    p.failure ?? '—',
                                ])}
                            />
                        </CardContent>
                    </Card>
                </div>
            );
        case 'compliance':
            return (
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Tax forms</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table
                                head={['Form', 'Name', 'Tax number', 'Status', 'Signed']}
                                rows={(d.taxForms as Data[]).map((t) => [
                                    t.form,
                                    t.legalName,
                                    t.tin,
                                    readable(t.status as string),
                                    t.signedAt ? formatDate(t.signedAt) : '—',
                                ])}
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">ID checks (KYC)</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table
                                head={['Document', 'Status', 'Sent', 'Reviewed']}
                                rows={(d.kyc as Data[]).map((k) => [
                                    k.document,
                                    readable(k.status as string),
                                    formatDate(k.submittedAt),
                                    k.reviewedAt ? formatDate(k.reviewedAt) : '—',
                                ])}
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Agreements accepted</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table
                                head={['Document', 'Version', 'When']}
                                rows={(d.agreements as Data[]).map((a) => [a.document.replaceAll('_', ' '), a.version, formatDateTime(a.at)])}
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Overrides</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <Table
                                head={['Type', 'Reason', 'Expires', 'Set']}
                                rows={(d.overrides as Data[]).map((o) => [
                                    `${o.type}${o.revoked ? ' (revoked)' : ''}`,
                                    o.reason,
                                    o.expiresAt ? formatDate(o.expiresAt) : '—',
                                    formatDate(o.at),
                                ])}
                            />
                        </CardContent>
                    </Card>
                </div>
            );
        case 'risk':
            return (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Risk cases</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <Table
                            head={['Case', 'What was found', 'Status', 'Last seen']}
                            empty="No risk cases."
                            rows={(d.cases as Data[]).map((c) => [
                                <Link key="c" href={`/admin/risk/cases/${c.id}`} className="font-medium underline-offset-4 hover:underline">
                                    #{c.id} · {c.rule}
                                </Link>,
                                c.summary,
                                `${readable(c.status as string)}${c.hold ? ' · payouts held' : ''}`,
                                formatDateTime(c.lastSeen),
                            ])}
                        />
                    </CardContent>
                </Card>
            );
        case 'activity':
            return (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Activity</CardTitle>
                        <CardDescription>Staff actions, messages the platform sent, and support tickets, newest first.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {(d.events as Data[]).length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nothing yet.</p>
                        ) : (
                            <ol className="grid gap-2 text-sm">
                                {(d.events as Data[]).map((e, i) => (
                                    <li key={i} className="grid gap-0.5 border-b pb-2 sm:grid-cols-[11rem_6rem_1fr]">
                                        <span className="text-muted-foreground">{formatDateTime(e.at)}</span>
                                        <Badge variant="outline" className="w-fit">
                                            {e.type}
                                        </Badge>
                                        <span>
                                            <span className="font-medium">{e.title}</span> · {e.by}
                                            {e.detail && <span className="text-muted-foreground block text-xs">{e.detail}</span>}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </CardContent>
                </Card>
            );
    }
}

/** A2 · Member 360. */
export default function Member360({
    member: m,
    tabs,
    tab,
    data,
    canSeeGenealogy,
}: {
    member: Header;
    tabs: Tab[];
    tab: Tab;
    data: Data;
    canSeeGenealogy: boolean;
}) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Members', href: '/admin/members' },
                { title: `${m.name} #${m.id}`, href: `/admin/members/${m.id}` },
            ]}
        >
            <Head title={`${m.name} #${m.id}`} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {m.name} <span className="text-muted-foreground font-normal">#{m.id}</span>
                    </h1>
                    <StatusBadge status={m.status} />
                    {m.openRiskCases > 0 && (
                        <Link href={`/admin/members/${m.id}?tab=risk`}>
                            <Badge className="bg-red-700">
                                <ShieldAlert className="size-3" /> {m.openRiskCases} open risk case{m.openRiskCases > 1 ? 's' : ''}
                            </Badge>
                        </Link>
                    )}
                    {canSeeGenealogy && (
                        <Link
                            href={`/admin/genealogy?member=${m.id}`}
                            className="ml-auto inline-flex items-center gap-1 text-sm underline underline-offset-4"
                        >
                            <Network className="size-4" aria-hidden /> Genealogy
                        </Link>
                    )}
                </div>
                <p className="text-muted-foreground text-sm">
                    {m.username && `/${m.username} · `}Joined {formatDate(m.joinedAt)}
                    {m.sponsor && (
                        <>
                            {' · Sponsor '}
                            <Link href={`/admin/members/${m.sponsor.id}`} className="underline underline-offset-4">
                                {m.sponsor.name} #{m.sponsor.id}
                            </Link>
                        </>
                    )}
                    {m.cycle &&
                        ` · Cycle #${m.cycle.number}: ${formatDate(m.cycle.startsOn)} – ${formatDate(m.cycle.endsOn)}${m.cycle.cpRank ? ` · CP${m.cycle.cpRank}` : ''}`}
                    {m.restartDeadline && <span className="text-amber-700"> · Restart by {formatDate(m.restartDeadline)}</span>}
                </p>
                {m.pinnedNotes.map((n, i) => (
                    <p key={i} className="flex gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-950">
                        <Pin className="mt-0.5 size-3.5 shrink-0" aria-hidden /> {n}
                    </p>
                ))}
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <nav aria-label="Member sections" className="flex flex-wrap gap-1 border-b">
                    {tabs.map((t) => (
                        <Link
                            key={t}
                            href={`/admin/members/${m.id}?tab=${t}`}
                            preserveScroll
                            aria-current={t === tab ? 'page' : undefined}
                            className={cn(
                                '-mb-px border-b-2 px-3 py-2 text-sm',
                                t === tab
                                    ? 'border-primary text-primary font-medium'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {TAB_LABELS[t]}
                        </Link>
                    ))}
                </nav>

                <TabBody tab={tab} d={data} memberId={m.id} />
            </div>
        </AppLayout>
    );
}
