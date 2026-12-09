import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Lock, UserPlus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface CapabilityRow {
    value: string;
    label: string;
    ownerOnly: boolean;
}
interface Role {
    id: number;
    slug: string;
    name: string;
    capabilities: string[];
    isOwner: boolean;
    users: number;
}
interface StaffRow {
    id: number;
    name: string;
    email: string;
    role: string | null;
    roleId: number | null;
    twoFactor: boolean;
    disabled: boolean;
    lastLoginAt: string | null;
}

/** A14 · Staff roles — permission matrix, staff list and invitations. Owner only. */
export default function Staff({ capabilities, roles, staff }: { capabilities: CapabilityRow[]; roles: Role[]; staff: StaffRow[] }) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [matrix, setMatrix] = useState<Record<number, string[]>>(Object.fromEntries(roles.map((r) => [r.id, r.capabilities])));

    const toggle = (roleId: number, cap: string) =>
        setMatrix((m) => ({ ...m, [roleId]: m[roleId].includes(cap) ? m[roleId].filter((c) => c !== cap) : [...m[roleId], cap] }));

    const save = (role: Role) => router.put(`/admin/staff/roles/${role.id}`, { capabilities: matrix[role.id] }, { preserveScroll: true });

    const changed = (role: Role) => [...matrix[role.id]].sort().join() !== [...role.capabilities].sort().join();

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Staff roles', href: '/admin/staff' },
            ]}
        >
            <Head title="Staff roles" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Staff roles</h1>
                    <Badge variant="secondary">Screen A14</Badge>
                </div>
                {flash.status && <p className="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>}
                <InputError message={errors.capabilities} />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Roles and permissions</CardTitle>
                        <CardDescription>
                            <Lock className="inline size-3.5" aria-hidden="true" /> Owner-only powers (moving members, overrides, comp-plan changes,
                            staff) can never be given to other roles.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead>
                                <tr className="border-b text-left">
                                    <th className="py-2 font-medium">Permission</th>
                                    {roles.map((r) => (
                                        <th key={r.id} className="py-2 text-center font-medium">
                                            {r.name}
                                            <span className="text-muted-foreground block text-xs font-normal">{r.users} staff</span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {capabilities.map((c) => (
                                    <tr key={c.value} className="border-b last:border-0">
                                        <td className="py-2">
                                            {c.label}{' '}
                                            {c.ownerOnly && <Lock className="text-muted-foreground inline size-3.5" aria-label="Owner only" />}
                                        </td>
                                        {roles.map((r) => (
                                            <td key={r.id} className="py-2 text-center">
                                                <Checkbox
                                                    aria-label={`${r.name}: ${c.label}`}
                                                    checked={matrix[r.id].includes(c.value)}
                                                    disabled={r.isOwner || c.ownerOnly}
                                                    onCheckedChange={() => toggle(r.id, c.value)}
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                                <tr>
                                    <td />
                                    {roles.map((r) => (
                                        <td key={r.id} className="pt-3 text-center">
                                            {!r.isOwner && (
                                                <Button size="sm" disabled={!changed(r)} onClick={() => save(r)}>
                                                    Save
                                                </Button>
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            </tbody>
                        </table>
                    </CardContent>
                </Card>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Staff</CardTitle>
                        </CardHeader>
                        <CardContent className="overflow-x-auto">
                            <table className="w-full min-w-[560px] text-sm">
                                <thead>
                                    <tr className="text-muted-foreground border-b text-left">
                                        <th className="py-2 font-medium">Name</th>
                                        <th className="py-2 font-medium">Role</th>
                                        <th className="py-2 font-medium">SMS sign-in</th>
                                        <th className="py-2 font-medium">Last sign-in</th>
                                        <th className="py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {staff.map((s) => (
                                        <StaffRowView key={s.id} row={s} roles={roles} />
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                    <InviteStaff roles={roles.filter((r) => !r.isOwner)} />
                </div>
            </div>
        </AppLayout>
    );
}

function StaffRowView({ row, roles }: { row: StaffRow; roles: Role[] }) {
    const update = (payload: Record<string, unknown>, label: string) => {
        const reason = window.prompt(`Reason for: ${label}`);
        if (reason && reason.trim().length >= 3) {
            router.patch(`/admin/staff/${row.id}`, { ...payload, reason }, { preserveScroll: true });
        }
    };

    return (
        <tr className={`border-b last:border-0 ${row.disabled ? 'opacity-60' : ''}`}>
            <td className="py-2.5">
                <span className="font-medium">{row.name}</span>
                <span className="text-muted-foreground block text-xs">{row.email}</span>
            </td>
            <td className="py-2.5">
                <select
                    aria-label={`Role for ${row.name}`}
                    className="border-input h-8 rounded-md border bg-transparent px-2 text-sm"
                    value={row.roleId ?? ''}
                    onChange={(e) => update({ role_id: Number(e.target.value) }, `change ${row.name}'s role`)}
                >
                    {roles.map((r) => (
                        <option key={r.id} value={r.id} disabled={r.isOwner && row.role !== r.name}>
                            {r.name}
                        </option>
                    ))}
                </select>
            </td>
            <td className="py-2.5">{row.twoFactor ? '✓ Set up' : 'At first sign-in'}</td>
            <td className="py-2.5">{row.lastLoginAt ? new Date(row.lastLoginAt).toLocaleDateString() : 'Never'}</td>
            <td className="py-2.5 text-right">
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => update({ disabled: !row.disabled }, `${row.disabled ? 'enable' : 'disable'} ${row.name}`)}
                >
                    {row.disabled ? 'Enable' : 'Disable'}
                </Button>
            </td>
        </tr>
    );
}

function InviteStaff({ roles }: { roles: Role[] }) {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '', phone: '', role_id: roles[0]?.id ?? 0 });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/admin/staff/invite', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <Card className="h-fit">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <UserPlus className="size-4" /> Invite staff
                </CardTitle>
                <CardDescription>They get an email to set a password, then verify their phone at first sign-in.</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="invite-name">Name</Label>
                        <Input id="invite-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="invite-email">Email</Label>
                        <Input id="invite-email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value.toLowerCase())} />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="invite-phone">Mobile (optional)</Label>
                        <Input
                            id="invite-phone"
                            type="tel"
                            placeholder="+1 555 123 4567"
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                        />
                        <InputError message={errors.phone} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="invite-role">Role</Label>
                        <select
                            id="invite-role"
                            className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                            value={data.role_id}
                            onChange={(e) => setData('role_id', Number(e.target.value))}
                        >
                            {roles.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.role_id} />
                    </div>
                    <Button type="submit" disabled={processing}>
                        Send invitation
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}
