import AlertChoices, { type AlertChoicesData } from '@/components/cng/alert-choices';
import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatDate, formatDateTime } from '@/types/commerce';
import { Head, router, usePage } from '@inertiajs/react';
import { Download, KeyRound, Laptop, LogOut, Mail, MessageSquare, ShieldCheck, Undo2 } from 'lucide-react';
import { useState } from 'react';

type Channel = 'sms_marketing' | 'email_marketing';

interface Props {
    recoveryCodes: { left: number; new: string[] | null };
    isMember: boolean;
    cancelMembership: { until: string; refundCents: number } | null;
    sessions: { id: number; device: string; ip: string | null; lastSeen: string; current: boolean }[];
    events: { id: number; what: string; device: string | null; ip: string | null; newDevice: boolean; at: string }[];
    consents: Record<Channel, { granted: boolean; at: string | null; source: string | null }>;
    wording: Record<Channel, string>;
    hasPhone: boolean;
    alerts: AlertChoicesData | null;
    requests: {
        id: number;
        reference: string;
        type: 'export' | 'delete';
        status: 'received' | 'completed' | 'denied';
        dueOn: string;
        response: string | null;
        downloadable: boolean;
        expiresAt: string | null;
        at: string | null;
    }[];
    stepUpEndpoint: string;
}

const statusTone = {
    received: 'border-sky-300 text-sky-800',
    completed: 'border-emerald-300 text-emerald-700',
    denied: 'border-red-300 text-red-700',
} as const;

