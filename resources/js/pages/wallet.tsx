import CommissionLineRow from '@/components/cng/commission-line';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import LocalAmount from '@/components/cng/local-amount';
import PayoutModeBadge, { type PayoutMode } from '@/components/cng/payout-mode-badge';
import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { statusLabel as readable } from '@/lib/status-label';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { type CommissionLine, type DeflationMeter, formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CheckCircle2, CircleDashed, ExternalLink } from 'lucide-react';
import { useState } from 'react';

interface PayoutInfo {
    provider: 'paymenture' | 'payquicker';
    account: string | null;
    blockers: string[];
    portalUrl: string | null;
    walletSignIn: boolean;
    mode: PayoutMode;
    history: { id: number; cents: number; status: 'pending' | 'sent' | 'paid' | 'failed'; at: string | null; failure: string | null }[];
}

const providerName = { paymenture: 'Paymenture', payquicker: 'PayQuicker' } as const;

interface Props {
    available: number;
    held: number;
    earned: number;
    nextRelease: { at: string; cents: number } | null;
    releases: { day: string; cents: number }[];
    deflation: DeflationMeter;
    recent: CommissionLine[];
    paidOut: number;
    frozen: boolean;
    payout: PayoutInfo;
    nextPayout: { on: string | null; estimatedCents: number; automatic: boolean; notes: string[] };
}

