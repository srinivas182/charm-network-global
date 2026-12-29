<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Notifications\PaymentDeclined;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Annual membership fees (M11, D12). Fees never generate commissions.
 *
 * Option 1 (installments): join fee at sign-up, then an installment in each of the next
 * three months, taken from commissions first and then the saved card.
 * Option 2 (lump sum): one payment at sign-up.
 * Option 3 (monthly, Sprint 29e): the first month at sign-up, then one month on the same day each month,
 * taken from commissions first and then the saved card. Offered once CNG sets the monthly amount.
 */
final class AnnualFees
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly CompPlanRepository $plans,
        private readonly PlatformClock $clock,
        private readonly Pricing $pricing,
        private readonly OrderPayments $payments,
        private readonly FeeWallet $wallet,
    ) {}

    public function scheduleAtJoin(Member $member, Order $joinOrder): void
    {
        $plan = $this->plans->current();
        $today = $this->clock->today();

        if ($member->annual_plan === Member::PLAN_LUMP_SUM) {
            $this->paidRow($member, OrderItem::LUMP_SUM, 0, $today, $plan->lumpSum(), $joinOrder);

            return;
        }

        if ($member->annual_plan === Member::PLAN_MONTHLY) {
            $fee = $plan->monthlyFee() ?? throw new \InvalidArgumentException('Monthly membership is not offered at the moment.');
            $this->paidRow($member, OrderItem::MONTHLY_FEE, 1, $today, $fee, $joinOrder);
            $this->scheduleMonth($member, 2, $today->addMonthNoOverflow(), $fee);

            return;
        }

        $this->paidRow($member, OrderItem::JOIN_FEE, 0, $today, $plan->joinFee(), $joinOrder);

        for ($i = 1; $i <= $plan->instalmentCount(); $i++) {
            FeeSchedule::create([
                'member_id' => $member->id,
                'kind' => OrderItem::INSTALMENT,
                'sequence' => $i,
                'due_on' => $today->addMonthsNoOverflow($i)->toDateString(),
                'amount_cents' => $plan->instalment()->cents,
            ]);
        }
    }

    /**
     * Daily: collects installments that are due.
     *
     * @return array{paid: int, failed: int}
     */
    public function collectDue(?CarbonImmutable $today = null): array
    {
        $today ??= $this->clock->today();
        $counts = ['paid' => 0, 'failed' => 0];

        FeeSchedule::query()->with('member.user')->where('status', FeeSchedule::DUE)->where('due_on', '<=', $today->toDateString())
            ->whereNull('order_id')->orderBy('id')
            ->each(function (FeeSchedule $fee) use (&$counts): void {
                $this->collect($fee) ? $counts['paid']++ : $counts['failed']++;
            });

        return $counts;
    }

    public function collect(FeeSchedule $fee): bool
    {
        $member = $fee->member;
        $amount = Money::cents($fee->amount_cents);
        $monthly = $fee->kind === OrderItem::MONTHLY_FEE;
        $fromWallet = $this->wallet->take($member, $amount, $monthly ? "Monthly membership, month {$fee->sequence}" : "Annual fee instalment {$fee->sequence}");
        $remainder = $amount->minus($fromWallet);

        if (! $remainder->isPositive()) {
            $fee->forceFill(['status' => FeeSchedule::PAID, 'paid_via' => 'commissions', 'paid_at' => now()])->save();
            $this->nextMonth($fee);

            return true;
        }

        $method = $member->defaultPaymentMethod();
        $key = self::uuidFrom("fee:{$fee->id}:".$this->clock->today()->toDateString());
        $quote = $monthly ? $this->pricing->monthlyFee($fee->sequence, $remainder) : $this->pricing->instalment($fee->sequence, $remainder);
        $order = $this->payments->open($quote, $key, Order::SOURCE_FEE, $member, $member->user->email);

        if (! $order->wasRecentlyCreated) {
            return $order->isPaid(); // already attempted today
        }
        $result = $method === null ? null : $this->payments->chargeVault($order, $method);

        if ($result !== null && $result->approved()) {
            $fee->forceFill([
                'status' => FeeSchedule::PAID,
                'paid_via' => $fromWallet->isPositive() ? 'commissions+card' : 'card',
                'order_id' => $order->id,
                'paid_at' => now(),
            ])->save();
            $this->nextMonth($fee);

            return true;
        }

        $attempts = $fee->failed_attempts + 1;
        $fee->forceFill([
            'failed_attempts' => $attempts,
            'status' => $attempts >= self::MAX_ATTEMPTS ? FeeSchedule::FAILED : FeeSchedule::DUE,
        ])->save();

        $member->user->notify(new PaymentDeclined($monthly ? 'monthly membership fee' : 'annual fee installment', $amount->format(), $attempts < self::MAX_ATTEMPTS ? 'We will try again tomorrow.' : 'Please update your card under Books & auto-ship, then contact support.'));

        // TO BE CONFIRMED by William: what happens to membership when a fee cannot be collected.
        return false;
    }

    /** Sprint 29e · Once a month is paid, the next one is scheduled (same day next month, same amount). */
    private function nextMonth(FeeSchedule $paid): void
    {
        if ($paid->kind !== OrderItem::MONTHLY_FEE) {
            return;
        }

        $this->scheduleMonth($paid->member, $paid->sequence + 1, $paid->due_on->addMonthNoOverflow(), Money::cents($paid->amount_cents));
    }

    private function scheduleMonth(Member $member, int $sequence, CarbonImmutable $due, Money $amount): void
    {
        FeeSchedule::query()->firstOrCreate(
            ['member_id' => $member->id, 'kind' => OrderItem::MONTHLY_FEE, 'sequence' => $sequence],
            ['due_on' => $due->toDateString(), 'amount_cents' => $amount->cents],
        );
    }

    private function paidRow(Member $member, string $kind, int $sequence, CarbonImmutable $on, Money $amount, Order $order): void
    {
        FeeSchedule::create([
            'member_id' => $member->id,
            'kind' => $kind,
            'sequence' => $sequence,
            'due_on' => $on->toDateString(),
            'amount_cents' => $amount->cents,
            'status' => FeeSchedule::PAID,
            'paid_via' => 'card',
            'order_id' => $order->id,
            'paid_at' => now(),
        ]);
    }

    /** A stable UUID for a scheduled charge, so a job run twice on one day charges once. */
    public static function uuidFrom(string $seed): string
    {
        $h = hash('sha256', 'cng:'.$seed);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-8'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }
}
