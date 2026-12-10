<?php

declare(strict_types=1);

namespace App\Domain\Payouts\PayQuicker;

use RuntimeException;

/** PayQuicker answered a payment with an error: nothing was sent. */
final class PayQuickerRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    /** 4xx: our request was refused, retrying will not help. 5xx: their side, retry. */
    public function isFinal(): bool
    {
        return $this->status >= 400 && $this->status < 500;
    }
}
