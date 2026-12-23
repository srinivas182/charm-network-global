<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Commerce\Subscription;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Cycles\CycleEngine;
use App\Domain\Members\Member;
use App\Support\Clock\PlatformClock;

/**
 * Status, cycle, auto-ship and clothing rank for the member's own screens (D3, D4, D6, D7).
 */
final class MemberStatusPresenter
{
    public function __construct(
        private readonly PlatformClock $clock,
        private readonly CompPlanRepository $plans,
        private readonly CycleEngine $cycles,
    ) {}

    /** @return array<string, mixed> */
    public function present(Member $member): array
    {
        $member->loadMissing(['subscription.paymentMethod', 'sponsor.user:id,name']);
        $today = $this->clock->today();
        $cycle = $member->openCycle();
        $plan = $this->plans->current();
        $subscription = $member->subscription;
        $nextRank = null;

        if ($cycle !== null) {
            foreach ($plan->toArray()['clothing']['brackets'] as $bracket) {
                if ($bracket['min_cents'] > $cycle->clothing_cents) {
                    $nextRank = ['rank' => $bracket['rank'], 'needCents' => $bracket['min_cents'] - $cycle->clothing_cents];
                    break;
                }
            }
        }

        return [
            'id' => $member->id,
            'status' => $member->status,
            'sponsor' => $member->sponsor === null ? null : ['id' => $member->sponsor->id, 'name' => $member->sponsor->user->name],
            'link' => url('/'.$member->linkSlug()),
            'shopLink' => rtrim((string) config('cng.shop_url'), '/').'/?ref='.$member->linkSlug(),
            'cycle' => $cycle === null ? null : [
                'number' => $cycle->number,
                'day' => min($plan->cycleDays(), max(1, $cycle->dayOn($today))),
                'days' => $plan->cycleDays(),
                'startsOn' => $cycle->starts_on->toDateString(),
                'resetsOn' => $cycle->ends_on->toDateString(),
                'hasBooks' => $cycle->hasBooks(),
                'clothingCents' => $cycle->clothing_cents,
                'cpRank' => $cycle->cp_rank,
                'nextRank' => $nextRank,
            ],
            'clothingQualified' => $this->cycles->isClothingQualified($member, $cycle),
            'clothingMinimumCents' => $plan->clothingQualifyingMinimum()->cents,
            // Sprint 25b · false from CNG's 23 Dec 2026 plan: any Books purchase in the cycle is enough.
            'clothingNeedsAutoship' => (bool) $plan->rule('clothing_requires_autoship'),
            'autoship' => $subscription === null || $subscription->status === Subscription::CANCELLED ? null : [
                'status' => $subscription->status,
                'nextChargeOn' => $subscription->next_charge_on->toDateString(),
                'nextRetryOn' => $subscription->next_retry_on?->toDateString(),
                'failedAttempts' => $subscription->failed_attempts,
                'card' => $subscription->paymentMethod?->label(),
                'shipTo' => $subscription->ship_to,
                'skipped' => $subscription->skip_until !== null && $subscription->skip_until->greaterThanOrEqualTo($today),
            ],
            'dormant' => ! $member->isDormant() ? null : [
                'since' => $member->dormant_at?->toDateString(),
                'deadline' => $member->restart_deadline?->toDateString(),
                'daysLeft' => $member->restart_deadline === null ? null : max(0, (int) $today->diffInDays($member->restart_deadline, false)),
            ],
        ];
    }
}
