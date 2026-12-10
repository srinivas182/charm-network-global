<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Commissions\Wallet;
use App\Domain\Compliance\KycCheck;
use App\Domain\Compliance\TaxForm;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Jobs\SendPayout;
use App\Models\User;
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
    ) {}

    /**
     * Why a member cannot be paid yet (empty = can be paid).
     *
     * @return list<string>
     */
    public function blockers(Member $member): array
    {
        $plan = $this->plans->current();
        $blockers = [];

        if ($this->account($member) === null) {
            $blockers[] = 'No payout account linked';
        }

        if (! TaxForm::query()->where(['member_id' => $member->id, 'status' => TaxForm::APPROVED])->exists()) {
            $blockers[] = 'W-9 / W-8BEN not approved';
        }

        if ($plan->rule('kyc_required_for_payout') === true && ! KycCheck::query()->where(['member_id' => $member->id, 'status' => 'approved'])->exists()) {
            $blockers[] = 'ID check (KYC) not approved';
        }

        if ($this->wallet->isFrozen($member)) {
            $blockers[] = 'Negative balance: withdrawals frozen until recovered';
        }

        return $blockers;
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

            $batch = PayoutBatch::query()->where('status', PayoutBatch::DRAFT)->lockForUpdate()->first();
            $batch?->payouts()->delete();
            $blocked = [];
            $items = [];

            foreach (Member::query()->with('user:id,name')->whereIn('id', $balances->pluck('member_id'))->get() as $member) {
                $cents = (int) ($balances->firstWhere('member_id', $member->id)->available ?? 0);
                $reasons = $this->blockers($member);

                if ($reasons !== []) {
                    $blocked[] = ['memberId' => $member->id, 'name' => $member->user->name, 'cents' => $cents, 'reasons' => $reasons];

                    continue;
                }

                $items[] = ['member_id' => $member->id, 'payout_account_id' => $this->account($member)?->id, 'amount_cents' => $cents];
            }

            if ($items === []) {
                $batch?->forceFill(['count' => 0, 'total_cents' => 0])->save();

                return ['batch' => $batch, 'blocked' => $blocked];
            }

            $batch ??= PayoutBatch::create(['provider' => $provider]);
            $batch->payouts()->createMany($items);
            $batch->forceFill(['provider' => $provider, 'count' => count($items), 'total_cents' => array_sum(array_column($items, 'amount_cents'))])->save();

            return ['batch' => $batch->refresh(), 'blocked' => $blocked];
        });
    }

    /** Approves a funded draft batch. Amounts are re-checked against each wallet at this moment. */
    public function approve(PayoutBatch $batch, string $fundingReference, User $actor): PayoutBatch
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
                'approved_by' => $actor->id,
                'approved_at' => $now,
            ])->save();

            $this->audit->record('payouts.batch_approved', $batch, 'Funding reference '.$fundingReference, ['total' => Money::cents($total)->format(), 'count' => $batch->count], $actor);

            return $batch;
        });

        foreach ($batch->payouts()->pluck('id') as $id) {
            SendPayout::dispatch((int) $id);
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

            $payout->forceFill(['status' => $result->status, 'provider_ref' => $result->reference ?? $payout->provider_ref, 'failure' => $result->status === 'failed' ? mb_substr($result->message, 0, 500) : null])->save();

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
