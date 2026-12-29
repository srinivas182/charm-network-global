<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Api\ApiResources;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Markets\Markets;
use App\Domain\Members\Member;
use App\Domain\Payouts\Paymenture\PaymentureCompliance;
use App\Domain\Payouts\Paymenture\PaymentureKyc;
use App\Domain\Risk\RiskHolds;
use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;
use App\Jobs\SendPayout;
use App\Models\User;
use App\Notifications\PayoutUpdate;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Payouts (M9, A7). Each day a draft batch collects every member whose released balance has
 * reached the minimum and who passes the payout gates:
 *  - a confirmed payout account at the chosen provider;
 *  - an approved W-9 or W-8BEN;
 *  - an approved KYC check (when the plan requires it);
 *  - no negative balance.
 * Finance funds the provider and approves the batch with the funding reference and an SMS
 * code. Approval moves the money out of the wallets (ledger "payout" lines); a payout that
 * fails comes back to the wallet ("payout_return").
 */
final class PayoutService
{
    public function __construct(
        private readonly Wallet $wallet,
        private readonly PayoutProviders $providers,
        private readonly CompPlanRepository $plans,
        private readonly AuditLogger $audit,
        private readonly Webhooks $webhooks,
        private readonly Markets $markets,
    ) {}

    /**
     * Why a member cannot be paid yet (empty = can be paid).
     *
     * @return list<string>
     */
    public function blockers(Member $member): array
    {
        return $this->blockersFor([$member->id])[$member->id] ?? [];
    }

    /**
     * The same checks for many members at once: a handful of queries per 1,000 members,
     * so a payout draft for tens of thousands of members takes seconds.
     *
     * @param  list<int>  $memberIds
     * @return array<int, list<string>> member id => reasons (empty = can be paid)
     */
    public function blockersFor(array $memberIds, ?bool $kycRequired = null): array
    {
        $kycRequired ??= $this->plans->current()->rule('kyc_required_for_payout') === true;
        $provider = $this->accountProvider();
        $now = CarbonImmutable::now();
        $out = [];
        $paymentureMode = $provider === 'paymenture' && app(PaymentureKyc::class)->inUse();

        foreach (array_chunk($memberIds, 1000) as $chunk) {
            $accounts = array_flip(PayoutAccount::query()->whereIn('member_id', $chunk)->where('provider', $provider)->whereNull('replaced_at')->pluck('member_id')->all());
            $forms = array_flip(TaxForm::query()->whereIn('member_id', $chunk)->where('status', TaxForm::APPROVED)->pluck('member_id')->all());
            $kyc = $kycRequired ? array_flip(KycCheck::query()->whereIn('member_id', $chunk)->where('status', 'approved')->pluck('member_id')->all()) : [];
            $holds = app(RiskHolds::class)->for($chunk);
            $countries = Member::query()->whereIn('id', $chunk)->pluck('country', 'id')->all();
            // Sprint 29c · with Paymenture, identity checks and tax forms happen in Paymenture.
            $viaPaymenture = $paymentureMode
                ? PaymentureCompliance::query()->whereIn('member_id', $chunk)->get(['member_id', 'kyc_status', 'w9_confirmed_at'])->keyBy('member_id')->all()
                : null;
            $negative = array_flip(DB::table('commission_entries')->whereIn('member_id', $chunk)->where('release_at', '<=', $now)
                ->groupBy('member_id')->havingRaw('SUM(net_cents) < 0')->pluck('member_id')->all());

            foreach ($chunk as $id) {
                $reasons = [];

                if (! isset($accounts[$id])) {
                    $reasons[] = 'No payout account linked';
                }

                if ($viaPaymenture !== null) {
                    $record = $viaPaymenture[$id] ?? null;
                    $us = strtoupper((string) ($countries[$id] ?? 'US')) === 'US';

                    // Paymenture holds e-wallet withdrawals until a US member's W-9 is done, but its API payouts
                    // (including automatic bank withdrawal) are not held; so US members confirm it first.
                    if ($us && ! isset($forms[$id]) && $record?->w9_confirmed_at === null) {
                        $reasons[] = 'W-9 not confirmed in the Paymenture e-wallet';
                    }

                    if ($kycRequired && ! isset($kyc[$id]) && $record?->kyc_status !== PaymentureCompliance::VERIFIED) {
                        $reasons[] = 'ID check with Paymenture not verified';
                    }
                } else {
                    if (! isset($forms[$id])) {
                        $reasons[] = 'W-9 / W-8BEN not approved';
                    }

                    if ($kycRequired && ! isset($kyc[$id])) {
                        $reasons[] = 'ID check (KYC) not approved';
                    }
                }

                if (isset($negative[$id])) {
                    $reasons[] = 'Negative balance: withdrawals frozen until recovered';
                }

                if (! $this->markets->payoutsAvailable(isset($countries[$id]) ? (string) $countries[$id] : null, $provider)) {
                    $reasons[] = 'Payouts are not available in your country yet';
                }

                if (isset($holds[$id])) {
                    $reasons[] = 'Held for review (risk case #'.implode(', #', $holds[$id]).')';
                }

                $out[$id] = $reasons;
            }
        }

        return $out;
    }

