import Pager, { type Paginated } from '@/components/cng/pager';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/types/commerce';
import { Head, router } from '@inertiajs/react';
import { Download, Search, X } from 'lucide-react';
import { Fragment, useState } from 'react';

interface Entry {
    id: number;
    at: string;
    action: string;
    actor: string;
    actorId: number | null;
    target: string | null;
    reason: string | null;
    meta: Record<string, unknown> | null;
    ip: string | null;
}

interface Filters {
    q: string;
    group: string;
    actor: string;
    from: string;
    to: string;
}

/** A16 · Audit log. */
export default function AuditLogPage({ filters, entries, groups }: { filters: Filters; entries: Paginated<Entry>; groups: string[] }) {
    const [f, setF] = useState<Filters>(filters);
    const [open, setOpen] = useState<number | null>(null);
    const query = new URLSearchParams(Object.entries(f).filter(([, v]) => v !== '')).toString();

    return (
        <AppLayout breadcrumbs={[{ title: 'Audit log', href: '/admin/audit-log' }]}>
            <Head title="Audit log" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Audit log</h1>
                        <p className="text-muted-foreground text-sm">
                            Every admin action and security event. Entries can never be changed or deleted.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={`/admin/audit-log/export${query ? `?${query}` : ''}`}>
                            <Download className="size-4" /> Export CSV
                        </a>
                    </Button>
                </div>

                <form
                    className="grid gap-2 sm:grid-cols-[1fr_10rem_8rem_9rem_9rem_auto]"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/audit-log', Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '')), { preserveState: true });
                    }}
                >
                    <Input placeholder="Search action, reason, or record id" value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} />
                    <select
                        className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                        value={f.group}
                        onChange={(e) => setF({ ...f, group: e.target.value })}
                    >
                        <option value="">All areas</option>
                        {groups.map((g) => (
                            <option key={g} value={g}>
                                {g}
                            </option>
                        ))}
                    </select>
                    <Input placeholder="User id" value={f.actor} onChange={(e) => setF({ ...f, actor: e.target.value.replace(/\D/g, '') })} />
                    <Input type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} aria-label="From" />
                    <Input type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} aria-label="To" />
                    <Button type="submit" variant="outline">
                        <Search className="size-4" /> Filter
                    </Button>
                    {Object.values(f).some((v) => v) && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setF(Object.fromEntries(Object.keys(f).map((k) => [k, ''])) as unknown as Filters);
                                router.get('/admin/audit-log');
                            }}
                        >
                            <X className="size-4" /> Clear
                        </Button>
                    )}
                </form>

                <Card>
                    <CardContent className="pt-4">
                        {entries.data.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No entries match.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[900px] text-sm [&_td]:pr-4 [&_th]:pr-4">
                                    <thead className="text-muted-foreground text-left text-xs">
                                        <tr>
                                            <th className="py-1">When</th>
                                            <th>Action</th>
                                            <th>By</th>
                                            <th>On</th>
                                            <th>Reason</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {entries.data.map((e) => (
                                            <Fragment key={e.id}>
                                                <tr
                                                    className="hover:bg-muted/40 cursor-pointer border-t align-top"
                                                    onClick={() => setOpen(open === e.id ? null : e.id)}
                                                >
                                                    <td className="py-1.5 text-xs whitespace-nowrap">{formatDateTime(e.at)}</td>
                                                    <td className="font-mono text-xs whitespace-nowrap">{e.action}</td>
                                                    <td className="whitespace-nowrap">
                                                        {e.actor}
                                                        {e.actorId !== null && <span className="text-muted-foreground"> #{e.actorId}</span>}
                                                    </td>
                                                    <td className="text-xs">{e.target}</td>
                                                    <td className="max-w-xs truncate text-xs">{e.reason}</td>
                                                </tr>
                                                {open === e.id && (
                                                    <tr className="bg-muted/30">
                                                        <td colSpan={5} className="p-3">
                                                            <pre className="overflow-x-auto text-xs whitespace-pre-wrap">
                                                                {JSON.stringify({ reason: e.reason, details: e.meta, ip: e.ip }, null, 2)}
                                                            </pre>
                                                        </td>
                                                    </tr>
                                                )}
                                            </Fragment>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <Pager page={entries} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
