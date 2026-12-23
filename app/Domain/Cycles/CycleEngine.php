<?php

declare(strict_types=1);

namespace App\Domain\Cycles;

use App\Domain\Api\ApiResources;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Compliance\Overrides;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Domain\Shopify\ShopifyOrder;
use App\Domain\Webhooks\WebhookEvent;
use App\Domain\Webhooks\Webhooks;
use App\Notifications\RestartReminder;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Status and cycle engine (M5).
 *
 * - Every member has one 30-day cycle at a time, anchored to their own first purchase.
 * - A Books purchase in a cycle keeps the member Active for the next cycle. A cycle that
 *   ends without one makes the member Dormant, with a 30-day restart window.
 * - A Books purchase in the window restarts the member: Active again, a new cycle from
 *   that day, same place in the tree. Missing the window forfeits the position.
 * - Clothing orders add volume to the open cycle and move the CP rank up mid-cycle,
 *   without resetting the cycle.
 *
 * The tree itself never changes on forfeiture: who receives a forfeited member's share
 * is decided by the plan rule in force when commissions are worked out (A10).
 */
final class CycleEngine
{
    public function __construct(
        private readonly PlatformClock $clock,
        private readonly CompPlanRepository $plans,
        private readonly AuditLogger $audit,
        private readonly Webhooks $webhooks,
    ) {}

    /** Records a paid Books order: activates, restarts or simply marks this cycle as covered. */
    public function recordBooksPurchase(Member $member, Order $order): MemberCycle
    {
        return DB::transaction(function () use ($member, $order): MemberCycle {
            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();
            $paidOn = $this->clock->local($order->paid_at ?? now())->startOfDay();
            $open = $member->openCycle();

            // A renewal paid on the first day of the next cycle, before the nightly close has run.
            if ($member->isActive() && $open !== null && $open->ends_on->lessThanOrEqualTo($paidOn)) {
                $counts = ['rolled' => 0, 'dormant' => 0];
                $this->close($open, $paidOn, $counts);
                $member->refresh();
            }

            $open = $member->openCycle();

            if (in_array($member->status, [Member::STATUS_PENDING, Member::STATUS_DORMANT], true) || $open === null) {
                $restart = $member->status === Member::STATUS_DORMANT;
                $first = $member->status === Member::STATUS_PENDING;
                $cycle = $this->startCycle($member, $paidOn, $order);

                $member->forceFill([
                    'status' => Member::STATUS_ACTIVE,
                    'activated_at' => $member->activated_at ?? now(),
                    'cycle_anchor_at' => $paidOn,
                    'dormant_at' => null,
                    'restart_deadline' => null,
                ])->save();

                if ($restart) {
                    $this->audit->record('member.restarted', $member, 'Books purchase within the restart window', ['order' => $order->reference]);
                    $this->webhooks->emit(WebhookEvent::MemberRestarted, ['order_reference' => $order->reference, 'cycle' => ApiResources::cycle($cycle)], $member);
                } elseif ($first) {
                    $this->webhooks->emit(WebhookEvent::MemberActivated, ['order_reference' => $order->reference, 'cycle' => ApiResources::cycle($cycle)], $member);
                }

                $this->alignAutoship($member, $cycle);
                $this->attachWaitingClothing($member, $cycle);

                return $cycle;
            }

            $cycle = $this->cycleOn($member, $paidOn) ?? $open;

            if ($cycle->books_order_id === null) {
                $cycle->forceFill(['books_order_id' => $order->id])->save();
            }

            return $cycle;
        });
    }

    /**
     * Own clothing orders that arrived before the member had a cycle (bought on Shopify, then joined or
     * paid for the Books in the same days) belong to the new cycle when their date falls in it. Before,
     * they showed in Member 360 but not on the member's Shop clothing page or rank (test observation).
     */
    private function attachWaitingClothing(Member $member, MemberCycle $cycle): void
    {
        $attached = ShopifyOrder::query()
            ->where('buyer_member_id', $member->id)
            ->whereNull('cycle_id')
            ->get()
            ->filter(fn (ShopifyOrder $o): bool => $this->clock->local($o->ordered_at)->startOfDay()->toDateString() >= $cycle->starts_on->toDateString()
                && $this->clock->local($o->ordered_at)->startOfDay()->toDateString() < $cycle->ends_on->toDateString())
            ->each(fn (ShopifyOrder $o) => $o->forceFill(['cycle_id' => $cycle->id])->save())
            ->count();

        if ($attached > 0) {
            $this->refreshClothing($cycle);
        }
    }

