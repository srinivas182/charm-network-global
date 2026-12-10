<?php

declare(strict_types=1);

namespace App\Domain\Printing;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Product;

/**
 * Stand-in used outside production until Lulu keys are saved: nothing is printed.
 */
final class FakePrint implements PrintService
{
    public function createJob(Order $order, Product $product): string
    {
        return 'fake-'.$order->reference;
    }

    public function cancel(string $jobId): bool
    {
        return true;
    }
}
