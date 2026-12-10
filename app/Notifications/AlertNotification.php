<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A member alert: always in the bell (in-app), plus email, text and phone notification as
 * the member chose on Security & privacy. Subclasses give the words; mail can be overridden.
 */
abstract class AlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    abstract public function type(): string;

    abstract public function title(): string;

    abstract public function body(): string;

    abstract public function url(): string;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(AlertPreferences::class)->channels($notifiable, $this->type());
    }

    /** @return array{type: string, title: string, body: string, url: string} */
    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type(), 'title' => $this->title(), 'body' => $this->body(), 'url' => $this->url()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title())->line($this->body())->action(__('Open'), $this->url());
    }

    /** Short text message (under 160 characters where possible). */
    public function toSms(object $notifiable): string
    {
        return 'CNG: '.$this->title().'. '.$this->url();
    }

    /** Phone notification; the service worker opens `data.url` when it is tapped. */
    public function toWebPush(object $notifiable, mixed $notification = null): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title())
            ->body($this->body())
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag($this->type())
            ->data(['url' => $this->url()])
            ->options(['TTL' => 86400, 'urgency' => 'normal']);
    }
}
