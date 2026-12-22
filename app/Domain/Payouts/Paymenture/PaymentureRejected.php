<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use RuntimeException;

/** Paymenture answered with an error. */
final class PaymentureRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    /** 4xx (except timeouts and rate limits): our request was refused, retrying will not help. 5xx: their side, retry. */
    public function isFinal(): bool
    {
        return $this->status >= 400 && $this->status < 500 && ! in_array($this->status, [408, 429], true);
    }

    /** 409 on a payout: this externalTransactionId was already sent. */
    public function isDuplicate(): bool
    {
        return $this->status === 409;
    }
}
