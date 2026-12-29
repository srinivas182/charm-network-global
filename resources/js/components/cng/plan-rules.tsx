import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { formatDate, formatDateTime } from '@/types/commerce';
import { router, usePage } from '@inertiajs/react';
import { Clock, Scale } from 'lucide-react';
import { useState } from 'react';

export interface PlanRules {
    forfeited_downline: 'roll_up' | 'company' | 'root';
    books_unqualified_upline: 'roll_up' | 'company';
    clothing_unqualified_upline: 'roll_up' | 'company';
    clothing_mid_cycle_method: 'difference' | 'full' | 'standalone';
    restart_purchase_pays: boolean;
    payout_minimum_cents: number;
    kyc_required_for_payout: boolean;
    autoship_retry_days: number[];
    autoship_reminder_days: number;
    restart_reminder_days: number[];
    shopify_manual_assign_days: number;
    clothing_requires_autoship: boolean;
    retail_bonus_bps: number;
    retail_bonus_first_month_cutoff_day: number;
    retail_orders_pay_upline: boolean;
    monthly_fee_cents: number;
}

export interface TimezoneInfo {
    zone: string;
    next: { zone: string; from: string } | null;
    locked: boolean;
}

const recipients = {
    roll_up: { title: 'Roll up to the next active upline', note: 'Most common; fairest to active members. Up to 5 qualifying levels are paid.' },
    company: { title: 'CNG keeps it', note: 'Nobody receives that level’s commission.' },
    root: { title: 'Treat the downline as under root 3333', note: 'Company-owned, and the downline loses their visible upline.' },
} as const;

const midCycle = [
    [
        'difference',
        'A · Paying the difference to the new rank',
        '$700 (CP7) then $640 more → $70 then $263.33; the cycle total is the CP13 amount, $333.33.',
    ],
    ['full', 'B · The full new-rank amount again', '$70 then $333.33; the cycle total is $403.33.'],
    ['standalone', 'C · Pricing each purchase on its own', '$70 then $60 (the $640 alone is CP6); the cycle total is $130.'],
] as const;

const days = (s: string) =>
    s
        .split(/[,\s]+/)
        .map((d) => parseInt(d, 10))
        .filter((d) => Number.isInteger(d) && d > 0);

function Choice<T extends string>({
    name,
    value,
    options,
    onChange,
    disabled,
}: {
    name: string;
    value: T;
    options: T[];
    onChange: (v: T) => void;
    disabled: boolean;
}) {
    return (
        <div className="grid gap-2">
            {options.map((o) => (
                <label key={o} className="flex gap-2 rounded-lg border p-2.5 text-sm has-[:checked]:border-[#990000] has-[:checked]:bg-[#990000]/5">
                    <input type="radio" name={name} className="mt-1" checked={value === o} disabled={disabled} onChange={() => onChange(o)} />
                    <span>
                        <span className="font-medium">{__(recipients[o as keyof typeof recipients].title)}</span>
                        <span className="text-muted-foreground block text-xs">{__(recipients[o as keyof typeof recipients].note)}</span>
                    </span>
                </label>
            ))}
        </div>
    );
}

