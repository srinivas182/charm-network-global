<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Support\Clock\PlatformClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sprint 29g · A5 exceptions: paid clothing orders not fully shipped after the configured number
 * of days (cng.shopify_late_after_days), grouped by supplier (the product vendor), and packages
 * with a delivery problem. Used to hold Tapstitch and Trendsi to their shipping times.
 */
final class LateShipments
{
    public function __construct(private readonly PlatformClock $clock) {}

    public function days(): int
    {
        return max(1, (int) config('cng.shopify_late_after_days', 5));
    }

    /** @return Builder<ShopifyOrder> */
    public function query(): Builder
    {
        return ShopifyOrder::query()
            ->where('status', ShopifyOrder::PAID)
            ->whereNotNull('vendors') // read with its line items (Sprint 29g sync or backfill); older rows have no shipping data
            ->where(fn (Builder $q) => $q->whereNull('financial_status')->orWhere('financial_status', '!=', 'refunded'))
            ->where(fn (Builder $q) => $q->whereNull('fulfillment_status')->orWhereIn('fulfillment_status', ['unfulfilled', 'partial']))
            ->where('ordered_at', '<', $this->clock->now()->subDays($this->days()));
    }

    /** @return array{late: int, problems: int, bySupplier: list<array{supplier: string, late: int}>} */
    public function summary(): array
    {
        $bySupplier = [];

        foreach ($this->query()->get(['id', 'vendors']) as $order) {
            foreach ($order->vendors === null || $order->vendors === [] ? ['Unknown'] : $order->vendors as $vendor) {
                $bySupplier[$vendor] = ($bySupplier[$vendor] ?? 0) + 1;
            }
        }
        arsort($bySupplier);

        return [
            'late' => $this->query()->count(),
            'problems' => ShopifyShipment::query()->whereNotIn('status', ShopifyShipment::INACTIVE)->whereIn('shipment_status', ['attempted_delivery', 'failure'])->count(),
            'bySupplier' => array_map(fn (int|string $s, int $n): array => ['supplier' => (string) $s, 'late' => $n], array_keys($bySupplier), array_values($bySupplier)),
        ];
    }
}
