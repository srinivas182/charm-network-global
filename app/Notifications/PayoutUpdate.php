<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use App\Support\Money\Money;

final class PayoutUpdate extends AlertNotification
{
    /** @param 'paid'|'failed' $status */
    public function __construct(public readonly string $status, public readonly int $cents) {}

    public function type(): string
    {
        return AlertType::PAYOUT;
    }

    public function title(): string
    {
        return $this->status === 'paid'
            ? __('Payout of :amount paid', ['amount' => Money::cents($this->cents)->format()])
            : __('Payout of :amount could not be completed', ['amount' => Money::cents($this->cents)->format()]);
    }

    public function body(): string
    {
        return $this->status === 'paid'
            ? __('It is in your payout account now.')
            : __('The money is back in your wallet. Check your payout account details in Wallet & payouts.');
    }

    public function url(): string
    {
        return route('member.wallet');
    }
}
