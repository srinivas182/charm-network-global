<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sprint 29g · One package of a clothing order: a Shopify fulfillment created by the supplier's
 * app (Tapstitch, Trendsi) or by staff, with its carrier, tracking number and delivery status.
 *
 * @property int $id
 * @property int $shopify_order_id
 * @property int $shopify_fulfillment_id
 * @property string $status
 * @property string|null $shipment_status
 * @property string|null $carrier
 * @property string|null $tracking_number
 * @property string|null $tracking_url
 * @property string|null $service
 * @property string|null $vendor
 * @property int $item_count
 * @property CarbonImmutable|null $shipped_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $status_updated_at
 * @property string|null $notified_state
 * @property-read ShopifyOrder $order
 */
final class ShopifyShipment extends Model
{
    /** Fulfillment statuses that mean the package is not (or no longer) on its way. */
    public const INACTIVE = ['cancelled', 'error', 'failure'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'status_updated_at' => 'immutable_datetime',
            'item_count' => 'integer',
        ];
    }

    /** @return BelongsTo<ShopifyOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ShopifyOrder::class, 'shopify_order_id');
    }

    public function isActive(): bool
    {
        return ! in_array($this->status, self::INACTIVE, true);
    }

    /** The package's state in plain terms (see OrderTracking). */
    public function state(): string
    {
        if (! $this->isActive()) {
            return OrderTracking::CANCELED;
        }

        return match ($this->shipment_status) {
            'delivered' => OrderTracking::DELIVERED,
            'out_for_delivery' => OrderTracking::OUT_FOR_DELIVERY,
            'attempted_delivery', 'failure' => OrderTracking::PROBLEM,
            default => OrderTracking::SHIPPED,
        };
    }

    /** Who shipped it, for staff and members: the supplier app, or the product vendor for manual fulfillments. */
    public function shipper(): ?string
    {
        $service = $this->service === null || $this->service === 'manual' ? null : $this->service;

        return $service !== null ? ucwords(str_replace(['-', '_'], ' ', $service)) : $this->vendor;
    }
}
