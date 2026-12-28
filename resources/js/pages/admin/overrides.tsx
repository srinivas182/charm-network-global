import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { statusLabel as readable } from '@/lib/status-label';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';

type OverrideType = 'extend_restart' | 'keep_position' | 'waive_instalment';

interface Props {
    member: {
        id: number;
        name: string;
        status: string;
        restartDeadline: string | null;
        dueFees: { id: number; sequence: number; dueOn: string; cents: number }[];
    } | null;
    search: string;
    overrides: {
        id: number;
        member: { id: number; name: string };
        type: OverrideType;
        details: Record<string, string | number> | null;
        reason: string;
        expiresAt: string | null;
        by: string;
        at: string | null;
        active: boolean;
    }[];
}

const types: Record<OverrideType, { label: string; note: string }> = {
    extend_restart: { label: 'Extend restart window', note: 'Give a forfeiting member more time to buy back in.' },
    keep_position: { label: 'Keep position', note: 'Stop the forfeit of this position until the expiry date.' },
    waive_instalment: { label: 'Waive an installment', note: 'Mark one annual-fee installment as waived.' },
};

/** A9 · Member overrides. */
export default function Overrides({ member, search, overrides }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [q, setQ] = useState(search);
    const [type, setType] = useState<OverrideType>('extend_restart');
    const [until, setUntil] = useState('');
    const [feeId, setFeeId] = useState('');
    const [expires, setExpires] = useState('');
    const [reason, setReason] = useState('');
    const [revoking, setRevoking] = useState<number | null>(null);
    const [revokeReason, setRevokeReason] = useState('');

    const needsExpiry = type === 'keep_position';

    return (
        <AppLayout breadcrumbs={[{ title: 'Overrides', href: '/admin/overrides' }]}>
            <Head title="Overrides" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Member overrides</h1>
                    <p className="text-muted-foreground text-sm">
                        Every override needs a reason, carries an expiry where it matters, and is written to the audit log.
                    </p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <form
                    className="flex max-w-sm gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/admin/overrides', { member: q }, { preserveState: true });
                    }}
                >
                    <Input placeholder="Member number" inputMode="numeric" value={q} onChange={(e) => setQ(e.target.value.replace(/\D/g, ''))} />
                    <Button type="submit" variant="outline">
                        <Search className="size-4" /> Find
                    </Button>
                </form>

                {search && !member && <p className="text-muted-foreground text-sm">No member #{search}.</p>}

                {member && (
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {member.name} <span className="text-muted-foreground font-normal">#{member.id}</span>{' '}
                                <Badge variant="outline">{readable(member.status)}</Badge>
                            </CardTitle>
                            <CardDescription>
                                Restart deadline: {member.restartDeadline ? formatDate(member.restartDeadline) : 'none'} · Fees due:{' '}
                                {member.dueFees.length}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 md:grid-cols-2">
                            <div className="grid content-start gap-2">
                                {(Object.keys(types) as OverrideType[]).map((t) => (
                                    <label key={t} className="flex items-start gap-2 rounded-md border p-2 text-sm">
                                        <input type="radio" className="mt-1" checked={type === t} onChange={() => setType(t)} />
                                        <span>
                                            {types[t].label}
                                            <span className="text-muted-foreground block text-xs">{types[t].note}</span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            <div className="grid content-start gap-2">
                                {type === 'extend_restart' && (
                                    <>
                                        <Label htmlFor="until">New restart deadline</Label>
                                        <Input id="until" type="date" value={until} onChange={(e) => setUntil(e.target.value)} />
                                    </>
                                )}
                                {type === 'waive_instalment' && (
                                    <>
                                        <Label htmlFor="fee">Installment</Label>
                                        <select
                                            id="fee"
                                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                            value={feeId}
                                            onChange={(e) => setFeeId(e.target.value)}
                                        >
                                            <option value="">Choose…</option>
                                            {member.dueFees.map((f) => (
                                                <option key={f.id} value={f.id}>
                                                    #{f.sequence} · due {formatDate(f.dueOn)} · {formatCents(f.cents)}
                                                </option>
                                            ))}
                                        </select>
                                    </>
                                )}
                                {needsExpiry && (
                                    <>
                                        <Label htmlFor="expires">Expires on</Label>
                                        <Input id="expires" type="date" value={expires} onChange={(e) => setExpires(e.target.value)} />
                                    </>
                                )}
                                <Label htmlFor="reason">Reason</Label>
                                <Input id="reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                                <InputError message={errors.type ?? errors.reason ?? errors.until ?? errors.expires_at} />
                                <Button
                                    disabled={
                                        reason.trim().length < 5 ||
                                        (needsExpiry && !expires) ||
                                        (type === 'extend_restart' && !until) ||
                                        (type === 'waive_instalment' && !feeId)
                                    }
                                    onClick={() =>
                                        router.post(
                                            `/admin/overrides/${member.id}`,
                                            { type, until: until || null, fee_id: feeId ? Number(feeId) : null, expires_at: expires || null, reason },
                                            { preserveScroll: true, onSuccess: () => setReason('') },
                                        )
                                    }
                                >
                                    Save override
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{member ? `Overrides for ${member.name}` : 'Recent overrides'}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {overrides.length === 0 ? (
                            <p className="text-muted-foreground text-sm">None.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <tbody>
                                    {overrides.map((o) => (
                                        <tr key={o.id} className="border-t align-top">
                                            <td className="py-2">
                                                <span className="font-medium">{types[o.type].label}</span> · {o.member.name} #{o.member.id}
                                                <span className="text-muted-foreground block text-xs">
                                                    “{o.reason}” · by {o.by} · {formatDateTime(o.at)}
                                                    {o.expiresAt && ` · expires ${formatDateTime(o.expiresAt)}`}
                                                </span>
                                            </td>
                                            <td className="py-2 text-right">
                                                {o.active ? (
                                                    revoking === o.id ? (
                                                        <div className="flex justify-end gap-2">
                                                            <Input
                                                                className="h-8 w-48"
                                                                placeholder="Reason"
                                                                value={revokeReason}
                                                                onChange={(e) => setRevokeReason(e.target.value)}
                                                            />
                                                            <Button
                                                                size="sm"
                                                                variant="destructive"
                                                                disabled={revokeReason.trim().length < 5}
                                                                onClick={() =>
                                                                    router.post(
                                                                        `/admin/overrides/revoke/${o.id}`,
                                                                        { reason: revokeReason },
                                                                        { preserveScroll: true, onSuccess: () => setRevoking(null) },
                                                                    )
                                                                }
                                                            >
                                                                Revoke
                                                            </Button>
                                                        </div>
                                                    ) : (
                                                        <Button size="sm" variant="ghost" onClick={() => setRevoking(o.id)}>
                                                            Revoke…
                                                        </Button>
                                                    )
                                                ) : (
                                                    <Badge variant="outline">ended</Badge>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