/** D8 · Wallet & payouts. */
export default function WalletPage({ available, held, earned, nextRelease, releases, deflation, recent, paidOut, payout, nextPayout }: Props) {
    const { flash } = usePage<SharedData>().props;
    const ready = payout.blockers.length === 0;

    return (
        <AppLayout breadcrumbs={[{ title: __('Wallet & payouts'), href: '/wallet' }]}>
            <Head title={__('Wallet & payouts')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">{__('Wallet & payouts')}</h1>
                <PayoutModeBadge mode={payout.mode} provider={providerName[payout.provider]} />

                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {available < 0 && (
                    <p className="flex gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        {__(
                            'Your balance is negative because commissions already released were reversed (a refund or cancellation). It is recovered from your next commissions; withdrawals are paused until then.',
                        )}
                    </p>
                )}

                <section
                    aria-label={__('Next payout')}
                    className={cn(
                        'flex flex-wrap items-start gap-3 rounded-xl border p-4',
                        nextPayout.notes.length === 0 ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-200 bg-amber-50/60',
                    )}
                >
                    <CalendarClock className="mt-0.5 size-5 shrink-0 text-[#990000]" aria-hidden />
                    <div className="min-w-0 flex-1">
                        <p className="font-semibold">
                            {nextPayout.on
                                ? __('Next payout: :date · estimated :amount', {
                                      date: formatDate(nextPayout.on),
                                      amount: formatCents(nextPayout.estimatedCents),
                                  })
                                : __('Next payout: paid by Finance · estimated :amount', { amount: formatCents(nextPayout.estimatedCents) })}
                        </p>
                        {nextPayout.notes.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {__('Sent automatically to your payout account. The estimate includes money that releases before that day.')}
                            </p>
                        ) : (
                            <ul className="mt-1 grid gap-0.5 text-sm text-amber-900">
                                {nextPayout.notes.map((n) => (
                                    <li key={n} className="flex gap-1.5">
                                        <AlertTriangle className="mt-0.5 size-3.5 shrink-0" aria-hidden /> {__(n)}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </section>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('Withdrawable now')}</CardDescription>
                            <CardTitle className={cn('text-2xl', available < 0 ? 'text-red-700' : 'text-emerald-700')}>
                                {formatCents(available)}
                            </CardTitle>
                            <LocalAmount cents={available} />
                        </CardHeader>
                        <CardContent className="grid gap-2">
                            <p className="text-muted-foreground text-xs">
                                {ready
                                    ? __('Paid to your :provider account in the next payout batch.', { provider: providerName[payout.provider] })
                                    : __('Complete the payout checklist below to get paid.')}
                            </p>
                            <p className="text-muted-foreground text-xs">
                                {__('Paid out to date:')} {formatCents(paidOut)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('In the 13-day hold')}</CardDescription>
                            <CardTitle className="text-2xl">{formatCents(held)}</CardTitle>
                            <LocalAmount cents={held} />
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-sm">
                            {nextRelease ? `${formatCents(nextRelease.cents)} releases ${formatDateTime(nextRelease.at)}` : __('Nothing on hold.')}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('Earned in total')}</CardDescription>
                            <CardTitle className="text-2xl">{formatCents(earned)}</CardTitle>
                            <LocalAmount cents={earned} />
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-sm">
                            {__('After rank matching, deflation, and any reversals.')}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">{__('Deflation this cycle')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <DeflationMeterBar meter={deflation} />
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-[1fr_2fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <CalendarClock className="size-4" /> {__('Upcoming releases')}
                            </CardTitle>
                            <CardDescription>{__('Each commission is released exactly 13 days after the purchase.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {releases.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{__('Nothing scheduled.')}</p>
                            ) : (
                                <ul className="divide-y text-sm">
                                    {releases.map((r) => (
                                        <li key={r.day} className="flex justify-between py-2">
                                            <span>{formatDate(r.day)}</span>
                                            <span className="font-medium tabular-nums">{formatCents(r.cents)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-base">{__('Recent activity')}</CardTitle>
                                <CardDescription>{__('Select a line to see why it is that amount.')}</CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/commissions">{__('Full history')}</Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {recent.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{__('No commissions yet. Share your link to start earning.')}</p>
                            ) : (
                                <ul className="divide-y">
                                    {recent.map((line) => (
                                        <CommissionLineRow key={line.id} line={line} />
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <PayoutSection payout={payout} ready={ready} />
            </div>
        </AppLayout>
    );
}

/** Payout checklist, account link (SMS-confirmed) and payout history. */
function PayoutSection({ payout, ready }: { payout: PayoutInfo; ready: boolean }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState(false);
    const [account, setAccount] = useState('');
    const [code, setCode] = useState('');
    const name = providerName[payout.provider];
    // Sprint 29c · with Paymenture, the tax form and ID check happen in Paymenture.
    const viaPaymenture = payout.provider === 'paymenture';
    const checks: [string, boolean, string | null][] = [
        [__(':name account linked', { name: name }), payout.account !== null, null],
        [
            viaPaymenture ? __('Tax form done in your e-wallet (US: W-9 confirmed)') : __('Tax form (W-9 or W-8BEN) approved'),
            !payout.blockers.some((b) => b.startsWith('W-9')),
            '/kyc-tax',
        ],
        [
            viaPaymenture ? __('Identity verified with Paymenture') : __('ID check approved'),
            !payout.blockers.some((b) => b.startsWith('ID check')),
            '/kyc-tax',
        ],
        [__('Balance not negative'), !payout.blockers.some((b) => b.startsWith(__('Negative'))), null],
    ];

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        {__('Getting paid')}{' '}
                        {ready ? <Badge className="bg-emerald-700">{__('Ready')}</Badge> : <Badge variant="outline">{__('Action needed')}</Badge>}
                    </CardTitle>
                    <CardDescription>
                        {__('Payouts are sent through')} {name}
                        {__('. All of these must be in place.')}
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-3">
                    <ul className="grid gap-1.5 text-sm">
                        {checks.map(([label, ok, href]) => (
                            <li key={label} className="flex items-center gap-2">
                                {ok ? <CheckCircle2 className="size-4 text-emerald-600" /> : <CircleDashed className="size-4 text-amber-600" />}
                                <span className={ok ? '' : 'font-medium'}>{label}</span>
                                {!ok && href && (
                                    <Link href={href} className="text-xs underline">
                                        {__('Do it now')}
                                    </Link>
                                )}
                            </li>
                        ))}
                    </ul>

                    <div className="rounded-lg border p-3 text-sm">
                        <p className="flex items-center justify-between gap-2">
                            <span>
                                {name} {__('account:')} <span className="font-mono">{payout.account ?? 'not linked'}</span>
                            </span>
                            {!editing && (
                                <Button size="sm" variant="outline" onClick={() => setEditing(true)}>
                                    {payout.account ? __('Change') : __('Link account')}
                                </Button>
                            )}
                        </p>
                        {editing && (
                            <div className="mt-3 grid gap-2">
                                <Label htmlFor="acct">
                                    {__('The email or account ID you use with')} {name}
                                </Label>
                                <Input id="acct" value={account} onChange={(e) => setAccount(e.target.value)} />
                                <InputError message={errors.account_ref} />
                                <SmsConfirm endpoint="/account/confirm-code" code={code} onCode={setCode} error={errors.code} />
                                <div className="flex gap-2">
                                    <Button
                                        disabled={account.trim().length < 3 || code.length !== 6}
                                        onClick={() =>
                                            router.post(
                                                '/wallet/payout-account',
                                                { account_ref: account, code },
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () => {
                                                        setEditing(false);
                                                        setAccount('');
                                                        setCode('');
                                                    },
                                                },
                                            )
                                        }
                                    >
                                        {__('Save account')}
                                    </Button>
                                    <Button variant="ghost" onClick={() => setEditing(false)}>
                                        {__('Cancel')}
                                    </Button>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    {__('We confirm this change with a code by text, so nobody else can redirect your money.')}
                                </p>
                            </div>
                        )}
                    </div>
                    {payout.walletSignIn ? (
                        <a href="/wallet/paymenture" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm underline">
                            {payout.mode === 'test' ? __('Open my Paymenture wallet (test)') : __('Open my Paymenture wallet')}{' '}
                            <ExternalLink className="size-3.5" />
                        </a>
                    ) : (
                        payout.portalUrl && (
                            <a href={payout.portalUrl} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm underline">
                                {__('Open your')} {name} {__('account')} <ExternalLink className="size-3.5" />
                            </a>
                        )
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">{__('Payout history')}</CardTitle>
                </CardHeader>
                <CardContent>
                    {payout.history.length === 0 ? (
                        <p className="text-muted-foreground text-sm">{__('No payouts yet.')}</p>
                    ) : (
                        <table className="w-full text-sm">
                            <tbody>
                                {payout.history.map((p) => (
                                    <tr key={p.id} className="border-t">
                                        <td className="py-1.5">
                                            {formatDateTime(p.at)}
                                            {p.failure && (
                                                <span className="block text-xs text-red-700">
                                                    {p.failure} {__('The money is back in your wallet.')}
                                                </span>
                                            )}
                                        </td>
                                        <td>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    p.status === 'failed' && 'border-red-300 text-red-700',
                                                    p.status === 'paid' && 'border-emerald-300 text-emerald-700',
                                                )}
                                            >
                                                {readable(p.status)}
                                            </Badge>
                                        </td>
                                        <td className="text-right">{formatCents(p.cents)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
