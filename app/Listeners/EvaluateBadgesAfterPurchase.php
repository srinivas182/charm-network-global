<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Commerce\Events\BooksOrderPaid;
use App\Jobs\EvaluateBadges;

/** A paid Books order can earn "First Books Package". */
final class EvaluateBadgesAfterPurchase
{
    public function handle(BooksOrderPaid $event): void
    {
        if ($event->order->member_id !== null) {
            EvaluateBadges::dispatch($event->order->member_id)->afterCommit();
        }
    }
}
