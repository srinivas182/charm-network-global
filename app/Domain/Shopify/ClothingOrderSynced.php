<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A clothing order was created, changed or cancelled. The commission engine (Week 3)
 * posts or reverses clothing commissions from this.
 */
final class ClothingOrderSynced
{
    use Dispatchable;

    public function __construct(public readonly ShopifyOrder $order, public readonly int $previousVolumeCents, public readonly string $previousStatus) {}
}
