<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use App\Domain\Settings\CompanyDetails;
use App\Support\Money\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sprint 24c · The acknowledgment a member keeps when Books auto-ship starts: what is charged,
 * how often, when the first renewal is, the reminder, and how to skip or cancel.
 *
 * @phpstan-type Terms array{version: string, priceCents: int, shippingUsCents: int, shippingInternationalCents: int, cycleDays: int, reminderDays: int, retryDays: list<int>}
 */
final class AutoshipConfirmed extends AlertNotification
{
    /** @param Terms $terms */
    public function __construct(
        public readonly string $firstCharge,
        public readonly string $card,
        public readonly array $terms,
    ) {
        $this->afterCommit();
    }

    public function type(): string
    {
        return AlertType::AUTOSHIP_CONFIRMED;
    }

    public function title(): string
    {
        return __('Your Books auto-ship is on');
    }

    public function body(): string
    {
        return __('Next charge :date to :card. You can skip a month or cancel any time in Books & auto-ship.', ['date' => $this->firstCharge, 'card' => $this->card]);
    }

    public function url(): string
    {
        return route('member.books');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = $this->terms;
        $price = Money::cents($t['priceCents'])->format();

        return (new MailMessage)
            ->subject(__('Your Books auto-ship is on — please keep this email'))
            ->line(__('Thank you. This email confirms the auto-ship you agreed to. Please keep it for your records.'))
            ->line(__('What you get: one Books Package (one printed book), shipped to the address you gave.'))
            ->line(__('What you pay: :price plus shipping and any sales tax, every :days days, to :card, until you cancel.', ['price' => $price, 'days' => $t['cycleDays'], 'card' => $this->card]))
            ->line(__('Your next auto-ship charge: :date.', ['date' => $this->firstCharge]))
            ->line(__('We email you :days days before every charge.', ['days' => $t['reminderDays']]))
            ->line(__('What it does: it counts as your Books purchase for each 30-day cycle, keeps you active and unlocks clothing earnings.'))
            ->line(__('How to change or cancel: in Books & auto-ship you can skip a month, move the date, change the card or address, or cancel online at any time. Cancelling before a charge date stops that charge.'))
            ->action(__('Open Books & auto-ship'), route('member.books'))
            ->line(app(CompanyDetails::class)->returnsSentence())
            ->line(__('Terms version :version.', ['version' => $t['version']]));
    }
}
