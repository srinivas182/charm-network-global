<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Illuminate\Support\Str;

/** A27 · CNG support answered a member's ticket. */
final class SupportReplied extends AlertNotification
{
    public function __construct(public readonly string $reference, public readonly string $subject, public readonly string $text) {}

    public function type(): string
    {
        return AlertType::SUPPORT_REPLY;
    }

    public function title(): string
    {
        return __('Support answered :reference', ['reference' => $this->reference]);
    }

    public function body(): string
    {
        return $this->subject."\n\n".Str::limit($this->text, 400);
    }

    public function url(): string
    {
        return route('member.support');
    }

    public function toSms(object $notifiable): string
    {
        return 'CNG: '.__('Support answered :reference.', ['reference' => $this->reference]).' '.$this->url();
    }
}
