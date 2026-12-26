import ChartCard from '@/components/cng/charts/chart-card';
import KpiTile from '@/components/cng/charts/kpi-tile';
import { VIZ } from '@/components/cng/charts/theme';
import PayoutModeBadge from '@/components/cng/payout-mode-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { __ } from '@/lib/i18n';
import { formatCents } from '@/lib/money';
import { type SharedData } from '@/types';
import { formatDateTime } from '@/types/commerce';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowDownLeft, ArrowLeft, ArrowUpRight, Banknote, Landmark, Wallet } from 'lucide-react';

interface Props {
    balance: number;
    credited: number;
    withdrawn: number;
    account: string | null;
    history: { id: string; kind: 'payout' | 'withdrawal'; cents: number; at: string | null; ref: string }[];
}

const STEPS = [
    ['Commissions are earned', 'Sales in your team earn commissions. They wait in the 13-day hold, then become withdrawable on Wallet & payouts.'],
    ['CNG sends the payout', 'Finance approves the payout batch (or automatic payouts run). Each payout goes to your Paymenture wallet.'],
    ['Money arrives in Paymenture', 'It shows here as a payout from Charm Network Global.'],
    ['You withdraw to your bank', 'In Paymenture you move the money to your bank account or card whenever you like.'],
] as const;

/** Sprint 28a · simulated Paymenture wallet for test mode, so the team can see the flow before keys arrive. */
export default function PaymentureTestWallet({ balance, credited, withdrawn, account, history }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ amount: '', bank_last4: '' });

    return (
        <AppLayout
            breadcrumbs={[
                { title: __('Wallet & payouts'), href: '/wallet' },
                { title: __('Paymenture wallet (test)'), href: '/wallet/paymenture' },
            ]}
        >
            <Head title={__('Paymenture wallet (test)')} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <Button asChild variant="ghost" size="sm">
                        <Link href="/wallet">
                            <ArrowLeft className="size-4" /> {__('Wallet & payouts')}
                        </Link>
                    </Button>
                    <h1 className="text-2xl font-semibold tracking-tight">{__('My Paymenture wallet')}</h1>
                    {account && <span className="text-muted-foreground text-sm">{account}</span>}
                </div>

                <PayoutModeBadge mode="test" provider="Paymenture" />

                {flash?.status && (
                    <p className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                        {flash.status}
                    </p>
                )}

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
                    <KpiTile
                        hero
                        label={__('Balance')}
                        value={formatCents(balance)}
                        icon={Wallet}
                        color={VIZ.active}
                        hint={__('Ready to withdraw')}
                    />
                    <KpiTile
                        label={__('Received from CNG')}
                        value={formatCents(credited)}
                        icon={ArrowDownLeft}
                        color={VIZ.books}
                        hint={__('Test payouts')}
                    />
                    <KpiTile
                        label={__('Withdrawn to bank')}
                        value={formatCents(withdrawn)}
                        icon={Landmark}
                        color={VIZ.clothing}
                        hint={__('Test withdrawals')}
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                    <ChartCard title={__('Transactions')} subtitle={__('Payouts from Charm Network Global and your withdrawals')}>
                        {history.length === 0 ? (
                            <p className="text-muted-foreground py-8 text-center text-sm">
                                {__('No payouts yet. When CNG runs a payout, it appears here.')}
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {history.map((h) => (
                                    <li key={h.id} className="flex items-center gap-3 py-2.5 text-sm">
                                        <span
                                            className="grid size-9 shrink-0 place-items-center rounded-full text-white"
                                            style={{ background: h.kind === 'payout' ? VIZ.active : VIZ.clothing }}
                                            aria-hidden
                                        >
                                            {h.kind === 'payout' ? <ArrowDownLeft className="size-4" /> : <ArrowUpRight className="size-4" />}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium">
                                                {h.kind === 'payout' ? __('Payout from Charm Network Global') : __('Withdrawal to bank')}
                                            </span>
                                            <span className="text-muted-foreground block truncate text-xs">
                                                {formatDateTime(h.at)} · {h.ref}
                                            </span>
                                        </span>
                                        <b className={h.cents >= 0 ? 'text-emerald-700 tabular-nums dark:text-emerald-400' : 'tabular-nums'}>
                                            {h.cents >= 0 ? '+' : ''}
                                            {formatCents(h.cents)}
                                        </b>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </ChartCard>

                    <div className="grid content-start gap-4">
                        <ChartCard title={__('Withdraw to bank (test)')} subtitle={__('In live mode you do this inside Paymenture.')}>
                            <form
                                className="grid gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post('/wallet/paymenture/test-withdraw', { preserveScroll: true, onSuccess: () => form.reset() });
                                }}
                            >
                                <label className="grid gap-1 text-sm">
                                    {__('Amount')}
                                    <Input
                                        inputMode="decimal"
                                        placeholder="50.00"
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                    <InputError message={form.errors.amount} />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    {__('Bank account (last 4 digits)')}
                                    <Input
                                        inputMode="numeric"
                                        maxLength={4}
                                        placeholder="1234"
                                        value={form.data.bank_last4}
                                        onChange={(e) => form.setData('bank_last4', e.target.value.replace(/\D/g, ''))}
                                    />
                                    <InputError message={form.errors.bank_last4} />
                                </label>
                                <Button type="submit" disabled={form.processing || balance <= 0} className="bg-[#990000] hover:bg-[#7a0000]">
                                    <Banknote className="size-4" /> {__('Withdraw (test)')}
                                </Button>
                            </form>
                        </ChartCard>

                        <ChartCard title={__('How payouts work')}>
                            <ol className="grid gap-3">
                                {STEPS.map(([title, body], i) => (
                                    <li key={title} className="flex gap-3 text-sm">
                                        <span className="grid size-7 shrink-0 place-items-center rounded-full bg-[#990000] text-xs font-bold text-white">
                                            {i + 1}
                                        </span>
                                        <span>
                                            <span className="block font-semibold">{__(title)}</span>
                                            <span className="text-muted-foreground">{__(body)}</span>
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </ChartCard>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
