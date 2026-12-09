<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Support\Money\Money;

final class NoFeeWallet implements FeeWallet
{
    public function take(Member $member, Money $amount, string $reason): Money
    {
        return Money::zero();
    }
}
