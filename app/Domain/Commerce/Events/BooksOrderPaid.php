<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Events;

use App\Domain\Commerce\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A Books order was paid. The commission engine (Week 3) listens for this to post
 * the Books commissions to the buyer's five upline levels.
 */
final class BooksOrderPaid
{
    use Dispatchable;

    /** @param bool $restart the buyer was dormant: this purchase restarted them */
    public function __construct(public readonly Order $order, public readonly bool $restart = false) {}
}
