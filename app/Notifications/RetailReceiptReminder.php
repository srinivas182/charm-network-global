<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Carbon\CarbonImmutable;

/** Sprint 25c · Monthly and urgent reminders to record an Honesty Receipt. */
final class RetailReceiptReminder extends AlertNotification
{
    public function __construct(public readonly string $month, public readonly ?int $daysLeft) {}

    public function type(): string
    {
        return AlertType::RETAIL_RECEIPT;
    }

    public function title(): string
    {
        if ($this->daysLeft === null) {
            return __('No Honesty Receipt recorded for :month', ['month' => $this->monthName()]);
        }

        return $this->daysLeft === 1
            ? __('Urgent: last day to record this month\'s Honesty Receipt')
            : __('Urgent: :days days left to record this month\'s Honesty Receipt', ['days' => $this->daysLeft]);
    }

    public function body(): string
    {
        return $this->daysLeft === null
            ? __('Record at least one retail sale to a customer outside the network each month. Open the retail log to add this month\'s receipt.')
            : __('You have not recorded a retail sale this month. Add an Honesty Receipt in the retail log before the month ends.');
    }

    public function url(): string
    {
        return route('retail-log');
    }

    private function monthName(): string
    {
        /** @var CarbonImmutable $date locale() with an argument returns the date */
        $date = CarbonImmutable::parse($this->month.'-01')->locale(app()->getLocale());

        return $date->isoFormat('MMMM YYYY');
    }
}
