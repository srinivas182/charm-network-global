<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use Illuminate\Notifications\Messages\MailMessage;

/** Lulu reported the book as shipped. */
final class BookShipped extends AlertNotification
{
    public function __construct(public readonly string $reference, public readonly ?string $trackingUrl) {}

    public function type(): string
    {
        return AlertType::BOOK_SHIPPED;
    }

    public function title(): string
    {
        return 'Your book is on its way';
    }

    public function body(): string
    {
        return "Order {$this->reference} has been printed and shipped.";
    }

    public function url(): string
    {
        return $this->trackingUrl ?? route('member.books');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Your book is on its way')->line("Order {$this->reference} has been printed and shipped.");

        return $this->trackingUrl !== null ? $mail->action('Track your book', $this->trackingUrl) : $mail->action('See your orders', route('member.books'));
    }
}
