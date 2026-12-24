<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

/** A short note from an upline, sent through the platform so contact details stay private. */
final class TeamNote extends AlertNotification
{
    public function __construct(public readonly string $from, public readonly string $text) {}

    public function type(): string
    {
        return AlertType::TEAM_NOTE;
    }

    public function title(): string
    {
        return __('A note from :name', ['name' => $this->from]);
    }

    public function body(): string
    {
        return $this->text;
    }

    public function url(): string
    {
        return route('member.messages', ['tab' => 'notes']);
    }

    public function toSms(object $notifiable): string
    {
        return 'CNG: '.__(':name sent you a note.', ['name' => $this->from]).' '.$this->url();
    }
}
