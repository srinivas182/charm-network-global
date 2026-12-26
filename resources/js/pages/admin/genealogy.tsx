import CodeInput from '@/components/cng/code-input';
import StatusBadge from '@/components/cng/status-badge';
import TeamOrgChart from '@/components/cng/team-org-chart';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { firstError, postJson } from '@/lib/http';
import { type MemberNode, type MemberStatus, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRightLeft, Search, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    member: MemberNode & { teamSize: number };
    levels: Record<string, Partial<Record<MemberStatus, number>>>;
    children: MemberNode[];
    upline: MemberNode[];
    canMove: boolean;
}

interface Preview {
    member_id: number;
    memberName: string;
    from_sponsor_id: number | null;
    to_sponsor_id: number;
    toSponsorName: string;
    members_moving: number;
}

/** A3 · Genealogy — any member's tree and upline; Owner-only move with preview, reason and SMS code. */
export default function Genealogy({ member, levels, children, upline, canMove }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [find, setFind] = useState('');
    const [selected, setSelected] = useState<MemberNode | null>(null);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Genealogy', href: '/admin/genealogy' },
            ]}
        >
            <Head title="Genealogy" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Genealogy</h1>
                    <Badge variant="secondary">Screen A3</Badge>
                </div>
                {flash.status && <p className="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>}

                <Card>
                    <CardContent className="flex flex-col gap-3 pt-6 sm:flex-row sm:items-center">
                        <form
                            className="relative flex-1"
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (find.trim()) router.get('/admin/genealogy', { member: find.trim() });
                            }}
                        >
                            <Search className="text-muted-foreground absolute top-2.5 left-3 size-4" aria-hidden="true" />
                            <Input
                                aria-label="Show tree for member ID"
                                className="pl-9"
                                inputMode="numeric"
                                placeholder="Show tree for member ID…"
                                value={find}
                                onChange={(e) => setFind(e.target.value.replace(/\D/g, ''))}
                            />
                        </form>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={!find.trim()}
                            onClick={() => find.trim() && router.get('/admin/genealogy', { member: find.trim() })}
                        >
                            <Search /> Show
                        </Button>
                        {(find !== '' || new URLSearchParams(window.location.search).has('member')) && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setFind('');
                                    router.get('/admin/genealogy');
                                }}
                            >
                                <X /> Clear
                            </Button>
                        )}
                        <p className="text-muted-foreground text-sm">
                            Showing <strong className="text-foreground">{member.name}</strong> · ID {member.id} · team {member.teamSize}
                        </p>
                    </CardContent>
                </Card>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Team of {member.name}</CardTitle>
                            <CardDescription>
                                {[1, 2, 3, 4, 5].map((l) => `L${l}: ${Object.values(levels[l] ?? {}).reduce((a, b) => a + (b ?? 0), 0)}`).join(' · ')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {/* Sprint 28b · the same visual tree as members see (chart or outline), for any member. */}
                            <TeamOrgChart
                                key={member.id}
                                root={member}
                                initialChildren={children}
                                maxDepth={8}
                                rootLabel="Top"
                                childrenUrl={(id) => `/admin/genealogy/${id}/children`}
                                selectedId={selected?.id}
                                onSelect={setSelected}
                            />
                        </CardContent>
                    </Card>

                    <div className="flex flex-col gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Upline of {member.id}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {upline.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">This is the root member.</p>
                                ) : (
                                    <ol className="space-y-2 text-sm">
                                        {upline.map((u) => (
                                            <li key={u.id} className="flex items-center justify-between gap-2">
                                                <Link href={`/admin/genealogy?member=${u.id}`} className="hover:underline">
                                                    <span className="text-muted-foreground">L{u.depth}</span> · {u.id} · {u.name}
                                                </Link>
                                                <StatusBadge status={u.status} />
                                            </li>
                                        ))}
                                    </ol>
                                )}
                            </CardContent>
                        </Card>

                        {selected && selected.id !== member.id && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">{selected.name}</CardTitle>
                                    <CardDescription>ID {selected.id}</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <Button asChild variant="outline" className="w-full">
                                        <Link href={`/admin/genealogy?member=${selected.id}`}>Show this member's tree</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Forfeit queue</CardTitle>
                                <CardDescription>
                                    Members whose restart window ends soon appear here from Week 2, with an Extend shortcut.
                                </CardDescription>
                            </CardHeader>
                        </Card>

                        {canMove && <MoveMember defaultMemberId={selected && selected.id !== member.id ? selected.id : undefined} />}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}

