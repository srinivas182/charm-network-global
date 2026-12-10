<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use Illuminate\Support\Str;

/**
 * Stand-in used outside production until the chosen provider is connected. Payouts to an
 * account reference containing "fail" fail, so the return path can be tested.
 */
final class TestPayoutProvider implements PayoutProvider
{
    public function name(): string
    {
        return 'test';
    }

    public function send(Payout $payout, PayoutAccount $account): PayoutResult
    {
        return str_contains($account->account_ref, 'fail')
            ? new PayoutResult('failed', null, 'Test provider: account not found')
            : new PayoutResult('paid', 'test-'.Str::lower(Str::random(10)), 'Test payout');
    }

    public function portalUrl(): ?string
    {
        return null;
    }
}
