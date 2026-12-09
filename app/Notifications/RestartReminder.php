<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Dormant member: days left to restart and keep their place in the tree (D4). */
final class RestartReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $daysLeft, public readonly string $deadline) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = $this->daysLeft === 1 ? '1 day' : "{$this->daysLeft} days";

        return (new MailMessage)
            ->subject("{$days} left to keep your place in Charm Network Global")
            ->line('Your account is dormant because there was no Books purchase in your last cycle.')
            ->line("Buy a Books Package by {$this->deadline} to become active again and keep your place in the tree. After that date the position is forfeited.")
            ->action('Buy Books & restart', route('member.books'));
    }
}
