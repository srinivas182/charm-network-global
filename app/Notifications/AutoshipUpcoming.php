<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Illuminate\Notifications\Messages\MailMessage;

/** A few days before a Books auto-ship renewal (D6). */
final class AutoshipUpcoming extends AlertNotification
{
    public function __construct(public readonly string $date, public readonly string $card) {}

    public function type(): string
    {
        return AlertType::AUTOSHIP_UPCOMING;
    }

    public function title(): string
    {
        return 'Auto-ship renews on '.$this->date;
    }

    public function body(): string
    {
        return "Your Books Package will be charged to {$this->card} on {$this->date}.";
    }

    public function url(): string
    {
        return route('member.books');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Books auto-ship renews on '.$this->date)
            ->line("Your monthly Books Package will be charged to {$this->card} on {$this->date}.")
            ->line('This keeps you active for your next cycle and keeps your clothing earnings switched on.')
            ->action('Check card and address', route('member.books'))
            ->line('Need a different date this month? You can move it or skip a month from the same page.');
    }
}
