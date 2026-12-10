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
        return "{$this->daysLeft} days left to buy Books this cycle";
    }

    public function body(): string
    {
        return "Your cycle resets on {$this->resetsOn} and has no Books purchase yet. Buy before then to stay active and keep earning.";
    }

    public function url(): string
    {
        return route('member.books');
    }
}
