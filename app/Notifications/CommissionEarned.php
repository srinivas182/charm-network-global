<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use App\Support\Money\Money;

final class CommissionEarned extends AlertNotification
{
    public function __construct(public readonly int $cents, public readonly string $buyer, public readonly string $what, public readonly string $releaseOn) {}

    public function type(): string
    {
        return AlertType::COMMISSION_EARNED;
    }

    public function title(): string
    {
        return __('You earned :amount', ['amount' => Money::cents($this->cents)->format()]);
    }

    public function body(): string
    {
        return __('From :buyer (:what). It is released to your wallet on :date.', ['buyer' => $this->buyer === 'a customer' ? __('a customer') : $this->buyer, 'what' => __($this->what), 'date' => $this->releaseOn]);
    }

    public function url(): string
    {
        return route('member.commissions');
    }
}
