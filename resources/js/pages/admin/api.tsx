import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Copy, ExternalLink, KeyRound, Webhook } from 'lucide-react';
import { useState } from 'react';

interface Key {
    id: number;
    name: string;
    prefix: string;
    scopes: string[];
    expiresAt: string | null;
    lastUsedAt: string | null;
    revokedAt: string | null;
    usable: boolean;
    calls: number;
    errors: number;
}
interface Endpoint {
    id: number;
    name: string;
    url: string;
    events: string[];
    includeContact: boolean;
    active: boolean;
    failingSince: string | null;
    sent: number;
    failed: number;
}
interface Props {
    tab: 'keys' | 'webhooks' | 'log';
    secret: { kind: string; name: string; value: string } | null;
    scopes: Record<string, string>;
    events: Record<string, string>;
    keys: Key[];
    endpoints: Endpoint[];
    deliveries: {
        id: number;
        endpoint: string;
        event: string;
        status: string;
        attempts: number;
        responseStatus: number | null;
        response: string | null;
        at: string;
    }[];
    log: { id: number; key: string; method: string; path: string; status: number; results: number; ip: string | null; created_at: string }[];
    docsUrl: string;
    specUrl: string;
}

const STATUS: Record<string, string> = { delivered: 'bg-emerald-700', pending: 'bg-slate-600', retrying: 'bg-amber-600', failed: 'bg-red-700' };

function Reason({
    label,
    onConfirm,
    variant = 'destructive',
}: {
    label: string;
    onConfirm: (reason: string) => void;
    variant?: 'destructive' | 'outline';
}) {
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    if (!open)
        return (
            <Button size="sm" variant="ghost" onClick={() => setOpen(true)}>
                {label}
            </Button>
        );
    return (
        <span className="flex flex-wrap gap-2">
            <Input
                aria-label="Reason"
                placeholder="Reason (kept in the audit log)"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                className="h-8 w-64"
            />
            <Button size="sm" variant={variant} disabled={reason.trim().length < 5} onClick={() => onConfirm(reason)}>
                {label}
            </Button>
        </span>
    );
}