/** A10 · Business rules: who receives a share a member cannot take, retries, reminders. Saved as a new plan version. */
export function PlanRulesCard({ rules, canChange }: { rules: PlanRules; canChange: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [form, setForm] = useState({ ...rules, retry: rules.autoship_retry_days.join(', '), reminders: rules.restart_reminder_days.join(', ') });
    const [effective, setEffective] = useState('');
    const [reason, setReason] = useState('');
    const [code, setCode] = useState('');
    const set = <K extends keyof typeof form>(k: K, v: (typeof form)[K]) => setForm((f) => ({ ...f, [k]: v }));

    const submit = () =>
        router.put(
            '/admin/comp-plan/rules',
            {
                forfeited_downline: form.forfeited_downline,
                books_unqualified_upline: form.books_unqualified_upline,
                clothing_unqualified_upline: form.clothing_unqualified_upline,
                clothing_mid_cycle_method: form.clothing_mid_cycle_method,
                restart_purchase_pays: form.restart_purchase_pays,
                payout_minimum_cents: form.payout_minimum_cents,
                kyc_required_for_payout: form.kyc_required_for_payout,
                autoship_retry_days: days(form.retry),
                autoship_reminder_days: form.autoship_reminder_days,
                restart_reminder_days: days(form.reminders),
                shopify_manual_assign_days: form.shopify_manual_assign_days,
                clothing_requires_autoship: form.clothing_requires_autoship,
                retail_bonus_bps: form.retail_bonus_bps,
                retail_bonus_first_month_cutoff_day: form.retail_bonus_first_month_cutoff_day,
                retail_orders_pay_upline: form.retail_orders_pay_upline,
                monthly_fee_cents: form.monthly_fee_cents,
                effective_at: effective || null,
                reason,
                code,
            },
            { preserveScroll: true, onSuccess: () => setCode('') },
        );

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Scale className="size-4" /> {__('Business rules')}
                </CardTitle>
                <CardDescription>
                    {__(
                        'Changes are saved as a new plan version that starts on the date you choose. Commissions already worked out keep the rule that applied to them.',
                    )}
                    {!canChange && ' Only the Owner can change these.'}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-5">
                <div className="grid gap-5 md:grid-cols-3">
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-semibold">{__('When a position is forfeited, its share goes to…')}</p>
                        <Choice
                            name="forfeit"
                            value={form.forfeited_downline}
                            options={['roll_up', 'company', 'root']}
                            onChange={(v) => set('forfeited_downline', v)}
                            disabled={!canChange}
                        />
                    </div>
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-semibold">{__('Books commission for a dormant upline goes to…')}</p>
                        <Choice
                            name="books"
                            value={form.books_unqualified_upline}
                            options={['roll_up', 'company']}
                            onChange={(v) => set('books_unqualified_upline', v)}
                            disabled={!canChange}
                        />
                    </div>
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-semibold">{__('Clothing commission for an unqualified upline goes to…')}</p>
                        <Choice
                            name="clothing"
                            value={form.clothing_unqualified_upline}
                            options={['roll_up', 'company']}
                            onChange={(v) => set('clothing_unqualified_upline', v)}
                            disabled={!canChange}
                        />
                        <p className="text-muted-foreground text-xs">
                            {__('Checklist Scenario D suggests “CNG keeps it”. To be confirmed by William.')}
                        </p>
                    </div>
                </div>
                <div className="grid gap-5 md:grid-cols-2">
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-semibold">{__('Mid-cycle clothing upgrades are paid by…')}</p>
                        {midCycle.map(([value, title, note]) => (
                            <label
                                key={value}
                                className="flex gap-2 rounded-lg border p-2.5 text-sm has-[:checked]:border-[#990000] has-[:checked]:bg-[#990000]/5"
                            >
                                <input
                                    type="radio"
                                    name="mid-cycle"
                                    className="mt-1"
                                    checked={form.clothing_mid_cycle_method === value}
                                    disabled={!canChange}
                                    onChange={() => set('clothing_mid_cycle_method', value)}
                                />
                                <span>
                                    <span className="font-medium">{__(title)}</span>
                                    <span className="text-muted-foreground block text-xs">{note}</span>
                                </span>
                            </label>
                        ))}
                        <p className="text-muted-foreground text-xs">{__('To be confirmed by William. MCS recommends A.')}</p>
                    </div>
                    <div className="grid content-start gap-2">
                        <p className="text-sm font-semibold">{__("A dormant member's restart purchase…")}</p>
                        {(
                            [
                                [false, __('Pays nothing to uplines'), __('QA-23: “$0.00 to and from a dormant member”.')],
                                [true, __('Pays uplines like any Books purchase'), __('Rewards the sponsor who brought the member back.')],
                            ] as const
                        ).map(([value, title, note]) => (
                            <label
                                key={String(value)}
                                className="flex gap-2 rounded-lg border p-2.5 text-sm has-[:checked]:border-[#990000] has-[:checked]:bg-[#990000]/5"
                            >
                                <input
                                    type="radio"
                                    name="restart"
                                    className="mt-1"
                                    checked={form.restart_purchase_pays === value}
                                    disabled={!canChange}
                                    onChange={() => set('restart_purchase_pays', value)}
                                />
                                <span>
                                    <span className="font-medium">{__(title)}</span>
                                    <span className="text-muted-foreground block text-xs">{note}</span>
                                </span>
                            </label>
                        ))}
                        <p className="text-muted-foreground text-xs">{__('To be confirmed by William.')}</p>
                    </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="retry">{__('Auto-ship retries (days after a decline)')}</Label>
                        <Input id="retry" value={form.retry} disabled={!canChange} onChange={(e) => set('retry', e.target.value)} />
                        <p className="text-muted-foreground text-xs">{__('“2, 5” = 3 attempts over 5 days.')}</p>
                        <InputError message={errors.autoship_retry_days} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="reminder">{__('Auto-ship reminder (days before)')}</Label>
                        <Input
                            id="reminder"
                            type="number"
                            min={1}
                            max={14}
                            value={form.autoship_reminder_days}
                            disabled={!canChange}
                            onChange={(e) => set('autoship_reminder_days', Number(e.target.value))}
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="restart">{__('Restart reminders (days before deadline)')}</Label>
                        <Input id="restart" value={form.reminders} disabled={!canChange} onChange={(e) => set('reminders', e.target.value)} />
                        <InputError message={errors.restart_reminder_days} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="payout-min">{__('Smallest payout (cents)')}</Label>
                        <Input
                            id="payout-min"
                            type="number"
                            min={1}
                            value={form.payout_minimum_cents}
                            disabled={!canChange}
                            onChange={(e) => set('payout_minimum_cents', Number(e.target.value))}
                        />
                        <p className="text-muted-foreground text-xs">{__('100 = $1.00. Smaller released balances wait for the next batch.')}</p>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="monthly-fee">{__('Monthly membership fee ($)')}</Label>
                        <Input
                            id="monthly-fee"
                            type="number"
                            min={0}
                            step={0.01}
                            value={(form.monthly_fee_cents ?? 0) / 100}
                            disabled={!canChange}
                            onChange={(e) => set('monthly_fee_cents', Math.round(Number(e.target.value) * 100))}
                        />
                        <p className="text-muted-foreground text-xs">
                            {__('For members who do not pay the annual fee up front. 0 = not offered. The amount is to be confirmed by William.')}
                        </p>
                    </div>
                    <fieldset className="grid gap-3 rounded-lg border p-3">
                        <legend className="px-1 text-sm font-medium">{__('Retail and auto-ship (Sprint 25)')}</legend>
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={form.clothing_requires_autoship}
                                disabled={!canChange}
                                onChange={(e) => set('clothing_requires_autoship', e.target.checked)}
                            />
                            <span>
                                {__('Clothing earnings need Books auto-ship on')}
                                <span className="text-muted-foreground block text-xs">
                                    {__('Off: one Books purchase in the cycle (one-time or auto-ship) opens clothing earnings.')}
                                </span>
                            </span>
                        </label>
                        <div className="grid gap-1.5">
                            <Label htmlFor="retail-bonus">{__('Month-end retail bonus (%)')}</Label>
                            <Input
                                id="retail-bonus"
                                type="number"
                                min={0}
                                max={30}
                                step={0.5}
                                value={form.retail_bonus_bps / 100}
                                disabled={!canChange}
                                onChange={(e) => set('retail_bonus_bps', Math.round(Number(e.target.value) * 100))}
                            />
                            <p className="text-muted-foreground text-xs">
                                {__(
                                    'Paid to the member on customer clothing orders through their link or website, on the subtotal after discount and before tax and shipping. 0 switches it off.',
                                )}
                            </p>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="retail-cutoff">{__('First-month cutoff day')}</Label>
                            <Input
                                id="retail-cutoff"
                                type="number"
                                min={1}
                                max={28}
                                value={form.retail_bonus_first_month_cutoff_day}
                                disabled={!canChange}
                                onChange={(e) => set('retail_bonus_first_month_cutoff_day', Number(e.target.value))}
                            />
                            <p className="text-muted-foreground text-xs">
                                {__('Joined on or before this day: first bonus at the end of that month; later: at the end of the next month.')}
                            </p>
                        </div>
                        <label className="flex items-start gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={form.retail_orders_pay_upline}
                                disabled={!canChange}
                                onChange={(e) => set('retail_orders_pay_upline', e.target.checked)}
                            />
                            <span>
                                {__('Customer orders also pay the usual clothing commissions up the tree')}
                                <span className="text-muted-foreground block text-xs">
                                    {__("The member whose link was used stands in the buyer's place. Check the margin before switching on.")}
                                </span>
                            </span>
                        </label>
                    </fieldset>
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={form.kyc_required_for_payout}
                            disabled={!canChange}
                            onChange={(e) => set('kyc_required_for_payout', e.target.checked)}
                        />
                        <span>
                            {__('Require an approved ID check (KYC) before payouts')}
                            <span className="text-muted-foreground block text-xs">
                                {__(
                                    'A tax form is always required. With Paymenture, members complete it in their e-wallet and US members confirm their W-9 in the back office.',
                                )}
                            </span>
                        </span>
                    </label>
                    <div className="grid gap-1.5">
                        <Label htmlFor="assign">{__('Shopify manual assignment limit (days)')}</Label>
                        <Input
                            id="assign"
                            type="number"
                            min={1}
                            max={60}
                            value={form.shopify_manual_assign_days}
                            disabled={!canChange}
                            onChange={(e) => set('shopify_manual_assign_days', Number(e.target.value))}
                        />
                    </div>
                </div>
                {canChange && (
                    <div className="grid gap-3 border-t pt-4 md:grid-cols-2">
                        <div className="grid content-start gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="effective">{__('Starts')}</Label>
                                <Input id="effective" type="datetime-local" value={effective} onChange={(e) => setEffective(e.target.value)} />
                                <p className="text-muted-foreground text-xs">{__('Leave empty to start straight away.')}</p>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="rules-reason">{__('Reason')}</Label>
                                <Input
                                    id="rules-reason"
                                    placeholder={__('e.g. William confirmed on the 12 Dec call')}
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                />
                                <InputError message={errors.reason ?? errors.rules} />
                            </div>
                        </div>
                        <div className="grid content-start gap-3">
                            <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                            <Button onClick={submit} disabled={code.length !== 6 || reason.trim().length < 5}>
                                {__('Save as a new plan version')}
                            </Button>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

/** A10 · The single platform time zone for cycles, holds and reports. */
export function TimezoneCard({ timezone, zones, canChange }: { timezone: TimezoneInfo; zones: string[]; canChange: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [zone, setZone] = useState(timezone.zone);
    const [from, setFrom] = useState('');
    const [reason, setReason] = useState('');
    const [code, setCode] = useState('');

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Clock className="size-4" /> {__('Platform time zone:')} {timezone.zone}
                </CardTitle>
                <CardDescription>
                    {__(
                        'Decides when each 30-day cycle ends, when the 13-day hold releases, and which day a sale counts for. Members always see times in their own time zone.',
                    )}
                    {timezone.next && __(' Changing to :zone from :from.', { zone: timezone.next.zone, from: formatDateTime(timezone.next.from) })}
                </CardDescription>
            </CardHeader>
            {canChange && (
                <CardContent className="grid gap-3 md:grid-cols-2">
                    <div className="grid content-start gap-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="zone">{__('Time zone')}</Label>
                            <select
                                id="zone"
                                className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                                value={zone}
                                onChange={(e) => setZone(e.target.value)}
                            >
                                {zones.map((z) => (
                                    <option key={z}>{z}</option>
                                ))}
                            </select>
                            <InputError message={errors.zone} />
                        </div>
                        {timezone.locked && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="tz-from">{__('Starts on')}</Label>
                                <Input id="tz-from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                                <p className="text-muted-foreground text-xs">
                                    {__('Orders exist, so the change starts at midnight on a future day (')}
                                    {formatDate(from || null)}).
                                </p>
                            </div>
                        )}
                        <Input placeholder={__('Reason')} value={reason} onChange={(e) => setReason(e.target.value)} />
                    </div>
                    <div className="grid content-start gap-3">
                        <SmsConfirm endpoint="/admin/confirm-code" code={code} onCode={setCode} error={errors.code} />
                        <Button
                            disabled={code.length !== 6 || reason.trim().length < 5 || zone === timezone.zone}
                            onClick={() =>
                                router.put(
                                    '/admin/comp-plan/timezone',
                                    { zone, from: from || null, reason, code },
                                    { preserveScroll: true, onSuccess: () => setCode('') },
                                )
                            }
                        >
                            {__('Save time zone')}
                        </Button>
                    </div>
                </CardContent>
            )}
        </Card>
    );
}
