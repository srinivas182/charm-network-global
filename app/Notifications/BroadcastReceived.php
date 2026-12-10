<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;

final class BroadcastReceived extends AlertNotification
{
    public function __construct(public readonly string $from, public readonly string $subject, public readonly int $broadcastId) {}

    public function type(): string
    {
        return AlertType::BROADCAST;
    }

    public function title(): string
    {
        return __('Message from :from', ['from' => $this->from]);
    }

    public function body(): string
    {
        return $this->subject;
    }

    public function url(): string
    {
        return route('member.messages', ['open' => $this->broadcastId]);
    }
}
