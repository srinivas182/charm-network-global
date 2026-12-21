<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sprint 24d · Sent to the NEW address: the change happens only when this link is opened. */
final class ConfirmNewEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $name)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your new email address'))
            ->line(__('Hi :name, you asked to use this address for your Charm Network Global account.', ['name' => $this->name]))
            ->action(__('Confirm this email address'), $this->url)
            ->line(__('The link works for 24 hours. If you did not ask for this, ignore this email; nothing changes.'));
    }
}
