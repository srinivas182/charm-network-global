<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A few days before a Books auto-ship renewal (D6). */
final class AutoshipUpcoming extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $date, public readonly string $card) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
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
