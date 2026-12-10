<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

final readonly class PayoutResult
{
    /** @param 'sent'|'paid'|'failed' $status */
    public function __construct(public string $status, public ?string $reference, public string $message = '') {}
}
