<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Thanks a website visitor for their question. Sent once, to the address they gave. */
final class SiteLeadAutoReply extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $firstName, public readonly string $language) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $es = $this->language === 'es';

        return (new MailMessage)
            ->subject($es ? "{$this->firstName} recibió tu pregunta" : "{$this->firstName} got your question")
            ->greeting($es ? '¡Gracias!' : 'Thank you!')
            ->line($es ? "{$this->firstName}, distribuidor independiente de Charm Network Global, recibió tu mensaje y te responderá pronto."
                : "{$this->firstName}, an independent distributor of Charm Network Global, has your message and will reply soon.")
            ->line($es ? 'Si no enviaste esta pregunta, puedes ignorar este correo.' : "If you didn't send this question, you can ignore this email.");
    }
}
