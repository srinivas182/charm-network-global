<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Illuminate\Notifications\Messages\MailMessage;

/** A scheduled charge (auto-ship or annual fee) was declined: one tap to change card. */
final class PaymentDeclined extends AlertNotification
{
    public function __construct(public readonly string $what, public readonly ?string $amount, public readonly string $next) {}

    public function type(): string
    {
        return AlertType::PAYMENT_DECLINED;
    }

    public function title(): string
    {
        return 'Payment declined: '.$this->what;
    }

    public function body(): string
    {
        return $this->next;
    }

    public function url(): string
    {
        return route('member.books', ['change' => 'card']);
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
