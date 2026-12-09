<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Integrations\IntegrationVault;
use App\Domain\Integrations\Provider;
use App\Domain\Shopify\ShopifyClient;
use App\Domain\Shopify\ShopifyOrderSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Pulls recently updated Shopify orders and applies any change a webhook missed.
 * Applying an order that is already up to date changes nothing.
 */
final class ReconcileShopify extends Command
{
    protected $signature = 'cng:shopify-reconcile {--days=3 : How many days back to check}';

    protected $description = 'Repair any Shopify order updates that a webhook missed';

    public function handle(IntegrationVault $vault, ShopifyClient $shopify, ShopifyOrderSync $sync): int
    {
        if ($vault->config(Provider::Shopify) === null) {
            $this->info('Shopify is not connected yet; nothing to reconcile.');

            return self::SUCCESS;
        }

        $orders = $shopify->ordersUpdatedSince(now()->toImmutable()->subDays(max(1, (int) $this->option('days'))));
        $applied = 0;

        foreach ($orders as $payload) {
            if ($sync->apply($payload) !== null) {
                $applied++;
            }
        }

        Cache::forever('shopify.last_reconciliation', ['at' => now()->toIso8601String(), 'checked' => count($orders), 'applied' => $applied]);
        $this->info("Checked {$applied} of ".count($orders).' recent Shopify orders.');

        return self::SUCCESS;
    }
}
