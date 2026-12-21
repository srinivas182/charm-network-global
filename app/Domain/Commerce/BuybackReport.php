<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;

/**
 * Sprint 24d · Buyback report (A11): Books Packages bought back (refunded) each month over the last
 * 12 months against Books sales, and members with more than one refund, so compliance can show the
 * buyback policy is honoured and spot inventory loading. Months are platform months.
 */
final class BuybackReport
{
    public const MONTHS = 12;

    public function __construct(private readonly PlatformClock $clock) {}

    /**
     * @return array{months: list<array{month: string, sold: int, salesCents: int, refunded: int, refundedCents: int}>, repeat: list<array{memberId: int, name: string, refunds: int, refundedCents: int}>}
     */
    public function build(?CarbonImmutable $now = null): array
    {
        $now = $this->clock->local($now ?? CarbonImmutable::now());
        $from = $now->startOfMonth()->subMonths(self::MONTHS - 1);
        $fromUtc = $from->setTimezone('UTC');
        $months = [];

        for ($i = 0; $i < self::MONTHS; $i++) {
            $months[$from->addMonths($i)->format('Y-m')] = ['month' => $from->addMonths($i)->format('Y-m'), 'sold' => 0, 'salesCents' => 0, 'refunded' => 0, 'refundedCents' => 0];
        }

        Order::query()->where('books_quantity', '>', 0)->whereNotNull('paid_at')->where('paid_at', '>=', $fromUtc)
            ->select(['id', 'paid_at', 'refunded_at', 'status', 'books_quantity', 'total_cents'])
            ->each(function (Order $o) use (&$months): void {
                $sold = $this->clock->local($o->paid_at ?? CarbonImmutable::now())->format('Y-m');
                if (isset($months[$sold])) {
                    $months[$sold]['sold'] += $o->books_quantity;
                    $months[$sold]['salesCents'] += $o->total_cents;
                }
                if ($o->status === Order::STATUS_REFUNDED && $o->refunded_at !== null) {
                    $back = $this->clock->local($o->refunded_at)->format('Y-m');
                    if (isset($months[$back])) {
                        $months[$back]['refunded'] += $o->books_quantity;
                        $months[$back]['refundedCents'] += $o->total_cents;
                    }
                }
            });

        $repeat = Order::query()->join('members', 'members.id', '=', 'orders.member_id')->join('users', 'users.id', '=', 'members.user_id')
            ->where('orders.books_quantity', '>', 0)->where('orders.status', Order::STATUS_REFUNDED)->where('orders.refunded_at', '>=', $fromUtc)
            ->groupBy('orders.member_id', 'users.name')->havingRaw('COUNT(*) > 1')
            ->selectRaw('orders.member_id as member_id, users.name as name, COUNT(*) as refunds, SUM(orders.total_cents) as cents')
            ->orderByDesc('refunds')->limit(50)->get()
            ->map(fn ($r): array => ['memberId' => (int) $r->getAttribute('member_id'), 'name' => (string) $r->getAttribute('name'), 'refunds' => (int) $r->getAttribute('refunds'), 'refundedCents' => (int) $r->getAttribute('cents')])
            ->all();

        return ['months' => array_values($months), 'repeat' => array_values($repeat)];
    }
}
