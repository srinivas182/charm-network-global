<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Commissions\Wallet;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Payouts\PayoutService;
use App\Support\Clock\PlatformClock;

/**
 * A read-only snapshot of the member's own account for the help assistant: cycle, auto-ship,
 * wallet, payout checklist, latest Books order and clothing rank. Never another member's data,
 * and nothing that predicts earnings.
 */
final class MemberFacts
{
    public function __construct(
        private readonly PlatformClock $clock,
        private readonly CompPlanRepository $plans,
        private readonly Wallet $wallet,
        private readonly PayoutService $payouts,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     dormant: array{deadline: string|null}|null,
     *     cycle: array{number: int, day: int, days: int, resetsOn: string, hasBooks: bool}|null,
     *     autoship: array{status: string, nextChargeOn: string, nextRetryOn: string|null, card: string|null, skipped: bool}|null,
     *     money: array{availableCents: int, heldCents: int, nextRelease: array{at: string, cents: int}|null},
     *     blockers: list<string>,
     *     lastOrder: array{reference: string, status: string, print: string|null, tracking: string|null, at: string|null}|null,
     *     rank: array{cp: int|null, clothingCents: int, next: array{rank: int, needCents: int}|null}|null
     * }
     */
    public function for(Member $member): array
    {
        $member->loadMissing('subscription.paymentMethod');
        $today = $this->clock->today();
        $cycle = $member->openCycle();
        $plan = $this->plans->current();
        $subscription = $member->subscription;
        $balances = $this->wallet->balances($member);

        $next = null;
        if ($cycle !== null) {
            /** @var list<array{rank: int, min_cents: int}> $brackets */
            $brackets = $plan->toArray()['clothing']['brackets'];
            foreach ($brackets as $bracket) {
                if ($bracket['min_cents'] > $cycle->clothing_cents) {
                    $next = ['rank' => $bracket['rank'], 'needCents' => $bracket['min_cents'] - $cycle->clothing_cents];
                    break;
                }
            }
        }

        $order = Order::query()->with('fulfilment')->where('member_id', $member->id)->where('books_quantity', '>', 0)->latest('id')->first();

        return [
            'status' => (string) $member->status,
            'dormant' => $member->isDormant() ? ['deadline' => $member->restart_deadline?->toDateString()] : null,
            'cycle' => $cycle === null ? null : [
                'number' => (int) $cycle->number,
                'day' => min($plan->cycleDays(), max(1, $cycle->dayOn($today))),
                'days' => $plan->cycleDays(),
                'resetsOn' => $cycle->ends_on->toDateString(),
                'hasBooks' => $cycle->hasBooks(),
            ],
            'autoship' => $subscription === null || $subscription->status === Subscription::CANCELLED ? null : [
                'status' => (string) $subscription->status,
                'nextChargeOn' => $subscription->next_charge_on->toDateString(),
                'nextRetryOn' => $subscription->next_retry_on?->toDateString(),
                'card' => $subscription->paymentMethod?->label(),
                'skipped' => $subscription->skip_until !== null && $subscription->skip_until->greaterThanOrEqualTo($today),
            ],
            'money' => [
                'availableCents' => $balances['available']->cents,
                'heldCents' => $balances['held']->cents,
                'nextRelease' => $balances['nextRelease'] === null ? null : ['at' => $balances['nextRelease']['at']->toDateString(), 'cents' => $balances['nextRelease']['amount']->cents],
            ],
            'blockers' => $this->payouts->blockers($member),
            'lastOrder' => $order === null ? null : [
                'reference' => (string) $order->reference,
                'status' => (string) $order->status,
                'print' => $order->fulfilment?->status,
                'tracking' => $order->fulfilment?->tracking_url,
                'at' => $order->created_at?->toDateString(),
            ],
            'rank' => $cycle === null ? null : ['cp' => $cycle->cp_rank, 'clothingCents' => (int) $cycle->clothing_cents, 'next' => $next],
        ];
    }
}
