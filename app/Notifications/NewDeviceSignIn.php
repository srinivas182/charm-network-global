<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Security alert after a sign-in from a browser the user has not used before. */
final class NewDeviceSignIn extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $ip, public readonly string $userAgent) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New sign-in to your Charm Network Global account')
            ->line('Your account was just signed in to from a new browser or device.')
            ->line('Device: '.mb_substr($this->userAgent, 0, 120))
            ->line('IP address: '.$this->ip)
            ->line('If this was you, no action is needed.')
            ->action('Not you? Reset your password now', route('password.request'))
            ->line('Resetting your password signs you out everywhere.');
    }
}