function MoveMember({ defaultMemberId }: { defaultMemberId?: number }) {
    const form = useForm({ member_id: '', new_sponsor_id: '', reason: '', code: '' });
    const [preview, setPreview] = useState<Preview | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [codeSent, setCodeSent] = useState(false);

    const memberId = form.data.member_id || (defaultMemberId ? String(defaultMemberId) : '');

    const check: FormEventHandler = async (e) => {
        e.preventDefault();
        setError(undefined);
        try {
            const data = await postJson<{ preview: Preview }>('/admin/genealogy/move/preview', {
                member_id: Number(memberId),
                new_sponsor_id: Number(form.data.new_sponsor_id),
            });
            setPreview(data.preview);
            await postJson('/admin/genealogy/move/code');
            setCodeSent(true);
        } catch (err) {
            setError(firstError(err, 'new_sponsor_id') ?? firstError(err, 'member_id') ?? firstError(err, 'code') ?? 'Could not prepare this move.');
        }
    };

    const confirm: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, member_id: memberId }));
        form.post('/admin/genealogy/move', { onSuccess: () => (setPreview(null), setCodeSent(false), form.reset()) });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <ArrowRightLeft className="size-4" /> Move member
                </CardTitle>
                <CardDescription>Owner only. Moves the member and their whole team. Past commissions never change.</CardDescription>
            </CardHeader>
            <CardContent>
                {!preview ? (
                    <form onSubmit={check} className="grid gap-3">
                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="move-member">Member ID</Label>
                                <Input
                                    id="move-member"
                                    inputMode="numeric"
                                    value={memberId}
                                    onChange={(e) => form.setData('member_id', e.target.value.replace(/\D/g, ''))}
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="move-sponsor">New sponsor ID</Label>
                                <Input
                                    id="move-sponsor"
                                    inputMode="numeric"
                                    value={form.data.new_sponsor_id}
                                    onChange={(e) => form.setData('new_sponsor_id', e.target.value.replace(/\D/g, ''))}
                                />
                            </div>
                        </div>
                        <InputError message={error} />
                        <Button type="submit" variant="outline" disabled={!memberId || !form.data.new_sponsor_id}>
                            Preview move
                        </Button>
                    </form>
                ) : (
                    <form onSubmit={confirm} className="grid gap-3 text-sm">
                        <p className="bg-muted rounded-md p-3">
                            <strong>{preview.memberName}</strong> (ID {preview.member_id}) and {preview.members_moving - 1} team members move from
                            sponsor {preview.from_sponsor_id} to <strong>{preview.toSponsorName}</strong> (ID {preview.to_sponsor_id}).
                        </p>
                        <div className="grid gap-1.5">
                            <Label htmlFor="move-reason">Reason (recorded in the audit log)</Label>
                            <Input id="move-reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                            <InputError message={form.errors.reason} />
                        </div>
                        {codeSent && (
                            <CodeInput
                                id="move-code"
                                label="SMS code sent to your phone"
                                autoFocus={false}
                                value={form.data.code}
                                onChange={(v) => form.setData('code', v)}
                            />
                        )}
                        <InputError message={form.errors.code ?? form.errors.new_sponsor_id} />
                        <div className="flex gap-2">
                            <Button type="button" variant="ghost" onClick={() => setPreview(null)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                className="flex-1"
                                disabled={form.processing || form.data.code.length !== 6 || form.data.reason.length < 5}
                            >
                                Confirm move
                            </Button>
                        </div>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}
