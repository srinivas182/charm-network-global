<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class EventUpdate extends AlertNotification
{
    public function __construct(public readonly int $eventId, public readonly string $event, public readonly string $message) {}

    public function type(): string
    {
        return AlertType::EVENTS;
    }

    public function title(): string
    {
        return __('Update: :event', ['event' => $this->event]);
    }

    public function body(): string
    {
        return __($this->message);
    }

    public function url(): string
    {
        return route('member.events.show', $this->eventId);
    }
}
