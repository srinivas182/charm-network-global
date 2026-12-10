<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent once to people on a country's waiting list when CNG opens it. Not a member notification. */
final class MarketOpened extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $name, public readonly string $country, public readonly string $language, public readonly string $joinUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = fn (string $key, array $replace = []): string => __($key, $replace, $this->language);

        return (new MailMessage)
            ->subject($t('Charm Network Global is now open in :country', ['country' => $this->country]))
            ->greeting($t('Hello :name,', ['name' => $this->name]))
            ->line($t('You asked us to tell you when Charm Network Global opens in :country. It is open now.', ['country' => $this->country]))
            ->action($t('Join now'), $this->joinUrl)
            ->line($t('This is the only message we send about it. We have removed your details from the waiting list.'));
    }
}
