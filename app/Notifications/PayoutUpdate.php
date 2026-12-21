<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use App\Support\Money\Money;

final class PayoutUpdate extends AlertNotification
{
    /** @param 'sent'|'paid'|'failed' $status */
    public function __construct(public readonly string $status, public readonly int $cents) {}

    public function type(): string
    {
        return AlertType::PAYOUT;
    }

    public function title(): string
    {
        $amount = Money::cents($this->cents)->format();

        return match ($this->status) {
            'sent' => __('Payout of :amount sent', ['amount' => $amount]),
            'paid' => __('Payout of :amount paid', ['amount' => $amount]),
            default => __('Payout of :amount could not be completed', ['amount' => $amount]),
        };
    }

    public function body(): string
    {
        return match ($this->status) {
            'sent' => __('It is on its way to your payout account. We will tell you when it arrives.'),
            'paid' => __('It is in your payout account now.'),
            default => __('The money is back in your wallet. Check your payout account details in Wallet & payouts.'),
        };
    }

    public function url(): string
    {
        return route('member.wallet');
    }
}
