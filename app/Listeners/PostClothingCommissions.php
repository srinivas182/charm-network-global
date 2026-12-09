<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Commissions\CommissionEngine;
use App\Domain\Shopify\ClothingOrderSynced;
use App\Domain\Shopify\ShopifyOrder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Posts clothing commissions when a Shopify order is paid, and reverses them in full when
 * it is cancelled. Partial refunds are handled with refunds and clawbacks (Week 4).
 */
final class PostClothingCommissions implements ShouldQueue, ShouldQueueAfterCommit
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(private readonly CommissionEngine $engine) {}

    public function handle(ClothingOrderSynced $event): void
    {
        $order = $event->order->fresh() ?? $event->order;

        if ($order->status === ShopifyOrder::CANCELLED) {
            $this->engine->reverse('shopify_order', $order->id, "Shopify order {$order->name} cancelled");

            return;
        }

        $this->engine->postClothing($order);
    }
}
