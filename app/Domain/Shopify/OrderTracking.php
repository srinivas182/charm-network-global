<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use Illuminate\Support\Collection;

/**
 * Sprint 29g · The delivery state of a clothing order, worked out from its packages.
 *
 * An order with items from Tapstitch and Trendsi arrives as separate packages, so it is
 * "Partly shipped" until Shopify marks every item fulfilled, and "Delivered" only when every
 * package on its way has been delivered.
 */
final class OrderTracking
{
    public const PREPARING = 'preparing';

    public const PARTLY_SHIPPED = 'partly_shipped';

    public const SHIPPED = 'shipped';

    public const OUT_FOR_DELIVERY = 'out_for_delivery';

    public const DELIVERED = 'delivered';

    public const PROBLEM = 'problem';

    public const CANCELED = 'canceled';

    public const REFUNDED = 'refunded';

    /** Labels shown to members and staff (translated in the interface). */
    public const LABELS = [
        self::PREPARING => 'Being prepared',
        self::PARTLY_SHIPPED => 'Partly shipped',
        self::SHIPPED => 'Shipped',
        self::OUT_FOR_DELIVERY => 'Out for delivery',
        self::DELIVERED => 'Delivered',
        self::PROBLEM => 'Delivery problem',
        self::CANCELED => 'Canceled',
        self::REFUNDED => 'Refunded',
    ];

    /** @param  Collection<int, ShopifyShipment>  $shipments */
    public static function state(ShopifyOrder $order, Collection $shipments): string
    {
        if ($order->status === ShopifyOrder::CANCELLED) {
            return self::CANCELED;
        }

        $active = $shipments->filter(fn (ShopifyShipment $s): bool => $s->isActive());

        if ($active->isEmpty()) {
            return $order->financial_status === 'refunded' ? self::REFUNDED : self::PREPARING;
        }

        $states = $active->map(fn (ShopifyShipment $s): string => $s->state());
        $complete = $order->fulfillment_status === 'fulfilled';

        return match (true) {
            $states->contains(self::PROBLEM) => self::PROBLEM,
            $order->fulfillment_status === 'partial' => self::PARTLY_SHIPPED, // each package shows its own progress
            $complete && $states->every(fn (string $s): bool => $s === self::DELIVERED) => self::DELIVERED,
            $states->contains(self::OUT_FOR_DELIVERY) => self::OUT_FOR_DELIVERY,
            default => self::SHIPPED,
        };
    }
}