    public function account(Member $member): ?PayoutAccount
    {
        return PayoutAccount::query()->where(['member_id' => $member->id, 'provider' => $this->accountProvider()])->whereNull('replaced_at')->latest('id')->first();
    }

    /** Links (or replaces) the member's payout account. The caller has checked an SMS code. */
    public function linkAccount(Member $member, string $accountRef, User $actor): PayoutAccount
    {
        return DB::transaction(function () use ($member, $accountRef, $actor): PayoutAccount {
            $provider = $this->accountProvider();
            PayoutAccount::query()->where(['member_id' => $member->id, 'provider' => $provider])->whereNull('replaced_at')->update(['replaced_at' => now()]);
            $account = PayoutAccount::create(['member_id' => $member->id, 'provider' => $provider, 'account_ref' => trim($accountRef), 'confirmed_at' => now()]);
            $this->audit->record('payouts.account_linked', $member, null, ['provider' => $provider, 'account' => $account->masked()], $actor);

            if ($provider === 'payquicker') {
                PayQuicker\EnsurePayQuickerPayee::dispatch($account->id)->afterCommit();
            } elseif ($provider === 'paymenture') {
                Paymenture\EnsurePaymentureUser::dispatch($account->id)->afterCommit();
            }

            return $account;
        });
    }

    /**
     * Builds (or refreshes) today's draft batch.
     *
     * @return array{batch: PayoutBatch|null, blocked: list<array{memberId: int, name: string, cents: int, reasons: list<string>}>}
     */
    public function draft(): array
    {
        return DB::transaction(function (): array {
            $minimum = (int) $this->plans->current()->rule('payout_minimum_cents');
            $now = CarbonImmutable::now();
            $provider = $this->providers->chosen();

            $balances = DB::table('commission_entries')->select('member_id', DB::raw('SUM(net_cents) as available'))
                ->where('release_at', '<=', $now)->groupBy('member_id')->havingRaw('SUM(net_cents) >= ?', [$minimum])->get();

            $batch = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->where('automatic', false)->lockForUpdate()->first();
            $batch?->payouts()->delete();
            $amounts = $balances->pluck('available', 'member_id')->map(fn ($c): int => (int) $c)->all();
            $ids = array_map('intval', array_keys($amounts));
            $reasons = $this->blockersFor($ids);
            $blocked = [];
            $items = [];

            foreach (array_chunk($ids, 1000) as $chunk) {
                $names = DB::table('members')->join('users', 'users.id', '=', 'members.user_id')->whereIn('members.id', $chunk)->pluck('users.name', 'members.id');
                $accounts = PayoutAccount::query()->whereIn('member_id', $chunk)->where('provider', $provider)->whereNull('replaced_at')->orderBy('id')->pluck('id', 'member_id');

                foreach ($chunk as $id) {
                    $cents = $amounts[$id];

                    if (($reasons[$id] ?? []) !== []) {
                        $blocked[] = ['memberId' => $id, 'name' => (string) ($names[$id] ?? ''), 'cents' => $cents, 'reasons' => $reasons[$id]];

                        continue;
                    }

                    $items[] = ['member_id' => $id, 'payout_account_id' => (int) $accounts[$id], 'amount_cents' => $cents];
                }
            }

            if ($items === []) {
                $batch?->forceFill(['count' => 0, 'total_cents' => 0])->save();

                return ['batch' => $batch, 'blocked' => $blocked];
            }

            $batch ??= PayoutBatch::create(['provider' => $provider]);
            $stamp = now();

            foreach (array_chunk($items, 1000) as $rows) {
                Payout::query()->insert(array_map(fn (array $r): array => $r + ['payout_batch_id' => $batch->id, 'status' => Payout::PENDING, 'created_at' => $stamp, 'updated_at' => $stamp], $rows));
            }

            $batch->forceFill(['provider' => $provider, 'count' => count($items), 'total_cents' => array_sum(array_column($items, 'amount_cents'))])->save();

            return ['batch' => $batch->refresh(), 'blocked' => $blocked];
        });
    }

