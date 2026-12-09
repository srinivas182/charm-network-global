import CommissionLineRow from '@/components/cng/commission-line';
import DeflationMeterBar from '@/components/cng/deflation-meter';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatCents } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type CommissionLine, type DeflationMeter, formatDate, formatDateTime } from '@/types/commerce';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, CalendarClock } from 'lucide-react';

interface Props {
    available: number;
    held: number;
    earned: number;
    nextRelease: { at: string; cents: number } | null;
    releases: { day: string; cents: number }[];
    deflation: DeflationMeter;
    recent: CommissionLine[];
}

/** D8 · Wallet & payouts. */
export default function WalletPage({ available, held, earned, nextRelease, releases, deflation, recent }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Wallet & payouts', href: '/wallet' }]}>
            <Head title="Wallet & payouts" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">Wallet &amp; payouts</h1>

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
                            <Button disabled className="w-full">
                                Withdraw in Paymenture
                            </Button>
                            <p className="text-muted-foreground text-xs">Withdrawals through Paymenture switch on with payouts next week.</p>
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
            </div>
        </AppLayout>
    );
}
