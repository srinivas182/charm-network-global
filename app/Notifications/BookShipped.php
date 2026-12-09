<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lulu reported the book as shipped. */
final class BookShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $reference, public readonly ?string $trackingUrl) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Your book is on its way')->line("Order {$this->reference} has been printed and shipped.");

        return $this->trackingUrl !== null ? $mail->action('Track your book', $this->trackingUrl) : $mail->action('See your orders', route('member.books'));
    }
}
