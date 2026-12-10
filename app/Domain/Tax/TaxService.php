<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Commerce\Order;
use App\Support\Money\Money;

/**
 * Sales tax on Books orders. Membership fees are never taxed or sent to the tax service.
 */
interface TaxService
{
    /** Tax for an order before payment (not recorded for returns). */
    public function quote(TaxRequest $request): Money;

    /** Records a paid order for tax returns. Runs on the queue, never during checkout. */
    public function commit(Order $order): string;

    /** Voids a committed order (full refund or chargeback). Runs on the queue. */
    public function void(Order $order): void;
}
