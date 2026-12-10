<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

/**
 * Sends a member's payout to their account at the payout provider (Paymenture or PayQuicker).
 */
interface PayoutProvider
{
    /** paymenture, payquicker or test */
    public function name(): string;

    public function send(Payout $payout, PayoutAccount $account): PayoutResult;

    /** Where members sign in to see and withdraw their money, if known. */
    public function portalUrl(): ?string;
}
