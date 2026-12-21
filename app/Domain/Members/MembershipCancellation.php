<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Refunds;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Sprint 24d · A new member can cancel on their own within 3 business days of joining, for a full
 * refund of the join order (join fee, membership and first Books Package). The account closes and
 * auto-ship stops, exactly as when staff do it on A5.
 *
 * Business days are Monday to Friday in the platform time zone. Public holidays and any longer
 * period a state or country gives are TO BE CONFIRMED by CNG's counsel (staff can still refund later).
 */
final class MembershipCancellation
{
    public const BUSINESS_DAYS = 3;

    public function __construct(private readonly Refunds $refunds, private readonly PlatformClock $clock) {}

    /** The last moment to cancel: the end of the 3rd business day after the join day. */
    public function deadline(Member $member): CarbonImmutable
    {
        $day = $this->clock->local($member->joined_at)->startOfDay();
        $counted = 0;

        while ($counted < self::BUSINESS_DAYS) {
            $day = $day->addDay();
            if (! $day->isWeekend()) {
                $counted++;
            }
        }

        return $day->endOfDay();
    }

    public function joinOrder(Member $member): ?Order
    {
        return Order::query()->with('member')->where(['member_id' => $member->id, 'source' => Order::SOURCE_JOIN, 'status' => Order::STATUS_PAID])->first();
    }

    /** @return array{until: string, refundCents: int}|null null when the member cannot cancel this way */
    public function offer(Member $member): ?array
    {
        if (in_array($member->status, [Member::STATUS_CANCELLED, Member::STATUS_FORFEITED], true) || $this->clock->now()->greaterThan($this->deadline($member))) {
            return null;
        }

        $order = $this->joinOrder($member);

        return $order === null ? null : ['until' => $this->deadline($member)->toIso8601String(), 'refundCents' => $order->total_cents];
    }

    /** The caller has checked an SMS code. */
    public function cancel(Member $member): Money
    {
        $order = $this->offer($member) === null ? null : $this->joinOrder($member);

        if ($order === null) {
            throw new InvalidArgumentException('The 3-business-day cancellation period has ended. Contact Support about a refund.');
        }

        $member->loadMissing('user');
        $result = $this->refunds->refund($order, 'Cancelled by the member within 3 business days of joining', $member->user, atGateway: true, cancelMembership: true);

        if (! $result->approved()) {
            throw new InvalidArgumentException('The refund could not be completed: '.$result->memberMessage().' Please contact Support.');
        }

        return $order->total();
    }
}