/** D13 · Security & privacy. */
export default function Security({
    sessions,
    events,
    consents,
    wording,
    hasPhone,
    alerts,
    requests,
    stepUpEndpoint,
    isMember,
    cancelMembership,
    recoveryCodes,
}: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const others = sessions.filter((s) => !s.current).length;

    return (
        <AppLayout breadcrumbs={[{ title: __('Security & privacy'), href: '/security' }]}>
            <Head title={__('Security & privacy')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('Security & privacy')}</h1>
                    <p className="text-muted-foreground text-sm">{__('Where you are signed in, your marketing choices, and your data.')}</p>
                </div>
                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-2">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Laptop className="size-4" /> {__("Where you're signed in")}
                                </CardTitle>
                                <CardDescription>{__("Don't recognize one? Sign it out, then change your password.")}</CardDescription>
                            </div>
                            <div className="flex shrink-0 flex-col items-end gap-1.5">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={others === 0}
                                    onClick={() => router.post('/security/sessions', {}, { preserveScroll: true })}
                                >
                                    {__('Sign out all others')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => {
                                        if (window.confirm(__('Sign out on every device, including this one? You will need to sign in again.'))) {
                                            router.post('/security/sessions', { everywhere: true });
                                        }
                                    }}
                                >
                                    <LogOut className="size-4" /> {__('Sign out everywhere')}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <ul className="grid gap-2 text-sm">
                                {sessions.map((s) => (
                                    <li key={s.id} className="flex items-center justify-between gap-2 border-t pt-2">
                                        <span>
                                            {s.device} {s.current && <Badge className="ml-1 bg-emerald-700">{__('This device')}</Badge>}
                                            <span className="text-muted-foreground block text-xs">
                                                {s.ip ?? 'unknown address'} {__('· active')} {formatDateTime(s.lastSeen)}
                                            </span>
                                        </span>
                                        {!s.current && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => router.post('/security/sessions', { session: s.id }, { preserveScroll: true })}
                                            >
                                                {__('Sign out')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                                {sessions.length === 0 && <li className="text-muted-foreground">{__('Only this device.')}</li>}
                            </ul>
                        </CardContent>
                    </Card>

                    <RecoveryCodesCard left={recoveryCodes.left} fresh={recoveryCodes.new} />
                    {cancelMembership && <CancelMembershipCard offer={cancelMembership} />}

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShieldCheck className="size-4" /> {__('Recent security activity')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {events.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{__('Nothing yet.')}</p>
                            ) : (
                                <ul className="grid gap-2 text-sm">
                                    {events.map((e) => (
                                        <li key={e.id} className="border-t pt-2">
                                            {e.what} {e.newDevice && <Badge variant="outline">{__('new device')}</Badge>}
                                            <span className="text-muted-foreground block text-xs">
                                                {formatDateTime(e.at)} · {e.device ?? 'unknown device'} · {e.ip ?? ''}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {alerts && <AlertChoices data={alerts} error={errors.alerts} />}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{__('Marketing messages')}</CardTitle>
                        <CardDescription>
                            {__(
                                'Sign-in codes, receipts, and account notices are not marketing and always arrive. You can change these choices at any time.',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        {(['sms_marketing', 'email_marketing'] as Channel[]).map((ch) => {
                            const on = consents[ch].granted;
                            const disabled = ch === 'sms_marketing' && !hasPhone && !on;

                            return (
                                <div key={ch} className={cn('grid gap-2 rounded-lg border p-3', on && 'border-[#990000]')}>
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="flex items-center gap-2 font-medium">
                                            {ch === 'sms_marketing' ? <MessageSquare className="size-4" /> : <Mail className="size-4" />}
                                            {ch === 'sms_marketing' ? __('Texts with news and offers') : __('Emails with news and offers')}
                                        </p>
                                        <Button
                                            size="sm"
                                            variant={on ? 'outline' : 'default'}
                                            disabled={disabled}
                                            onClick={() => router.post('/security/consent', { channel: ch, granted: !on }, { preserveScroll: true })}
                                        >
                                            {on ? __('Turn off') : __('Turn on')}
                                        </Button>
                                    </div>
                                    <p className="text-muted-foreground text-xs">{wording[ch]}</p>
                                    <p className="text-xs">
                                        {on ? 'On' : __('Off')}
                                        {consents[ch].at && ` since ${formatDateTime(consents[ch].at)}`}
                                        {consents[ch].source === 'sms_reply' && ' (you replied STOP)'}
                                        {consents[ch].source === 'mailchimp' && ' (you unsubscribed from an email)'}
                                    </p>
                                </div>
                            );
                        })}
                        <InputError message={errors.channel} />
                    </CardContent>
                </Card>

                <DataCard requests={requests} stepUpEndpoint={stepUpEndpoint} isMember={isMember} errors={errors} />
            </div>
        </AppLayout>
    );
}

function DataCard({
    requests,
    stepUpEndpoint,
    isMember,
    errors,
}: {
    requests: Props['requests'];
    stepUpEndpoint: string;
    isMember: boolean;
    errors: Record<string, string>;
}) {
    const [type, setType] = useState<'export' | 'delete' | null>(null);
    const [code, setCode] = useState('');
    const openDelete = requests.some((r) => r.type === 'delete' && r.status === 'received');

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">{__('Your data')}</CardTitle>
                <CardDescription>
                    {__('Ask for a copy of the personal data we hold, or for its deletion. We confirm it is you with a code by text.')}
                    {isMember && ' Records the law requires us to keep (orders, commissions, tax forms) stay under an anonymous member number.'}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                {type === null ? (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => setType('export')}>
                            <Download className="size-4" /> {__('Download a copy of my data')}
                        </Button>
                        <Button variant="outline" className="text-red-700" disabled={openDelete} onClick={() => setType('delete')}>
                            {__('Delete my personal data')}
                        </Button>
                    </div>
                ) : (
                    <div className="grid gap-3 rounded-lg border p-3 md:grid-cols-2">
                        <div className="text-sm">
                            {type === 'export' ? (
                                <p>{__('Your file (JSON) is ready straight after you confirm. You can download it for 7 days.')}</p>
                            ) : (
                                <p>
                                    {__(
                                        'Our team reviews deletion requests and replies within 45 days. Once carried out you can no longer sign in, auto-ship stops, and saved cards are removed. Any commissions still owed should be paid out first.',
                                    )}
                                </p>
                            )}
                            <InputError message={errors.type} />
                        </div>
                        <div className="grid content-start gap-2">
                            <SmsConfirm endpoint={stepUpEndpoint} code={code} onCode={setCode} error={errors.code} />
                            <div className="flex gap-2">
                                <Button
                                    variant={type === 'delete' ? 'destructive' : 'default'}
                                    disabled={code.length !== 6}
                                    onClick={() =>
                                        router.post(
                                            '/security/privacy',
                                            { type, code },
                                            {
                                                preserveScroll: true,
                                                onSuccess: () => {
                                                    setType(null);
                                                    setCode('');
                                                },
                                            },
                                        )
                                    }
                                >
                                    {type === 'export' ? __('Prepare my copy') : __('Send deletion request')}
                                </Button>
                                <Button variant="ghost" onClick={() => setType(null)}>
                                    {__('Cancel')}
                                </Button>
                            </div>
                        </div>
                    </div>
                )}

                {requests.length > 0 && (
                    <table className="w-full text-sm">
                        <tbody>
                            {requests.map((r) => (
                                <tr key={r.id} className="border-t align-top">
                                    <td className="py-2">
                                        <span className="font-medium">{r.type === 'export' ? __('Copy of my data') : __('Deletion')}</span> ·{' '}
                                        {r.reference}
                                        <span className="text-muted-foreground block text-xs">
                                            {__('Asked')} {formatDateTime(r.at)}
                                            {r.status === 'received' && __(' · reply due by :dueOn', { dueOn: formatDate(r.dueOn) })}
                                        </span>
                                        {r.response && <span className="block text-xs">{r.response}</span>}
                                    </td>
                                    <td className="py-2 text-right">
                                        {r.downloadable ? (
                                            <Button asChild size="sm">
                                                <a href={`/security/privacy/${r.id}/download`}>
                                                    <Download className="size-4" /> {__('Download')}
                                                </a>
                                            </Button>
                                        ) : (
                                            <Badge variant="outline" className={statusTone[r.status]}>
                                                {r.status === 'completed' && r.type === 'export' ? 'expired' : r.status}
                                            </Badge>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </CardContent>
        </Card>
    );
}

/** One-time codes for signing in when the phone is not at hand. Created here, shown once. */
function RecoveryCodesCard({ left, fresh }: { left: number; fresh: string[] | null }) {
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);
    const create = () => {
        setBusy(true);
        router.post(
            '/security/recovery-codes',
            { password },
            {
                preserveScroll: true,
                onError: (e) => setError(e.password),
                onSuccess: () => {
                    setPassword('');
                    setError(undefined);
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <KeyRound className="size-4" /> {__('Recovery codes')}
                </CardTitle>
                <CardDescription>
                    {__('Use one to sign in if you cannot get the text message. Each code works once.')}{' '}
                    {left > 0 ? __(':count unused codes left.', { count: left }) : __('You have no recovery codes yet.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                {fresh && fresh.length > 0 && (
                    <div className="rounded-lg border border-amber-300 bg-amber-50 p-3">
                        <p className="mb-2 text-sm font-medium text-amber-900">{__('Save these now. They are shown only once.')}</p>
                        <ul className="grid grid-cols-2 gap-1 font-mono text-sm">
                            {fresh.map((c) => (
                                <li key={c}>{c}</li>
                            ))}
                        </ul>
                    </div>
                )}
                <div className="flex flex-wrap items-end gap-2">
                    <label className="grid gap-1 text-sm">
                        {__('Your password')}
                        <input
                            type="password"
                            autoComplete="current-password"
                            className="border-input bg-background h-9 rounded-md border px-3"
                            value={password}
                            onChange={(e) => setPassword(e.target.value)}
                        />
                    </label>
                    <Button type="button" variant="outline" disabled={busy || password === ''} onClick={create}>
                        {left > 0 ? __('Replace my recovery codes') : __('Create recovery codes')}
                    </Button>
                </div>
                <InputError message={error} />
            </CardContent>
        </Card>
    );
}

/** Sprint 24d · New members can cancel on their own within 3 business days, for a full refund. */
function CancelMembershipCard({ offer }: { offer: { until: string; refundCents: number } }) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const [open, setOpen] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState(false);

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Undo2 className="size-4" /> {__('Changed your mind?')}
                </CardTitle>
                <CardDescription>
                    {__('You can cancel your membership until :date for a full refund of :amount. Your account closes and auto-ship stops.', {
                        date: formatDateTime(offer.until),
                        amount: formatCents(offer.refundCents),
                    })}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                {!open ? (
                    <Button variant="outline" className="w-fit" onClick={() => setOpen(true)}>
                        {__('Cancel my membership')}
                    </Button>
                ) : (
                    <>
                        <label className="flex items-start gap-2 text-sm">
                            <input type="checkbox" className="mt-1" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} />
                            {__('I understand my account will be closed, my place in the team is given up, and I will be signed out.')}
                        </label>
                        <SmsConfirm endpoint="/account/confirm-code" code={code} onCode={setCode} error={errors.code} />
                        <InputError message={errors.cancel ?? errors.confirm} />
                        <Button
                            variant="destructive"
                            className="w-fit"
                            disabled={busy || !confirm || code.length !== 6}
                            onClick={() =>
                                router.post(
                                    '/security/cancel-membership',
                                    { code, confirm },
                                    { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
                                )
                            }
                        >
                            {__('Cancel and refund :amount', { amount: formatCents(offer.refundCents) })}
                        </Button>
                    </>
                )}
            </CardContent>
        </Card>
    );
}
