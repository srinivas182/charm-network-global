import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { centsToInput, formatCents, parseDollars } from '@/lib/money';
import { formatDate, formatDateTime } from '@/types/commerce';
import { router } from '@inertiajs/react';
import { CalendarClock, PauseCircle, PlayCircle, Wallet } from 'lucide-react';
import { useState } from 'react';

export interface AutoPayouts {
    enabled: boolean;
    paused: boolean;
    frequency: 'monthly' | 'weekly';
    day_of_month: number;
    weekday: number;
    auto_limit_cents: number;
    funded_cents: number;
    last_run_on: string | null;
    nextRunOn: string;
    lastRun: { reason: string | null; meta: Record<string, unknown> | null; created_at: string } | null;
}

const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

/** A7 · Sprint 24b: schedule, automatic limit, funding and pause for automatic payouts. */
export default function AutoPayoutsCard({ auto, errors }: { auto: AutoPayouts; errors: Record<string, string> }) {
    const [form, setForm] = useState({
        enabled: auto.enabled,
        paused: auto.paused,
        frequency: auto.frequency,
        day_of_month: auto.day_of_month,
        weekday: auto.weekday,
        limit: centsToInput(auto.auto_limit_cents),
        reason: '',
    });
    const [code, setCode] = useState('');
    const [fund, setFund] = useState({ amount: '', reference: '' });
    const [fundCode, setFundCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [panel, setPanel] = useState<null | 'settings' | 'fund'>(null);
    const running = auto.enabled && !auto.paused;
    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    const save = (overrides: Partial<typeof form> = {}) => {
        const f = { ...form, ...overrides };
        router.post(
            '/admin/payouts/auto',
            {
                enabled: f.enabled,
                paused: f.paused,
                frequency: f.frequency,
                day_of_month: f.day_of_month,
                weekday: f.weekday,
                auto_limit_cents: parseDollars(f.limit) ?? -1,
                reason: f.reason,
                code,
            },
            { ...opts, onSuccess: () => setPanel(null) },
        );
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex flex-wrap items-center gap-2 text-base">
                    <CalendarClock className="size-4" /> Automatic payouts
                    {running ? <Badge className="bg-emerald-700">On</Badge> : <Badge variant="secondary">{auto.paused ? 'Paused' : 'Off'}</Badge>}
                </CardTitle>
                <CardDescription>
                    On the payout day the batch is drafted with the usual checks, then payouts up to {formatCents(auto.auto_limit_cents)} each are
                    approved automatically, longest-waiting members first, up to the funding below. Anything else stays in the draft for you.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                <dl className="grid gap-3 text-sm sm:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground text-xs">Schedule</dt>
                        <dd className="font-medium">
                            {auto.frequency === 'weekly' ? `Every ${weekdays[auto.weekday - 1]}` : `Monthly on day ${auto.day_of_month}`}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">Next run</dt>
                        <dd className="font-medium">{running ? formatDate(auto.nextRunOn) : '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">Automatic limit per member</dt>
                        <dd className="font-medium">{formatCents(auto.auto_limit_cents)}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground text-xs">Funding available</dt>
                        <dd className={auto.funded_cents === 0 ? 'font-medium text-amber-700' : 'font-medium'}>{formatCents(auto.funded_cents)}</dd>
                    </div>
                </dl>
                {auto.lastRun && (
                    <p className="text-muted-foreground text-xs">
                        Last run {formatDateTime(auto.lastRun.created_at)}: {auto.lastRun.reason}
                        {auto.lastRun.meta &&
                            ` · ${String(auto.lastRun.meta.paid ?? 0)} sent (${String(auto.lastRun.meta.total ?? '$0.00')}), ${String(auto.lastRun.meta.left_for_finance ?? 0)} left for you`}
                    </p>
                )}
                {auto.funded_cents === 0 && running && (
                    <p className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        No funding recorded, so the next run will leave every payout for you. Send money to the payout provider, then record it here.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => setPanel(panel === 'fund' ? null : 'fund')}>
                        <Wallet className="size-4" /> Record funding
                    </Button>
                    <Button variant="outline" onClick={() => setPanel(panel === 'settings' ? null : 'settings')}>
                        {running ? <PauseCircle className="size-4" /> : <PlayCircle className="size-4" />} Schedule, limit, or pause
                    </Button>
                </div>

                {panel === 'fund' && (
                    <div className="grid gap-3 rounded-lg border p-4 md:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="fund-amount">Amount sent to the payout provider</Label>
                            <Input
                                id="fund-amount"
                                inputMode="decimal"
                                placeholder="10,000.00"
                                value={fund.amount}
                                onChange={(e) => setFund({ ...fund, amount: e.target.value })}
                            />
                            <InputError message={errors.amount_cents} />
                            <Label htmlFor="fund-ref">Wire or transfer reference</Label>
                            <Input id="fund-ref" value={fund.reference} onChange={(e) => setFund({ ...fund, reference: e.target.value })} />
                            <InputError message={errors.reference} />
                        </div>
                        <div className="grid content-start gap-2">
                            <SmsConfirm endpoint="/admin/confirm-code" code={fundCode} onCode={setFundCode} error={errors.code} />
                            <Button
                                disabled={busy || fundCode.length !== 6 || fund.reference.trim().length < 3 || !parseDollars(fund.amount)}
                                onClick={() =>
                                    router.post(
                                        '/admin/payouts/fund',
                                        { amount_cents: parseDollars(fund.amount), reference: fund.reference, code: fundCode },
                                        { ...opts, onSuccess: () => setPanel(null) },
                                    )
                                }
                            >
                                Record funding
                            </Button>
                        </div>
                    </div>
                )}

                {panel === 'settings' && (
                    <div className="grid gap-3 rounded-lg border p-4 md:grid-cols-2">
                        <div className="grid content-start gap-2 text-sm">
                            <label className="flex items-center gap-2">
                                <input type="checkbox" checked={form.enabled} onChange={(e) => setForm({ ...form, enabled: e.target.checked })} />
                                Pay automatically on the schedule
                            </label>
                            <label className="flex items-center gap-2">
                                <input type="checkbox" checked={form.paused} onChange={(e) => setForm({ ...form, paused: e.target.checked })} />
                                Pause automatic payouts
                            </label>
                            <Label htmlFor="frequency">How often</Label>
                            <select
                                id="frequency"
                                className="border-input bg-background h-9 rounded-md border px-2"
                                value={form.frequency}
                                onChange={(e) => setForm({ ...form, frequency: e.target.value as 'monthly' | 'weekly' })}
                            >
                                <option value="monthly">Monthly</option>
                                <option value="weekly">Weekly</option>
                            </select>
                            {form.frequency === 'monthly' ? (
                                <>
                                    <Label htmlFor="dom">Day of the month (1–28)</Label>
                                    <Input
                                        id="dom"
                                        type="number"
                                        min={1}
                                        max={28}
                                        value={form.day_of_month}
                                        onChange={(e) => setForm({ ...form, day_of_month: Number(e.target.value) })}
                                    />
                                </>
                            ) : (
                                <>
                                    <Label htmlFor="weekday">Day of the week</Label>
                                    <select
                                        id="weekday"
                                        className="border-input bg-background h-9 rounded-md border px-2"
                                        value={form.weekday}
                                        onChange={(e) => setForm({ ...form, weekday: Number(e.target.value) })}
                                    >
                                        {weekdays.map((d, i) => (
                                            <option key={d} value={i + 1}>
                                                {d}
                                            </option>
                                        ))}
                                    </select>
                                </>
                            )}
                            <Label htmlFor="limit">Automatic limit per member ($)</Label>
                            <Input id="limit" inputMode="decimal" value={form.limit} onChange={(e) => setForm({ ...form, limit: e.target.value })} />
                            <InputError message={errors.auto ?? errors.auto_limit_cents ?? errors.day_of_month} />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="auto-reason">Reason (kept in the audit log)</Label>
                            <Input id="auto-reason" value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
                            <InputError message={errors.reason} />
                            <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                            <Button disabled={busy || code.length !== 6 || form.reason.trim().length < 5} onClick={() => save()}>
                                Save
                            </Button>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