    /** Recalculates a cycle's own clothing volume and CP rank from its Shopify orders. */
    public function refreshClothing(MemberCycle $cycle): MemberCycle
    {
        $cents = (int) ShopifyOrder::query()
            ->where('cycle_id', $cycle->id)
            ->where('status', ShopifyOrder::PAID)
            ->sum('volume_cents');

        $plan = $this->plans->at($cycle->starts_on);
        $cycle->forceFill(['clothing_cents' => $cents, 'cp_rank' => $plan->clothingRankForSpend(Money::cents($cents))])->save();

        return $cycle;
    }

    /** The member's cycle that contains a business date, if any. */
    public function cycleOn(Member $member, CarbonImmutable $date): ?MemberCycle
    {
        $day = $date->toDateString();

        return $member->cycles()->where('starts_on', '<=', $day)->where('ends_on', '>', $day)->latest('number')->first();
    }

    /** Clothing commissions need the member active (Books in the cycle), own clothing over the plan minimum, and (plans before 23 Dec 2026) auto-ship on. */
    public function isClothingQualified(Member $member, ?MemberCycle $cycle = null): bool
    {
        $cycle ??= $member->openCycle();
        if ($cycle === null || ! $member->isActive()) {
            return false;
        }
        $subscription = $member->subscription;

        // Sprint 25b · from the 23 Dec 2026 plan, a Books purchase in the cycle (being active) is enough;
        // auto-ship is optional. Earlier plans also needed auto-ship on. The plan in force now decides.
        $needsAutoship = (bool) $this->plans->at(now())->rule('clothing_requires_autoship');

        return (! $needsAutoship || ($subscription !== null && $subscription->isOn()))
            && $cycle->clothing_cents >= $this->plans->at($cycle->starts_on)->clothingQualifyingMinimum()->cents;
    }

    /**
     * Nightly: closes every cycle that has ended. Members with Books in the cycle roll into
     * the next one; others become Dormant with a restart deadline.
     *
     * @return array{rolled: int, dormant: int}
     */
    public function closeEndedCycles(?CarbonImmutable $today = null): array
    {
        $today ??= $this->clock->today();
        $counts = ['rolled' => 0, 'dormant' => 0];

        MemberCycle::query()->whereNull('closed_at')->where('ends_on', '<=', $today->toDateString())->orderBy('id')
            ->chunkById(500, function ($cycles) use ($today, &$counts): void {
                foreach ($cycles as $cycle) {
                    DB::transaction(function () use ($cycle, $today, &$counts): void {
                        $this->close($cycle, $today, $counts);
                    });
                }
            });

        return $counts;
    }

