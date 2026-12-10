<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Alerts\EarningsAlerts;
use App\Domain\Commerce\Events\BooksOrderPaid;
use App\Domain\Commissions\CommissionEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Posts Books commissions within seconds of payment, on the queue so a problem here can
 * never undo a member's payment. Posting twice is impossible (one run per order).
 */
final class PostBooksCommissions implements ShouldQueue, ShouldQueueAfterCommit
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(private readonly CommissionEngine $engine) {}

    public function handle(BooksOrderPaid $event): void
    {
        $entries = $this->engine->postBooks($event->order->fresh() ?? $event->order, $event->restart);
        app(EarningsAlerts::class)->send($entries, 'Books order');
    }
}
