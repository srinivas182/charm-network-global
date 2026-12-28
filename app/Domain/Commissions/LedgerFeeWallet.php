<?php

declare(strict_types=1);

namespace App\Domain\Commissions;

use App\Domain\Commerce\FeeWallet;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes annual-fee installments from a member's available (released) commissions first
 * (D12). The deduction is a ledger line, so the wallet always adds up.
 */
final class LedgerFeeWallet implements FeeWallet
{
    public function __construct(private readonly Wallet $wallet, private readonly CompPlanRepository $plans) {}

    public function take(Member $member, Money $amount, string $reason): Money
    {
        return DB::transaction(function () use ($member, $amount, $reason): Money {
            Member::query()->whereKey($member->id)->lockForUpdate()->first();
            $available = $this->wallet->balances($member)['available'];
            $take = Money::cents(max(0, min($available->cents, $amount->cents)));

            if (! $take->isPositive()) {
                return Money::zero();
            }

            $now = CarbonImmutable::now();
            CommissionEntry::create([
                'member_id' => $member->id,
                'kind' => CommissionEntry::FEE,
                'source_type' => 'fee_schedule',
                'rule_code' => 'annual_fee',
                'rule_detail' => mb_substr($reason.' · taken from available commissions', 0, 500),
                'gross_cents' => -$take->cents,
                'net_cents' => -$take->cents,
                'plan_version' => $this->plans->current()->version,
                'earned_at' => $now,
                'release_at' => $now,
            ]);

            return $take;
        });
    }
}
