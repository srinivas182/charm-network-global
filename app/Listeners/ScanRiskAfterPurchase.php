<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Commerce\Events\BooksOrderPaid;
use App\Jobs\ScanMemberRisk;

/** After a paid Books order, check the buyer's card and devices against other accounts. */
final class ScanRiskAfterPurchase
{
    public function handle(BooksOrderPaid $event): void
    {
        if ($event->order->member_id !== null) {
            ScanMemberRisk::dispatch($event->order->member_id)->afterCommit();
        }
    }
}
