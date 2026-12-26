<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Shopify\ShopifyOrder;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 27 · figures for the Super Admin overview (A1) over a chosen range, with the same-length
 * period before it for the change arrows. Read-only; buckets are platform-zone hours, days or months.
 */
final class AdminDashboardStats
{
    /** Range key => [bucket unit, bucket count]. */
    public const RANGES = [
        'today' => ['hour', 24],
        '7d' => ['day', 7],
        '30d' => ['day', 30],
        '90d' => ['day', 90],
        '12m' => ['month', 12],
    ];

    public const DEFAULT_RANGE = '30d';

    public function __construct(private readonly PlatformClock $clock) {}

    /** @return array<string, mixed> */
    public function for(string $range): array
    {
        $range = array_key_exists($range, self::RANGES) ? $range : self::DEFAULT_RANGE;
        [$unit, $count] = self::RANGES[$range];
        $start = $this->start($unit, $count);
        $buckets = fn (): Buckets => new Buckets($this->clock, $start, $count, $unit);

        $books = $buckets()->fill($this->books(), 'paid_at', 'subtotal_cents');
        $clothing = $buckets()->fill($this->clothing(), 'ordered_at', 'volume_cents');
        $joins = $buckets()->fill(DB::table('members'), 'joined_at');
        $commissions = $buckets()->fill($this->commissions(), 'earned_at', 'net_cents');

        // The same length of time just before the range, for "vs previous period".
        $prevFrom = $this->start($unit, $count, $count)->utc();
        $prevUntil = $books->from();
        $between = fn (Builder $q, string $col): Builder => $q->where($col, '>=', $prevFrom)->where($col, '<', $prevUntil);

        $revenue = $books->total() + $clothing->total();
        $prevRevenue = (int) $between($this->books(), 'paid_at')->sum('subtotal_cents') + (int) $between($this->clothing(), 'ordered_at')->sum('volume_cents');

        return [
            'range' => $range,
            'unit' => $unit,
            'labels' => $books->keys(),
            'series' => [
                'books' => $books->values(),
                'clothing' => $clothing->values(),
                'joins' => $joins->values(),
                'commissions' => $commissions->values(),
            ],
            'totals' => [
                'revenueCents' => $revenue,
                'booksCents' => $books->total(),
                'clothingCents' => $clothing->total(),
                'joins' => $joins->total(),
                'commissionsCents' => $commissions->total(),
            ],
            'previous' => [
                'revenueCents' => $prevRevenue,
                'joins' => $between(DB::table('members'), 'joined_at')->count(),
                'commissionsCents' => (int) $between($this->commissions(), 'earned_at')->sum('net_cents'),
            ],
            'autoshipActive' => Subscription::query()->where('status', Subscription::ACTIVE)->count(),
            'topEarners' => DB::table('commission_entries as ce')->join('members as m', 'm.id', '=', 'ce.member_id')->join('users as u', 'u.id', '=', 'm.user_id')
                ->where('ce.earned_at', '>=', $books->from())->where('ce.earned_at', '<', $books->until())
                ->groupBy('ce.member_id', 'u.name')->havingRaw('SUM(ce.net_cents) > 0')
                ->orderByRaw('SUM(ce.net_cents) DESC')->limit(5)
                ->get(['ce.member_id', 'u.name', DB::raw('SUM(ce.net_cents) as cents')])
                ->map(fn (object $r): array => ['id' => (int) $r->member_id, 'name' => (string) $r->name, 'value' => (int) $r->cents])->all(),
            'topRecruiters' => DB::table('members as m')->join('members as s', 's.id', '=', 'm.sponsor_id')->join('users as u', 'u.id', '=', 's.user_id')
                ->where('m.joined_at', '>=', $books->from())->where('m.joined_at', '<', $books->until())
                ->groupBy('s.id', 'u.name')->orderByRaw('COUNT(*) DESC')->limit(5)
                ->get(['s.id', 'u.name', DB::raw('COUNT(*) as n')])
                ->map(fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'value' => (int) $r->n])->all(),
        ];
    }

    /** First local moment of the range, $back ranges earlier when asked (for the previous period). */
    private function start(string $unit, int $count, int $back = 0): CarbonImmutable
    {
        $now = $this->clock->now();

        return match ($unit) {
            'hour' => $now->startOfDay()->subHours($back),
            'day' => $now->startOfDay()->subDays($count - 1 + $back),
            default => $now->startOfMonth()->subMonthsNoOverflow($count - 1 + $back),
        };
    }

    private function books(): Builder
    {
        return DB::table('orders')->where('status', Order::STATUS_PAID)->where('books_quantity', '>', 0);
    }

    private function clothing(): Builder
    {
        return DB::table('shopify_orders')->where('status', ShopifyOrder::PAID);
    }

    private function commissions(): Builder
    {
        return DB::table('commission_entries')->whereIn('kind', ['books', 'clothing', 'reversal']);
    }
}
