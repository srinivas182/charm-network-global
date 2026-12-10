<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Illuminate\Notifications\Messages\MailMessage;

/** A scheduled charge (auto-ship or annual fee) was declined: one tap to change card. */
final class PaymentDeclined extends AlertNotification
{
    /** @param array<string, string|int> $nextParams values for the :placeholders in $next */
    public function __construct(public readonly string $what, public readonly ?string $amount, public readonly string $next, public readonly array $nextParams = []) {}

    public function type(): string
    {
        return AlertType::PAYMENT_DECLINED;
    }

    public function title(): string
    {
        return __('Payment declined: :what', ['what' => __($this->what)]);
    }

    public function body(): string
    {
        return __($this->next, $this->nextParams);
    }

    public function url(): string
    {
        return route('member.books', ['change' => 'card']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Payment declined: :what', ['what' => __($this->what)]))
            ->line(__('Your card was declined for your :what.', ['what' => __($this->what).($this->amount !== null ? " ({$this->amount})" : '')]))
            ->line(__($this->next, $this->nextParams))
            ->action(__('Change card'), route('member.books', ['change' => 'card']));
    }
}
