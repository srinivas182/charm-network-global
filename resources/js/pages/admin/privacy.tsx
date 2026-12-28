import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Clock } from 'lucide-react';
import { useState } from 'react';

interface Req {
    id: number;
    reference: string;
    type: 'export' | 'delete';
    status: 'received' | 'completed' | 'denied';
    jurisdiction: 'ccpa' | 'uk_gdpr';
    verifiedBy: string;
    person: { name: string; email: string; memberId: number | null } | null;
    receivedAt: string | null;
    dueOn: string;
    daysLeft: number;
    extended: boolean;
    response: string | null;
    handledBy: string | null;
    completedAt: string | null;
    blockers: { hard: boolean; text: string }[];
}

interface Props {
    filter: 'open' | 'closed';
    requests: Req[];
    kept: string[];
    counts: { open: number; overdue: number };
    retention: { policy: { label: string; days: number | null; always: boolean }[]; lastRun: { at: string; counts: Record<string, number> } | null };
}

const law = { ccpa: 'CCPA · 45 days', uk_gdpr: 'UK GDPR · 1 month' } as const;

/** A13 · Privacy requests. */
export default function Privacy({ filter, requests, kept, counts, retention }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [memberId, setMemberId] = useState('');
    const [type, setType] = useState<'export' | 'delete'>('export');

    return (
        <AppLayout breadcrumbs={[{ title: 'Privacy requests', href: '/admin/privacy' }]}>
            <Head title="Privacy requests" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Privacy requests</h1>
                    <p className="text-muted-foreground text-sm">
                        Copies are produced automatically once the member confirms with a code. Deletions wait for you. {counts.open} open
                        {counts.overdue > 0 && <span className="font-semibold text-red-700"> · {counts.overdue} overdue</span>}.
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex gap-1">
                        {(['open', 'closed'] as const).map((f) => (
                            <Button key={f} size="sm" variant={filter === f ? 'default' : 'outline'} asChild>
                                <Link href={`/admin/privacy?filter=${f}`}>{f === 'open' ? 'Open' : 'Answered'}</Link>
                            </Button>
                        ))}
                    </div>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">Request by email or phone?</span>
                        <Input
                            className="h-9 w-32"
                            placeholder="Member #"
                            value={memberId}
                            onChange={(e) => setMemberId(e.target.value.replace(/\D/g, ''))}
                        />
                        <select
                            className="border-input bg-background h-9 rounded-md border px-2"
                            value={type}
                            onChange={(e) => setType(e.target.value as 'export' | 'delete')}
                        >
                            <option value="export">Copy</option>
                            <option value="delete">Deletion</option>
                        </select>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={!memberId}
                            onClick={() =>
                                router.post(
                                    '/admin/privacy',
                                    { member_id: Number(memberId), type },
                                    { preserveScroll: true, onSuccess: () => setMemberId('') },
                                )
                            }
                        >
                            Log request
                        </Button>
                    </div>
                </div>
                <InputError message={errors.member_id ?? errors.type} />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">How long personal data is kept</CardTitle>
                        <CardDescription>
                            Cleaned every night at 03:15 New York time. Legal record periods stay off until CNG's counsel confirms them (set in
                            config/cng-retention.php).
                            {retention.lastRun && ` Last run ${formatDateTime(retention.lastRun.at)}.`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            {retention.policy.map((p) => (
                                <p key={p.label} className="flex justify-between gap-2 border-t py-1">
                                    <span>{p.label}</span>
                                    <span className={cn(p.days === null && !p.always ? 'text-muted-foreground' : 'font-medium')}>
                                        {p.always ? 'until the download expires' : p.days === null ? 'kept (to be confirmed)' : `${p.days} days`}
                                    </span>
                                </p>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                {requests.length === 0 && <p className="text-muted-foreground text-sm">No requests here.</p>}
                {requests.map((r) => (
                    <RequestCard key={r.id} r={r} kept={kept} errors={errors} />
                ))}
            </div>
        </AppLayout>
    );
}

function RequestCard({ r, kept, errors }: { r: Req; kept: string[]; errors: Record<string, string> }) {
    const [mode, setMode] = useState<'complete' | 'deny' | 'extend' | null>(null);
    const [text, setText] = useState('');
    const [accept, setAccept] = useState(false);
    const open = r.status === 'received';
    const hard = r.blockers.some((b) => b.hard);

    return (
        <Card className={cn(open && r.daysLeft < 0 && 'border-red-300')}>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2">
                <div>
                    <CardTitle className="flex flex-wrap items-center gap-2 text-base">
                        {r.type === 'export' ? 'Copy of data' : 'Deletion'} · {r.reference}
                        <Badge variant="outline">{law[r.jurisdiction]}</Badge>
                        {!open && <Badge variant="outline">{readable(r.status)}</Badge>}
                    </CardTitle>
                    <CardDescription>
                        {r.person
                            ? `${r.person.name} · ${r.person.email}${r.person.memberId ? ` · member #${r.person.memberId}` : ''}`
                            : 'Account removed'}{' '}
                        · received {formatDateTime(r.receivedAt)} · identity checked by {r.verifiedBy.replace('_', ' ')}
                    </CardDescription>
                </div>
                {open && (
                    <p
                        className={cn(
                            'flex items-center gap-1 text-sm',
                            r.daysLeft < 0 ? 'font-semibold text-red-700' : r.daysLeft <= 7 ? 'text-amber-700' : 'text-muted-foreground',
                        )}
                    >
                        <Clock className="size-4" /> Due {formatDate(r.dueOn)} (
                        {r.daysLeft < 0
                            ? `${-r.daysLeft} day${r.daysLeft === -1 ? '' : 's'} late`
                            : `${r.daysLeft} day${r.daysLeft === 1 ? '' : 's'} left`}
                        ){r.extended && ' · extended'}
                    </p>
                )}
            </CardHeader>
            <CardContent className="grid gap-3 text-sm">
                {!open && r.response && (
                    <p>
                        {r.response}{' '}
                        <span className="text-muted-foreground">
                            ({r.handledBy ?? 'automatic'}, {formatDateTime(r.completedAt)})
                        </span>
                    </p>
                )}
                {open && r.type === 'delete' && (
                    <>
                        {r.blockers.map((b) => (
                            <p key={b.text} className={cn('flex gap-2', b.hard ? 'text-red-700' : 'text-amber-800')}>
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" /> {b.hard && <strong>Must fix:</strong>} {b.text}
                            </p>
                        ))}
                        <div className="bg-muted/40 rounded-md p-3 text-xs">
                            <p className="font-medium">Kept after deletion (legal exceptions):</p>
                            {kept.map((k) => (
                                <p key={k}>• {k}</p>
                            ))}
                        </div>
                    </>
                )}
                {open && mode === null && (
                    <div className="flex flex-wrap gap-2">
                        {r.type === 'delete' && (
                            <Button size="sm" variant="destructive" disabled={hard} onClick={() => setMode('complete')}>
                                Delete personal data…
                            </Button>
                        )}
                        <Button size="sm" variant="outline" onClick={() => setMode('deny')}>
                            Deny with reason…
                        </Button>
                        {!r.extended && (
                            <Button size="sm" variant="ghost" onClick={() => setMode('extend')}>
                                Extend once…
                            </Button>
                        )}
                    </div>
                )}
                {open && mode !== null && (
                    <div className="grid gap-2 rounded-lg border p-3">
                        <textarea
                            rows={3}
                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                            placeholder={
                                mode === 'extend'
                                    ? 'Why more time is needed (tell the member this too)'
                                    : mode === 'deny'
                                      ? 'Why the request is refused, e.g. identity could not be confirmed'
                                      : 'What you tell the member, e.g. what was deleted and what is kept by law'
                            }
                            value={text}
                            onChange={(e) => setText(e.target.value)}
                        />
                        {mode === 'complete' && r.blockers.length > 0 && (
                            <label className="flex items-center gap-2 text-xs">
                                <input type="checkbox" checked={accept} onChange={(e) => setAccept(e.target.checked)} /> I have read the warnings
                                above.
                            </label>
                        )}
                        <InputError message={errors.response ?? errors.reason} />
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                variant={mode === 'complete' ? 'destructive' : 'default'}
                                disabled={text.trim().length < 10}
                                onClick={() =>
                                    router.post(
                                        `/admin/privacy/${r.id}/${mode}`,
                                        mode === 'extend' ? { reason: text } : { response: text, accept_warnings: accept },
                                        { preserveScroll: true, onSuccess: () => setMode(null) },
                                    )
                                }
                            >
                                {mode === 'complete' ? 'Delete now' : mode === 'deny' ? 'Send answer' : 'Extend'}
                            </Button>
                            <Button size="sm" variant="ghost" onClick={() => setMode(null)}>
                                Cancel
                            </Button>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
