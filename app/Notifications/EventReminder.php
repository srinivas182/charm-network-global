<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Carbon\CarbonImmutable;

final class EventReminder extends AlertNotification
{
    public function __construct(public readonly int $eventId, public readonly string $event, public readonly string $startsAt, public readonly string $which) {}

    public function type(): string
    {
        return AlertType::EVENTS;
    }

    public function title(): string
    {
        return $this->which === 'hour' ? __(':event starts within the hour', ['event' => $this->event]) : __(':event is tomorrow', ['event' => $this->event]);
    }

    public function body(): string
    {
        $at = CarbonImmutable::parse($this->startsAt)->setTimezone('America/New_York');
        $at = $at->locale(app()->getLocale());
        $at = $at instanceof CarbonImmutable ? $at->isoFormat('LLLL') : (string) $this->startsAt;

        return __('Starts :time (New York time). Open the event for the link or address.', ['time' => $at]);
    }

    public function url(): string
    {
        return route('member.events.show', $this->eventId);
    }
}
