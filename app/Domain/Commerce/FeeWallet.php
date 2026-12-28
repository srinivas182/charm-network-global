<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Support\Money\Money;

/**
 * Takes annual-fee installments from a member's withdrawable commissions before the card
 * is charged (D12). The wallet arrives with the commission engine in Week 3; until then
 * NoFeeWallet takes nothing and the full installment goes to the card.
 */
interface FeeWallet
{
    /** Takes up to $amount from available commissions and returns what was taken. */
    public function take(Member $member, Money $amount, string $reason): Money;
}
