<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Alerts\AlertType;
use App\Domain\Settings\CompanyDetails;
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
        return __('Your book is on its way');
    }

    public function body(): string
    {
        return __('Order :reference has been printed and shipped.', ['reference' => $this->reference]);
    }

    public function url(): string
    {
        return $this->trackingUrl ?? route('member.books');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title())->line($this->body())->line(app(CompanyDetails::class)->returnsSentence());

        return $this->trackingUrl !== null ? $mail->action(__('Track your book'), $this->trackingUrl) : $mail->action(__('See your orders'), route('member.books'));
    }
}
