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
        return __('Auto-ship renews on :date', ['date' => $this->date]);
    }

    public function body(): string
    {
        return __('Your Books Package will be charged to :card on :date.', ['card' => $this->card, 'date' => $this->date]);
    }

    public function url(): string
    {
        return route('member.books');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your Books auto-ship renews on :date', ['date' => $this->date]))
            ->line(__('Your monthly Books Package will be charged to :card on :date.', ['card' => $this->card, 'date' => $this->date]))
            ->line(__('This keeps you active for your next cycle and keeps your clothing earnings switched on.'))
            ->action(__('Check card and address'), route('member.books'))
            ->line(__('Need a different date this month? You can move it or skip a month from the same page.'))
            ->line(__('To stop auto-ship, cancel on the same page before :date and you will not be charged.', ['date' => $this->date]));
    }
}
