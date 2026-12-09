<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Receive and process clothing orders from billyisaac.shop.
 * Off until the Shopify custom app is installed on the client's store (Week 2).
 */
final class ShopifySync
{
    public function resolve(mixed $scope): bool
    {
        return false;
    }
}
