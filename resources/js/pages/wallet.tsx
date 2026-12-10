import CommissionLineRow from '@/components/cng/commission-line';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import SmsConfirm from '@/components/cng/sms-confirm';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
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
}

/** D8 · Wallet & payouts. */
export default function WalletPage({ available, held, earned, nextRelease, releases, deflation, recent, paidOut, payout }: Props) {
    const { flash } = usePage<SharedData>().props;
    const ready = payout.blockers.length === 0;

    return (
        <AppLayout breadcrumbs={[{ title: 'Wallet & payouts', href: '/wallet' }]}>
            <Head title="Wallet & payouts" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">Wallet &amp; payouts</h1>

                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{flash.status}</p>
                )}
                {available < 0 && (
                    <p className="flex gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        Your balance is negative because commissions already released were reversed (a refund or cancellation). It is recovered from
                        your next commissions; withdrawals are paused until then.
                    </p>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">Withdrawable now</CardDescription>
                            <CardTitle className={cn('text-2xl', available < 0 ? 'text-red-700' : 'text-emerald-700')}>
                                {formatCents(available)}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-2">
                            <p className="text-muted-foreground text-xs">
                                {ready
                                    ? `Paid to your ${providerName[payout.provider]} account in the next payout batch.`
                                    : 'Complete the payout checklist below to get paid.'}
                            </p>
                            <p className="text-muted-foreground text-xs">Paid out to date: {formatCents(paidOut)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">In the 13-day hold</CardDescription>
                            <CardTitle className="text-2xl">{formatCents(held)}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-sm">
                            {nextRelease ? `${formatCents(nextRelease.cents)} releases ${formatDateTime(nextRelease.at)}` : 'Nothing on hold.'}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">Earned in total</CardDescription>
                            <CardTitle className="text-2xl">{formatCents(earned)}</CardTitle>
                        </CardHeader>
                        <CardContent className="text-muted-foreground text-sm">After rank matching, deflation and any reversals.</CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardDescription className="text-xs font-semibold tracking-wide uppercase">Deflation this cycle</CardDescription>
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
                                <CalendarClock className="size-4" /> Upcoming releases
                            </CardTitle>
                            <CardDescription>Each commission is released exactly 13 days after the purchase.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {releases.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Nothing scheduled.</p>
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
                                <CardTitle className="text-base">Recent activity</CardTitle>
                                <CardDescription>Select a line to see why it is that amount.</CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/commissions">Full history</Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {recent.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No commissions yet. Share your link to start earning.</p>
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
    const checks: [string, boolean, string | null][] = [
        [`${name} account linked`, payout.account !== null, null],
        ['Tax form (W-9 or W-8BEN) approved', !payout.blockers.some((b) => b.startsWith('W-9')), '/kyc-tax'],
        ['ID check approved', !payout.blockers.some((b) => b.startsWith('ID check')), '/kyc-tax'],
        ['Balance not negative', !payout.blockers.some((b) => b.startsWith('Negative')), null],
    ];

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        Getting paid {ready ? <Badge className="bg-emerald-600">Ready</Badge> : <Badge variant="outline">Action needed</Badge>}
                    </CardTitle>
                    <CardDescription>Payouts are sent through {name}. All of these must be in place.</CardDescription>
                </CardHeader>
                <CardContent className="grid gap-3">
                    <ul className="grid gap-1.5 text-sm">
                        {checks.map(([label, ok, href]) => (
                            <li key={label} className="flex items-center gap-2">
                                {ok ? <CheckCircle2 className="size-4 text-emerald-600" /> : <CircleDashed className="size-4 text-amber-600" />}
                                <span className={ok ? '' : 'font-medium'}>{label}</span>
                                {!ok && href && (
                                    <Link href={href} className="text-xs underline">
                                        Do it now
                                    </Link>
                                )}
                            </li>
                        ))}
                    </ul>

                    <div className="rounded-lg border p-3 text-sm">
                        <p className="flex items-center justify-between gap-2">
                            <span>
                                {name} account: <span className="font-mono">{payout.account ?? 'not linked'}</span>
                            </span>
                            {!editing && (
                                <Button size="sm" variant="outline" onClick={() => setEditing(true)}>
                                    {payout.account ? 'Change' : 'Link account'}
                                </Button>
                            )}
                        </p>
                        {editing && (
                            <div className="mt-3 grid gap-2">
                                <Label htmlFor="acct">The email or account ID you use with {name}</Label>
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
                                        Save account
                                    </Button>
                                    <Button variant="ghost" onClick={() => setEditing(false)}>
                                        Cancel
                                    </Button>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    We confirm this change with a code by text, so nobody else can redirect your money.
                                </p>
                            </div>
                        )}
                    </div>
                    {payout.portalUrl && (
                        <a href={payout.portalUrl} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm underline">
                            Open your {name} account <ExternalLink className="size-3.5" />
                        </a>
                    )}
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Payout history</CardTitle>
                </CardHeader>
                <CardContent>
                    {payout.history.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No payouts yet.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <tbody>
                                {payout.history.map((p) => (
                                    <tr key={p.id} className="border-t">
                                        <td className="py-1.5">
                                            {formatDateTime(p.at)}
                                            {p.failure && (
                                                <span className="block text-xs text-red-700">{p.failure} The money is back in your wallet.</span>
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
                                                {p.status}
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
