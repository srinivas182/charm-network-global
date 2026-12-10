<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Commerce\Order;
use App\Support\Money\Money;

/**
 * Stand-in used outside production until Avalara keys are saved: tax is $0.00.
 */
final class ZeroTax implements TaxService
{
    public function quote(TaxRequest $request): Money
    {
        return Money::zero();
    }

    public function commit(Order $order): string
    {
        return 'not-sent-'.$order->reference;
    }

    public function void(Order $order): void {}
}
