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
    case Avalara = 'avalara';
    case Lulu = 'lulu';
    case Shopify = 'shopify';
    case Twilio = 'twilio';

    public function label(): string
    {
        return match ($this) {
            self::Nmi => 'NMI (1Merchant) card payments',
            self::Avalara => 'Avalara sales tax',
            self::Lulu => 'Lulu print and ship',
            self::Shopify => 'Shopify clothing store',
            self::Twilio => 'Twilio SMS codes',
        };
    }
}
