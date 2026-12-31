<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Shopify\ShopifyCustomers;
use Illuminate\Console\Command;

/**
 * Sprint 29i · Members' store accounts and personal 20% codes are queued every hour, not only in the
 * daily run, so a member waits at most an hour after joining, or after the store grants the app a
 * missing permission. Members already in step are skipped by ShopifyCustomers::due().
 */
final class SyncShopifyMembers extends Command
{
    protected $signature = 'cng:shopify-members-sync';

    protected $description = 'Queue store accounts and member discount codes that are missing or out of date';

    public function handle(ShopifyCustomers $customers): int
    {
        if (! $customers->connected()) {
            $this->info('The Shopify clothing store is not connected; nothing to do.');

            return self::SUCCESS;
        }

        $this->info('Queued '.$customers->queueDue().' member(s) for the store.');

        return self::SUCCESS;
    }
}