    /** Nightly: forfeits dormant members whose restart deadline has passed. */
    public function forfeitExpired(?CarbonImmutable $today = null): int
    {
        $today ??= $this->clock->today();
        $count = 0;

        Member::query()->where('status', Member::STATUS_DORMANT)->whereNotNull('restart_deadline')
            ->where('restart_deadline', '<', $today->toDateString())
            ->each(function (Member $member) use (&$count): void {
                if (Overrides::keepsPosition($member->id)) {
                    return; // A9 override: position kept until it expires
                }

                DB::transaction(function () use ($member): void {
                    $rule = (string) $this->plans->current()->rule('forfeited_downline');
                    $member->forceFill(['status' => Member::STATUS_FORFEITED, 'forfeited_at' => now()])->save();
                    $member->subscription?->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now()])->save();
                    $this->audit->record('member.forfeited', $member, 'Restart window ended without a Books purchase', [
                        'restart_deadline' => $member->restart_deadline?->toDateString(),
                        'downline_rule' => $rule,
                    ]);
                });
                $count++;
            });

        return $count;
    }

    /** Nightly: reminds dormant members 14, 7, 3 and 1 day(s) before their restart deadline. */
    public function sendRestartReminders(?CarbonImmutable $today = null): int
    {
        $today ??= $this->clock->today();
        $days = $this->plans->current()->restartReminderDays();
        $dates = array_map(fn (int $d): string => $today->addDays($d)->toDateString(), $days);
        $sent = 0;

        Member::query()->with('user')->where('status', Member::STATUS_DORMANT)->whereIn('restart_deadline', $dates)
            ->each(function (Member $member) use ($today, &$sent): void {
                $daysLeft = (int) $today->diffInDays($member->restart_deadline);
                $member->user->notify(new RestartReminder($daysLeft, (string) $member->restart_deadline?->toFormattedDateString()));
                $sent++;
            });

        return $sent;
    }

    /** @param array{rolled: int, dormant: int} $counts */
    private function close(MemberCycle $cycle, CarbonImmutable $today, array &$counts): void
    {
        $cycle = MemberCycle::query()->whereKey($cycle->id)->lockForUpdate()->firstOrFail();

        if ($cycle->closed_at !== null) {
            return;
        }

        $cycle->forceFill(['closed_at' => now()])->save();
        $member = Member::query()->whereKey($cycle->member_id)->lockForUpdate()->firstOrFail();

        if ($member->status !== Member::STATUS_ACTIVE) {
            return;
        }

        if ($cycle->hasBooks()) {
            // Roll forward, catching up if the nightly job missed days.
            $next = $this->openCycle($member, $cycle->ends_on, $cycle->number + 1);
            $counts['rolled']++;

            if ($next->ends_on->lessThanOrEqualTo($today)) {
                $this->close($next, $today, $counts);
            }

            return;
        }

        $windowDays = $this->plans->at($cycle->ends_on)->restartWindowDays();

        $member->forceFill([
            'status' => Member::STATUS_DORMANT,
            'dormant_at' => now(),
            'restart_deadline' => $cycle->ends_on->addDays($windowDays - 1),
        ])->save();

        $this->audit->record('member.dormant', $member, 'No Books purchase in cycle '.$cycle->number, [
            'cycle_ended' => $cycle->ends_on->toDateString(),
            'restart_deadline' => $member->restart_deadline?->toDateString(),
        ]);
        $this->webhooks->emit(WebhookEvent::MemberDormant, ['cycle_ended_on' => $cycle->ends_on->toDateString(), 'restart_deadline' => $member->restart_deadline?->toDateString()], $member);
        $counts['dormant']++;
    }

    private function startCycle(Member $member, CarbonImmutable $startsOn, Order $order): MemberCycle
    {
        // A restart closes any cycle still open from before dormancy.
        $member->cycles()->whereNull('closed_at')->update(['closed_at' => now()]);

        $number = (int) $member->cycles()->max('number') + 1;
        $cycle = $this->openCycle($member, $startsOn, $number);
        $cycle->forceFill(['books_order_id' => $order->id])->save();

        return $cycle;
    }

    private function openCycle(Member $member, CarbonImmutable $startsOn, int $number): MemberCycle
    {
        $days = $this->plans->at($startsOn)->cycleDays();

        return MemberCycle::query()->firstOrCreate(
            ['member_id' => $member->id, 'number' => $number],
            ['starts_on' => $startsOn->toDateString(), 'ends_on' => $startsOn->addDays($days)->toDateString()],
        );
    }

    /** After a (re)start, the next auto-ship falls on the first day of the next cycle. */
    private function alignAutoship(Member $member, MemberCycle $cycle): void
    {
        $member->subscription()->whereIn('status', [Subscription::ACTIVE, Subscription::PAST_DUE])->update([
            'next_charge_on' => $cycle->ends_on->toDateString(),
            'status' => Subscription::ACTIVE,
            'failed_attempts' => 0,
            'next_retry_on' => null,
        ]);
    }
}
