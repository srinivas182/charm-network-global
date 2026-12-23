<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Compliance\HonestyReceipts;
use App\Domain\Compliance\RetailSale;
use App\Domain\Settings\CompanyDetails;
use App\Support\Money\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sprint 25c · The receipt emailed to a retail customer. It asks them to confirm the purchase,
 * which is how a recorded sale becomes "verified". The link holds a one-off token; only its hash
 * is stored.
 */
final class RetailReceipt extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $saleId, public readonly string $token, public readonly string $memberName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sale = RetailSale::query()->findOrFail($this->saleId);
        $url = route('receipt.show', ['token' => $this->token]);
        $method = ['cash' => __('Cash'), 'check' => __('Check'), 'money_order' => __('Money order'), 'card' => __('Credit / debit card')][$sale->payment_method] ?? $sale->payment_method;
        $company = app(CompanyDetails::class)->get();

        $mail = (new MailMessage)
            ->subject(__('Your receipt from :name (Charm Network Global)', ['name' => $this->memberName]))
            ->greeting(__('Hello :name,', ['name' => $sale->customer_name]))
            ->line(__(':member, an independent Charm Network Global distributor, recorded this sale to you:', ['member' => $this->memberName]))
            ->line(__('Date: :date', ['date' => $sale->sold_on->format('m/d/Y')]))
            ->line(__('Product: :product', ['product' => $sale->items]))
            ->line(__('Amount: :amount · paid by :method', ['amount' => Money::cents($sale->amount_cents)->format(), 'method' => $method]))
            ->line(__('Did you make this purchase? Please answer with one click. It helps us make sure every sale is genuine.'))
            ->action(__('Answer Yes or No'), $url)
            ->line(__('The link works for :days days. If you did not buy anything, choose "No" and our compliance team will look into it.', ['days' => HonestyReceipts::ANSWER_DAYS]))
            ->line(app(CompanyDetails::class)->returnsSentence());

        if ($company['support_email'] !== null) {
            $mail->line(__('Questions: :email', ['email' => $company['support_email']]));
        }

        return $mail;
    }
}