/** A24 · API & webhooks. */
export default function AdminApi(p: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [copied, setCopied] = useState(false);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'API & webhooks', href: '/admin/api' },
            ]}
        >
            <Head title="API & webhooks" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">API & webhooks</h1>
                    <Badge variant="secondary">Screen A24</Badge>
                    <a
                        href={p.docsUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="text-primary inline-flex items-center gap-1 text-sm font-medium underline underline-offset-4"
                    >
                        Developer docs <ExternalLink className="size-3.5" />
                    </a>
                    <nav className="ml-auto flex gap-1 rounded-lg border p-1">
                        {(
                            [
                                ['keys', `API keys (${p.keys.filter((k) => k.usable).length})`],
                                ['webhooks', `Webhooks (${p.endpoints.length})`],
                                ['log', 'API calls'],
                            ] as const
                        ).map(([key, label]) => (
                            <Link
                                key={key}
                                href={`/admin/api?tab=${key}`}
                                className={cn(
                                    'rounded-md px-3 py-1.5 text-sm',
                                    p.tab === key ? 'bg-primary text-primary-foreground' : 'hover:bg-muted',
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
                {p.secret && (
                    <Card className="border-amber-300 bg-amber-50">
                        <CardContent className="grid gap-2 pt-5">
                            <p className="text-sm font-medium text-amber-950">
                                {p.secret.kind} for “{p.secret.name}”. Copy it now and keep it somewhere safe: it is shown only once.
                            </p>
                            <div className="flex gap-2">
                                <code className="flex-1 overflow-x-auto rounded-md border bg-white px-3 py-2 font-mono text-sm">
                                    {p.secret.value}
                                </code>
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        navigator.clipboard?.writeText(p.secret!.value).catch(() => undefined);
                                        setCopied(true);
                                    }}
                                >
                                    {copied ? <Check className="size-4" /> : <Copy className="size-4" />} {copied ? 'Copied' : 'Copy'}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}
                <InputError message={errors.key ?? errors.endpoint ?? errors.reason} />

                {p.tab === 'keys' && <Keys {...p} />}
                {p.tab === 'webhooks' && <Webhooks {...p} />}
                {p.tab === 'log' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Latest API calls</CardTitle>
                            <CardDescription>
                                Every call is logged with the key, the address asked for and the answer. Logs are kept for 90 days.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {p.log.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No calls yet.</p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground text-left text-xs uppercase">
                                        <tr>
                                            <th className="py-2">When</th>
                                            <th>Key</th>
                                            <th>Request</th>
                                            <th>Answer</th>
                                            <th>Records</th>
                                            <th>IP</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {p.log.map((r) => (
                                            <tr key={r.id}>
                                                <td className="py-2 whitespace-nowrap">{formatDateTime(r.created_at)}</td>
                                                <td>{r.key}</td>
                                                <td className="font-mono text-xs">
                                                    {r.method} {r.path}
                                                </td>
                                                <td>
                                                    <Badge className={r.status < 400 ? 'bg-emerald-700' : 'bg-red-700'}>{r.status}</Badge>
                                                </td>
                                                <td className="tabular-nums">{r.results}</td>
                                                <td className="text-muted-foreground text-xs">{r.ip}</td>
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

function Keys({ keys, scopes }: Props) {
    const [f, setF] = useState({ name: '', scopes: [] as string[], expires_on: '' });
    const toggle = (s: string) => setF({ ...f, scopes: f.scopes.includes(s) ? f.scopes.filter((x) => x !== s) : [...f.scopes, s] });

    return (
        <div className="grid gap-4 xl:grid-cols-[26rem_minmax(0,1fr)]">
            <Card className="content-start">
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        <KeyRound className="size-4" /> New API key
                    </CardTitle>
                    <CardDescription>One key per tool, with only the permissions it needs. Every v1 permission is read-only.</CardDescription>
                </CardHeader>
                <CardContent className="grid gap-3">
                    <label className="grid gap-1 text-sm font-medium">
                        Name (which tool uses it)
                        <Input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} placeholder="e.g. QuickBooks sync" />
                    </label>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">Permissions</legend>
                        {Object.entries(scopes).map(([k, label]) => (
                            <label key={k} className="flex items-start gap-2 text-sm">
                                <input type="checkbox" className="mt-1" checked={f.scopes.includes(k)} onChange={() => toggle(k)} />
                                <span>
                                    <span className="font-mono text-xs">{k}</span>
                                    <br />
                                    <span className="text-muted-foreground">{label}</span>
                                </span>
                            </label>
                        ))}
                    </fieldset>
                    <label className="grid gap-1 text-sm font-medium">
                        Expires on (recommended)
                        <input
                            type="date"
                            className="w-fit rounded-md border px-3 py-2"
                            value={f.expires_on}
                            onChange={(e) => setF({ ...f, expires_on: e.target.value })}
                        />
                    </label>
                    <Button
                        className="w-fit"
                        disabled={f.name.trim() === '' || f.scopes.length === 0}
                        onClick={() =>
                            router.post(
                                '/admin/api/keys',
                                { ...f, expires_on: f.expires_on || null },
                                { preserveScroll: true, onSuccess: () => setF({ name: '', scopes: [], expires_on: '' }) },
                            )
                        }
                    >
                        Create key
                    </Button>
                </CardContent>
            </Card>
            <div className="grid content-start gap-3">
                {keys.length === 0 && <p className="text-muted-foreground text-sm">No keys yet.</p>}
                {keys.map((k) => (
                    <Card key={k.id} className={cn(!k.usable && 'opacity-70')}>
                        <CardContent className="grid gap-2 pt-5">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">{k.name}</span>
                                <code className="text-muted-foreground text-xs">{k.prefix}</code>
                                <Badge className={cn('ml-auto', k.usable ? 'bg-emerald-700' : 'bg-slate-600')}>
                                    {k.revokedAt ? 'Revoked' : k.usable ? 'Active' : 'Expired'}
                                </Badge>
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {k.scopes.map((s) => (
                                    <Badge key={s} variant="outline" className="font-mono text-[11px]">
                                        {s}
                                    </Badge>
                                ))}
                            </div>
                            <p className="text-muted-foreground text-xs">
                                {k.calls} calls in 7 days{k.errors > 0 ? ` (${k.errors} errors)` : ''} · last used{' '}
                                {k.lastUsedAt ? formatDateTime(k.lastUsedAt) : 'never'}
                                {k.expiresAt && ` · expires ${formatDateTime(k.expiresAt)}`}
                                {k.revokedAt && ` · revoked ${formatDateTime(k.revokedAt)}`}
                            </p>
                            {k.usable && (
                                <Reason
                                    label="Revoke"
                                    onConfirm={(reason) => router.post(`/admin/api/keys/${k.id}/revoke`, { reason }, { preserveScroll: true })}
                                />
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>
        </div>
    );
}

function Webhooks({ endpoints, events, deliveries }: Props) {
    const blank = { name: '', url: '', events: [] as string[], include_contact: false, active: true };
    const [f, setF] = useState(blank);
    const [editing, setEditing] = useState<number | null>(null);
    const toggle = (e: string) => setF({ ...f, events: f.events.includes(e) ? f.events.filter((x) => x !== e) : [...f.events, e] });
    const save = () =>
        editing
            ? router.put(`/admin/api/endpoints/${editing}`, f, { preserveScroll: true, onSuccess: () => (setEditing(null), setF(blank)) })
            : router.post('/admin/api/endpoints', f, { preserveScroll: true, onSuccess: () => setF(blank) });

    return (
        <div className="grid gap-4">
            <div className="grid gap-4 xl:grid-cols-[26rem_minmax(0,1fr)]">
                <Card className="content-start">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Webhook className="size-4" /> {editing ? 'Edit endpoint' : 'New endpoint'}
                        </CardTitle>
                        <CardDescription>
                            CNG sends a signed POST to this address when the chosen events happen, retrying for about 9 hours if it is down.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3">
                        <label className="grid gap-1 text-sm font-medium">
                            Name
                            <Input
                                value={f.name}
                                onChange={(e) => setF({ ...f, name: e.target.value })}
                                placeholder="e.g. Zapier: new members to CRM"
                            />
                        </label>
                        <label className="grid gap-1 text-sm font-medium">
                            Address (https)
                            <Input
                                value={f.url}
                                onChange={(e) => setF({ ...f, url: e.target.value })}
                                placeholder="https://hooks.zapier.com/hooks/catch/…"
                            />
                        </label>
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">Events</legend>
                            {Object.entries(events).map(([k, label]) => (
                                <label key={k} className="flex items-start gap-2 text-sm">
                                    <input type="checkbox" className="mt-1" checked={f.events.includes(k)} onChange={() => toggle(k)} />
                                    <span>
                                        <span className="font-mono text-xs">{k}</span>
                                        <br />
                                        <span className="text-muted-foreground">{label}</span>
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={f.include_contact}
                                onChange={(e) => setF({ ...f, include_contact: e.target.checked })}
                            />
                            <span>Include the member&apos;s email and mobile (only for a CRM or email tool CNG controls)</span>
                        </label>
                        {editing && (
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={f.active} onChange={(e) => setF({ ...f, active: e.target.checked })} /> Active
                            </label>
                        )}
                        <div className="flex gap-2">
                            <Button disabled={f.name.trim() === '' || f.url.trim() === '' || f.events.length === 0} onClick={save}>
                                {editing ? 'Save' : 'Add endpoint'}
                            </Button>
                            {editing && (
                                <Button variant="ghost" onClick={() => (setEditing(null), setF(blank))}>
                                    Cancel
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>
                <div className="grid content-start gap-3">
                    {endpoints.length === 0 && <p className="text-muted-foreground text-sm">No endpoints yet.</p>}
                    {endpoints.map((e) => (
                        <Card key={e.id}>
                            <CardContent className="grid gap-2 pt-5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium">{e.name}</span>
                                    {e.includeContact && <Badge variant="outline">contact details</Badge>}
                                    <Badge className={cn('ml-auto', !e.active ? 'bg-slate-600' : e.failingSince ? 'bg-red-700' : 'bg-emerald-700')}>
                                        {!e.active ? 'Paused' : e.failingSince ? 'Failing' : 'Active'}
                                    </Badge>
                                </div>
                                <code className="text-muted-foreground truncate text-xs">{e.url}</code>
                                <div className="flex flex-wrap gap-1">
                                    {e.events.map((x) => (
                                        <Badge key={x} variant="outline" className="font-mono text-[11px]">
                                            {x}
                                        </Badge>
                                    ))}
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    {e.sent} sent in 7 days{e.failed > 0 ? `, ${e.failed} failed` : ''}
                                    {e.failingSince && ` · failing since ${formatDateTime(e.failingSince)}`}
                                </p>
                                <div className="flex flex-wrap items-center gap-1">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`/admin/api/endpoints/${e.id}/test`, {}, { preserveScroll: true })}
                                    >
                                        Send test event
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => {
                                            setEditing(e.id);
                                            setF({ name: e.name, url: e.url, events: e.events, include_contact: e.includeContact, active: e.active });
                                        }}
                                    >
                                        Edit
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => router.post(`/admin/api/endpoints/${e.id}/rotate`, {}, { preserveScroll: true })}
                                    >
                                        New signing secret
                                    </Button>
                                    <Reason
                                        label="Remove"
                                        onConfirm={(reason) =>
                                            router.delete(`/admin/api/endpoints/${e.id}`, { data: { reason }, preserveScroll: true })
                                        }
                                    />
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Latest deliveries</CardTitle>
                    <CardDescription>
                        A delivery that never succeeded can be sent again. It keeps its event id, so the receiving tool can ignore duplicates.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {deliveries.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Nothing sent yet.</p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {deliveries.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center gap-3 py-2">
                                    <code className="font-mono text-xs">{d.event}</code>
                                    <span className="text-muted-foreground">{d.endpoint}</span>
                                    <span className="text-muted-foreground text-xs">
                                        {formatDateTime(d.at)} · {d.attempts} {d.attempts === 1 ? 'try' : 'tries'}
                                        {d.responseStatus !== null && ` · HTTP ${d.responseStatus}`}
                                    </span>
                                    <Badge className={cn('ml-auto', STATUS[d.status])}>{readable(d.status)}</Badge>
                                    {d.status === 'failed' && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => router.post(`/admin/api/deliveries/${d.id}/resend`, {}, { preserveScroll: true })}
                                        >
                                            Send again
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
