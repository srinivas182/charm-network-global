<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sprint 24d · Security notice to the account's (old) email address when the email or phone is
 * being changed or has been changed, so an unwanted change is noticed.
 */
final class ContactChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'email'|'phone' $what */
    public function __construct(public readonly string $what, public readonly string $to, public readonly bool $done)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match (true) {
            $this->what === 'email' && ! $this->done => __('Someone asked to change your email address'),
            $this->what === 'email' => __('Your email address was changed'),
            default => __('Your mobile number was changed'),
        };
        $line = match (true) {
            $this->what === 'email' && ! $this->done => __('A request was made to change your account email to :to. It changes only when the link sent to that address is opened.', ['to' => $this->to]),
            $this->what === 'email' => __('Your account email is now :to. Security notices go to the new address from now on.', ['to' => $this->to]),
            default => __('Your account mobile number is now :to. Sign-in codes go to the new number from now on.', ['to' => $this->to]),
        };

        return (new MailMessage)->subject($subject)->line($line)
            ->line(__('If this was not you, contact Support straight away and change your password.'))
            ->action(__('Contact Support'), url('/support'));
    }
}
