<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class TeamMemberJoined extends AlertNotification
{
    public function __construct(public readonly string $name, public readonly int $memberId) {}

    public function type(): string
    {
        return AlertType::TEAM_JOINED;
    }

    public function title(): string
    {
        return "{$this->name} joined your team";
    }

    public function body(): string
    {
        return "{$this->name} (#{$this->memberId}) joined with your link. Say welcome and help them place their first Books order.";
    }

    public function url(): string
    {
        return route('member.team');
    }
}
