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
 * @phpstan-type Terms array{version: string, priceCents: int, shippingUsCents: int, shippingInternationalCents: int, cycleDays: int, reminderDays: int, retryDays: list<int>, support: string, descriptor: string|null, noticeBusinessDays: int, cancelUrl: string}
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
            ->line(__('Auto-ship is optional: it is not required to join, earn commissions, or advance in rank. It simply places your Books purchase for each 30-day cycle for you.'))
            ->line($t['descriptor'] !== null
                ? __('On your card statement the charge appears as: :descriptor.', ['descriptor' => $t['descriptor']])
                : __('On your card statement the charge appears under Charm Network Global.'))
            ->line(__('How to change or cancel: in Books & auto-ship you can skip, change, or cancel with one click any time before your next charge, or contact :support at least :days business days before the charge.', ['support' => $t['support'], 'days' => $t['noticeBusinessDays']]))
            ->action(__('Cancel or change auto-ship'), $t['cancelUrl'])
            ->line(app(CompanyDetails::class)->returnsSentence())
            ->line(__('Terms version :version.', ['version' => $t['version']]));
    }
}
