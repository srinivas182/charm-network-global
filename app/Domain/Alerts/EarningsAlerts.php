<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

use App\Domain\Commissions\CommissionEntry;
use App\Models\User;
use App\Notifications\CommissionEarned;

/** One "you earned" alert per earner per order, after the commissions are posted. */
final class EarningsAlerts
{
    /** @param list<CommissionEntry> $entries */
    public function send(array $entries, string $what): void
    {
        $byMember = [];

        foreach ($entries as $entry) {
            if ($entry->net_cents > 0) {
                $byMember[$entry->member_id][] = $entry;
            }
        }

        foreach ($byMember as $memberId => $lines) {
            $user = User::query()->whereHas('member', fn ($q) => $q->whereKey($memberId))->first();
            $first = $lines[0];
            $buyer = $first->buyer_member_id === null ? 'a customer' : (string) (User::query()->whereHas('member', fn ($q) => $q->whereKey($first->buyer_member_id))->value('name') ?? 'a team member');

            $user?->notify(new CommissionEarned(
                array_sum(array_map(fn (CommissionEntry $e): int => $e->net_cents, $lines)),
                $buyer,
                $what,
                $first->release_at->toFormattedDateString(),
            ));
        }
    }
}