    /** Approves a funded draft batch. Amounts are re-checked against each wallet at this moment. */
    /** A null actor is the automatic payout run (24b). */
    public function approve(PayoutBatch $batch, string $fundingReference, ?User $actor): PayoutBatch
    {
        $batch = DB::transaction(function () use ($batch, $fundingReference, $actor): PayoutBatch {
            $batch = PayoutBatch::query()->with('payouts.member')->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($batch->status !== PayoutBatch::DRAFT || $batch->count === 0) {
                throw new InvalidArgumentException('Only a draft batch with payouts can be approved.');
            }

            $provider = $this->providers->active(); // refuses in production if the provider is not connected
            $now = CarbonImmutable::now();
            $total = 0;

            foreach ($batch->payouts as $payout) {
                Member::query()->whereKey($payout->member_id)->lockForUpdate()->first();
                $available = $this->wallet->balances($payout->member, $now)['available']->cents;
                $amount = min($available, $payout->amount_cents);

                if ($amount < 1 || $this->blockers($payout->member) !== []) {
                    $payout->delete();

                    continue;
                }

                $payout->forceFill(['amount_cents' => $amount])->save();
                $total += $amount;

                CommissionEntry::create([
                    'member_id' => $payout->member_id,
                    'kind' => CommissionEntry::PAYOUT,
                    'source_type' => 'payout',
                    'source_id' => $payout->id,
                    'source_ref' => 'PAYOUT-'.$batch->id,
                    'rule_code' => 'payout',
                    'rule_detail' => 'Paid out to your '.ucfirst($provider->name()).' account',
                    'gross_cents' => -$amount,
                    'net_cents' => -$amount,
                    'plan_version' => $this->plans->current()->version,
                    'earned_at' => $now,
                    'release_at' => $now,
                ]);
            }

            $batch->forceFill([
                'status' => PayoutBatch::APPROVED,
                'provider' => $provider->name(),
                'count' => $batch->payouts()->count(),
                'total_cents' => $total,
                'funding_reference' => $fundingReference,
                'approved_by' => $actor?->id,
                'approved_at' => $now,
            ])->save();

            $this->audit->record('payouts.batch_approved', $batch, 'Funding reference '.$fundingReference, ['total' => Money::cents($total)->format(), 'count' => $batch->count], $actor);

            return $batch;
        });

        foreach ($batch->payouts()->with('member.user')->get() as $payout) {
            SendPayout::dispatch($payout->id);
            $payout->member->user->notify(new PayoutUpdate('sent', $payout->amount_cents));
        }

        return $batch->refresh();
    }

    /** Applies the provider's answer for one payout. A failure returns the money to the wallet. */
    public function settle(Payout $payout, PayoutResult $result): void
    {
        DB::transaction(function () use ($payout, $result): void {
            $payout = Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if (in_array($payout->status, [Payout::PAID, Payout::FAILED], true)) {
                return;
            }

            $payout->forceFill(['status' => $result->status, 'provider_ref' => $result->reference ?? $payout->provider_ref, 'failure' => $result->status === 'failed' || str_starts_with($result->message, 'Check ') ? mb_substr($result->message, 0, 500) : null])->save();

            if ($result->status === 'failed') {
                $now = CarbonImmutable::now();
                CommissionEntry::create([
                    'member_id' => $payout->member_id,
                    'kind' => CommissionEntry::PAYOUT_RETURN,
                    'source_type' => 'payout',
                    'source_id' => $payout->id,
                    'source_ref' => 'PAYOUT-'.$payout->payout_batch_id,
                    'rule_code' => 'payout_return',
                    'rule_detail' => mb_substr('Payout not completed, money returned to your wallet: '.$result->message, 0, 500),
                    'gross_cents' => $payout->amount_cents,
                    'net_cents' => $payout->amount_cents,
                    'plan_version' => $this->plans->current()->version,
                    'earned_at' => $now,
                    'release_at' => $now,
                ]);
            }

            if (in_array($result->status, ['paid', 'failed'], true)) {
                $payout->member->user->notify((new PayoutUpdate($result->status, $payout->amount_cents))->afterCommit());
                $this->webhooks->emit($result->status === 'paid' ? WebhookEvent::PayoutPaid : WebhookEvent::PayoutFailed, ['payout' => ApiResources::payout($payout)], $payout->member);
            }

            $batch = PayoutBatch::query()->whereKey($payout->payout_batch_id)->lockForUpdate()->firstOrFail();
            $open = $batch->payouts()->whereIn('status', [Payout::PENDING, Payout::SENT])->exists();
            $batch->forceFill(['sent_at' => $batch->sent_at ?? now(), 'status' => $open ? PayoutBatch::APPROVED : PayoutBatch::COMPLETED])->save();
        });
    }

    /** Accounts are kept per provider; outside production the test provider uses the chosen provider's accounts. */
    private function accountProvider(): string
    {
        return $this->providers->chosen();
    }
}
