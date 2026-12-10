<?php

declare(strict_types=1);

namespace App\Domain\Api;

/** What an API key may read. Every v1 endpoint is read-only. */
enum ApiScope: string
{
    case Members = 'members.read';
    case Contact = 'members.contact';
    case Orders = 'orders.read';
    case Commissions = 'commissions.read';
    case Cycles = 'cycles.read';
    case Payouts = 'payouts.read';
    case Events = 'events.read';

    public function label(): string
    {
        return match ($this) {
            self::Members => 'Members: ID, username, name, sponsor, status, dates',
            self::Contact => 'Member contact details: email and mobile (only add for a CRM or email tool)',
            self::Orders => 'Books orders',
            self::Commissions => 'Commission ledger lines',
            self::Cycles => 'Member cycles',
            self::Payouts => 'Payouts',
            self::Events => 'Events (no meeting links or check-in codes)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s): string => $s->value, self::cases());
    }
}
