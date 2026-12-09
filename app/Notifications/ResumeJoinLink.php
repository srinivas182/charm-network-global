<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent after step 1 of joining, so the visitor can finish later on any device. */
final class ResumeJoinLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $sponsorName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Finish joining Charm Network Global')
            ->line("You started joining Charm Network Global with {$this->sponsorName}.")
            ->line('Your progress is saved. Use this link to continue on any device:')
            ->action('Continue joining', $this->url)
            ->line('The link works for 7 days. If you did not start joining, you can ignore this email.');
    }
}
