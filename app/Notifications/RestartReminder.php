<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Illuminate\Notifications\Messages\MailMessage;

/** Dormant member: days left to restart and keep their place in the tree (D4). */
final class RestartReminder extends AlertNotification
{
    public function __construct(public readonly int $daysLeft, public readonly string $deadline) {}

    public function type(): string
    {
        return AlertType::RESTART_REMINDER;
    }

    public function title(): string
    {
        return trans_choice('{1} 1 day left to keep your place|[2,*] :count days left to keep your place', $this->daysLeft);
    }

    public function body(): string
    {
        return __('Buy a Books Package by :date to become active again and keep your place in the tree.', ['date' => $this->deadline]);
    }

    public function url(): string
    {
        return route('member.books');
    }

    public function toMail(object $notifiable): MailMessage
    {

        return (new MailMessage)
            ->subject($this->title().' · Charm Network Global')
            ->line(__('Your account is dormant because there was no Books purchase in your last cycle.'))
            ->line($this->body().' '.__('After that date the position is forfeited.'))
            ->action(__('Buy Books & restart'), route('member.books'));
    }
}
