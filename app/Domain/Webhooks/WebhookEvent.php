<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

/** Events CNG can send to its own tools. Names never change in v1. */
enum WebhookEvent: string
{
    case MemberActivated = 'member.activated';
    case MemberDormant = 'member.dormant';
    case MemberRestarted = 'member.restarted';
    case OrderPaid = 'order.paid';
    case OrderRefunded = 'order.refunded';
    case CommissionReleased = 'commission.released';
    case PayoutPaid = 'payout.paid';
    case PayoutFailed = 'payout.failed';

    public function label(): string
    {
        return match ($this) {
            self::MemberActivated => 'A new member is active (first Books purchase)',
            self::MemberDormant => 'A member became dormant',
            self::MemberRestarted => 'A dormant member restarted',
            self::OrderPaid => 'A Books order was paid',
            self::OrderRefunded => 'A Books order was refunded or charged back',
            self::CommissionReleased => 'Commissions were released to a member\'s wallet (one event per member per release)',
            self::PayoutPaid => 'A payout reached the member',
            self::PayoutFailed => 'A payout failed and the money went back to the wallet',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $e): string => $e->value, self::cases());
    }
}
