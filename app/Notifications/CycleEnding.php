<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class CycleEnding extends AlertNotification
{
    public function __construct(public readonly int $daysLeft, public readonly string $resetsOn) {}

    public function type(): string
    {
        return AlertType::CYCLE_ENDING;
    }

    public function title(): string
    {
        return __(':days days left to buy Books this cycle', ['days' => $this->daysLeft]);
    }

    public function body(): string
    {
        return __('Your cycle resets on :date and has no Books purchase yet. Buy before then to stay active and keep earning.', ['date' => $this->resetsOn]);
    }

    public function url(): string
    {
        return route('member.books');
    }
}
