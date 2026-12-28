import Pager, { type Paginated } from '@/components/cng/pager';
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
import { RefreshCw, ShieldAlert } from 'lucide-react';
import { useState } from 'react';

export interface RiskRow {
    id: number;
    rule: string;
    ruleLabel: string;
    severity: 'high' | 'medium';
    status: 'open' | 'cleared' | 'confirmed';
    hold: boolean;
    summary: string;
    members: number;
    amount: string;
    lastSeen: string;
}

interface Settings {
    max_accounts_per_card: number;
    max_accounts_per_device: number;
    max_accounts_per_address: number;
    chargebacks: number;
    chargeback_days: number;
    join_burst_accounts: number;
    join_burst_hours: number;
    hold: Record<string, boolean>;
}

interface Props {
    status: string;
    counts: { open: number; held: number; heldMembers: number; confirmed: number; cleared: number; all: number };
    cases: Paginated<RiskRow>;
    rules: Record<string, string>;
    settings: Settings;
    lastScan: string | null;
}

export function RiskBadges({ c }: { c: Pick<RiskRow, 'severity' | 'status' | 'hold'> }) {
    return (
        <span className="flex flex-wrap gap-1">
            <Badge className={c.severity === 'high' ? 'bg-red-700' : 'bg-amber-700'}>{c.severity}</Badge>
            <Badge variant="outline">{readable(c.status)}</Badge>
            {c.hold && <Badge className="bg-slate-700">payouts held</Badge>}
        </span>
    );
}

/** A17 · Risk review. */
export default function Risk({ status, counts, cases, rules, settings, lastScan }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [form, setForm] = useState({ ...settings, reason: '' });
    const num = (key: keyof Omit<Settings, 'hold'>, label: string) => (
        <div className="grid gap-1">
            <label htmlFor={key} className="text-xs font-medium">
                {label}
            </label>
            <Input
                id={key}
                inputMode="numeric"
                value={String(form[key])}
                onChange={(e) => setForm({ ...form, [key]: Number(e.target.value.replace(/\D/g, '')) || 0 })}
            />
        </div>
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Super Admin', href: '/admin' },
                { title: 'Risk review', href: '/admin/risk' },
            ]}
        >
            <Head title="Risk review" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">Risk review</h1>
                    <Badge variant="secondary">Screen A17</Badge>
                    <div className="ml-auto flex items-center gap-3">
                        <span className="text-muted-foreground text-xs">
                            Last full scan: {lastScan ? formatDateTime(lastScan) : 'nightly, before payouts'}
                        </span>
                        <Button variant="outline" onClick={() => router.post('/admin/risk/scan', {}, { preserveScroll: true })}>
                            <RefreshCw className="size-4" /> Scan now
                        </Button>
                    </div>
                </div>
                <p className="text-muted-foreground max-w-3xl text-sm">
                    Accounts that look linked (same tax number, card, browser, or address), self-referral in the same upline, and repeated
                    chargebacks. Commissions are never changed here: holding cases only pause payouts until a person decides.
                </p>
                {flash.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-3 sm:grid-cols-4">
                    {(
                        [
                            ['open', 'Open cases', counts.open],
                            ['held', 'Holding payouts', counts.held],
                            ['held', 'Members on hold', counts.heldMembers],
                            ['confirmed', 'Confirmed', counts.confirmed],
                        ] as const
                    ).map(([key, label, n]) => (
                        <Card key={label}>
                            <CardHeader className="pb-2">
                                <CardDescription className="text-xs font-semibold tracking-wide uppercase">{label}</CardDescription>
                                <CardTitle className="text-2xl">
                                    <Link href={`/admin/risk?status=${key}`}>{n}</Link>
                                </CardTitle>
                            </CardHeader>
                        </Card>
                    ))}
                </div>

                <Card>
                    <CardHeader className="flex-row flex-wrap items-center gap-2 space-y-0">
                        <CardTitle className="mr-auto text-base">Cases</CardTitle>
                        {['open', 'held', 'confirmed', 'cleared', 'all'].map((s) => (
                            <Button
                                key={s}
                                size="sm"
                                variant={status === s ? 'default' : 'outline'}
                                aria-pressed={status === s}
                                onClick={() => router.get('/admin/risk', { status: s })}
                                className="capitalize"
                            >
                                {s} ({counts[s as 'open' | 'held' | 'confirmed' | 'cleared' | 'all']})
                            </Button>
                        ))}
                    </CardHeader>
                    <CardContent className="p-0">
                        {cases.data.length === 0 ? (
                            <p className="text-muted-foreground flex items-center gap-2 p-6 text-sm">
                                <ShieldAlert className="size-4" aria-hidden /> No cases here.
                            </p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground border-y text-left text-xs">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Case</th>
                                        <th className="px-4 py-2 font-medium">What was found</th>
                                        <th className="px-4 py-2 font-medium">Accounts</th>
                                        <th className="px-4 py-2 font-medium">Commissions earned</th>
                                        <th className="px-4 py-2 font-medium">Last seen</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {cases.data.map((c) => (
                                        <tr key={c.id} className="border-b last:border-0">
                                            <td className="px-4 py-3 align-top">
                                                <Link href={`/admin/risk/cases/${c.id}`} className="font-medium underline-offset-4 hover:underline">
                                                    #{c.id} · {c.ruleLabel}
                                                </Link>
                                                <div className="mt-1">
                                                    <RiskBadges c={c} />
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 align-top">{c.summary}</td>
                                            <td className="px-4 py-3 align-top">{c.members}</td>
                                            <td className="px-4 py-3 align-top tabular-nums">{c.amount}</td>
                                            <td className="px-4 py-3 align-top">{formatDateTime(c.lastSeen)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        <div className="p-3">
                            <Pager page={cases} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Check settings</CardTitle>
                        <CardDescription>
                            A family sharing a computer or an address is normal; set how many accounts are allowed before a case opens.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4">
                        <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                            {num('max_accounts_per_card', 'Accounts allowed per card')}
                            {num('max_accounts_per_device', 'Accounts allowed per browser')}
                            {num('max_accounts_per_address', 'Accounts allowed per address')}
                            {num('chargebacks', 'Chargebacks that open a case')}
                            {num('chargeback_days', '… within days')}
                            {num('join_burst_accounts', 'Joins from one browser')}
                            {num('join_burst_hours', '… within hours')}
                        </div>
                        <fieldset className="grid gap-2">
                            <legend className="text-xs font-medium">Hold payouts automatically when a case opens for…</legend>
                            <div className="grid gap-1 sm:grid-cols-2">
                                {Object.entries(rules).map(([rule, label]) => (
                                    <label key={rule} className={cn('flex items-center gap-2 text-sm')}>
                                        <input
                                            type="checkbox"
                                            checked={form.hold[rule] === true}
                                            onChange={(e) => setForm({ ...form, hold: { ...form.hold, [rule]: e.target.checked } })}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <div className="grid max-w-xl gap-1">
                            <label htmlFor="settings-reason" className="text-xs font-medium">
                                Reason for the change (kept in the audit log)
                            </label>
                            <Input id="settings-reason" value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
                        </div>
                        <InputError message={errors.settings ?? errors.reason} />
                        <Button
                            className="w-fit"
                            disabled={form.reason.trim().length < 5}
                            onClick={() => router.put('/admin/risk/settings', form as never, { preserveScroll: true })}
                        >
                            Save settings
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
