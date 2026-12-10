<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/**
 * The outside services CNG connects with its own accounts (ADR-0008).
 * Keys for each are entered by CNG in the back office (A15), never by MCS.
 */
enum Provider: string
{
    case Nmi = 'nmi';
    case Stripe = 'stripe';
    case Paymenture = 'paymenture';
    case PayQuicker = 'payquicker';
    case Avalara = 'avalara';
    case Lulu = 'lulu';
    case Shopify = 'shopify';
    case Twilio = 'twilio';
    case Email = 'email';
    case Zendesk = 'zendesk';
    case Mailchimp = 'mailchimp';
    case Ai = 'ai';
    case Fx = 'fx';

    public function label(): string
    {
        return match ($this) {
            self::Nmi => 'NMI (1Merchant) card payments',
            self::Stripe => 'Stripe card payments (optional)',
            self::Paymenture => 'Paymenture payouts',
            self::PayQuicker => 'PayQuicker payouts',
            self::Avalara => 'Avalara sales tax',
            self::Lulu => 'Lulu print and ship',
            self::Shopify => 'Shopify clothing store',
            self::Twilio => 'Twilio SMS codes',
            self::Email => 'Email sending',
            self::Zendesk => 'Zendesk support',
            self::Mailchimp => 'Mailchimp email marketing',
            self::Ai => 'AI help assistant (Anthropic, optional)',
            self::Fx => 'Exchange rates (Open Exchange Rates, optional)',
        };
    }
}
