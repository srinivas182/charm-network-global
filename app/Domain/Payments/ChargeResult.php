<?php

declare(strict_types=1);

namespace App\Domain\Payments;

final readonly class ChargeResult
{
    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const ERROR = 'error';

    public function __construct(
        public string $result,
        public string $message,
        public ?string $transactionId = null,
        public ?string $vaultId = null,
        public ?string $responseCode = null,
    ) {}

    public function approved(): bool
    {
        return $this->result === self::APPROVED;
    }

    /** Plain words for the member: never the raw processor text alone. */
    public function memberMessage(): string
    {
        return match ($this->result) {
            self::APPROVED => 'Payment approved.',
            self::DECLINED => 'Your card was declined ('.$this->message.'). Please check the details or use another card.',
            default => 'We could not reach the payment processor. You have not been charged. Please try again in a minute.',
        };
    }
}
