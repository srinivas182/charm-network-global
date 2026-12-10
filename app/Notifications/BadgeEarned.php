<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class BadgeEarned extends AlertNotification
{
    public function __construct(public readonly string $badge) {}

    public function type(): string
    {
        return AlertType::RECOGNITION;
    }

    public function title(): string
    {
        return __('New badge: :badge', ['badge' => $this->badge]);
    }

    public function body(): string
    {
        return __('Well done! Your team can see it in their celebrations.');
    }

    public function url(): string
    {
        return route('member.celebrations');
    }
}
