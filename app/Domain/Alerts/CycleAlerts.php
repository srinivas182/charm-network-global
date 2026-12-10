<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

use App\Domain\Commerce\Subscription;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Members\Member;
use App\Notifications\CycleEnding;
use Carbon\CarbonImmutable;

/** Daily: three days before a cycle resets with no Books purchase (and no auto-ship to cover it), say so. */
final class CycleAlerts
{
    public const DAYS_BEFORE = 3;

    public function send(CarbonImmutable $today): int
    {
        $resets = $today->addDays(self::DAYS_BEFORE);
        $sent = 0;

        MemberCycle::query()->whereNull('closed_at')->whereNull('books_order_id')->where('ends_on', $resets->toDateString())
            ->whereHas('member', fn ($q) => $q->where('status', Member::STATUS_ACTIVE)
                ->whereDoesntHave('subscription', fn ($s) => $s->where('status', Subscription::ACTIVE)))
            ->with('member.user')
            ->chunkById(500, function ($cycles) use (&$sent, $resets): void {
                foreach ($cycles as $cycle) {
                    $cycle->member->user->notify(new CycleEnding(self::DAYS_BEFORE, $resets->toFormattedDateString()));
                    $sent++;
                }
            });

        return $sent;
    }
}
