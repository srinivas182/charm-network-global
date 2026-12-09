<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A scheduled charge (auto-ship or annual fee) was declined: one tap to change card. */
final class PaymentDeclined extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $what, public readonly ?string $amount, public readonly string $next) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Payment declined: '.$this->what)
            ->line('Your card was declined for your '.$this->what.($this->amount !== null ? " ({$this->amount})" : '').'.')
            ->line($this->next)
            ->action('Change card', route('member.books', ['change' => 'card']));
    }
}
