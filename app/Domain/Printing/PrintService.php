<?php

declare(strict_types=1);

namespace App\Domain\Printing;

use App\Domain\Commerce\Order;
use App\Domain\Commerce\Product;

/**
 * Print-on-demand for paid Books orders. Always called from the queue.
 */
interface PrintService
{
    /** Creates the print job and returns its id at the printer. */
    public function createJob(Order $order, Product $product): string;
}
