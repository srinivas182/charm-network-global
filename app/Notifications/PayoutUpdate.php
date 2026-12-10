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
            ? 'Payout of '.Money::cents($this->cents)->format().' paid'
            : 'Payout of '.Money::cents($this->cents)->format().' could not be completed';
    }

    public function body(): string
    {
        return $this->status === 'paid'
            ? 'It is in your payout account now.'
            : 'The money is back in your wallet. Check your payout account details in Wallet & payouts.';
    }

    public function url(): string
    {
        return route('member.wallet');
    }
}
