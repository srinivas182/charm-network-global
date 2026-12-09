<?php

declare(strict_types=1);

namespace App\Domain\Security;

/**
 * Sends and checks one-time SMS codes. Production uses Twilio Verify
 * (CNG's own Twilio account); local and test environments use LogSmsVerifier.
 */
interface SmsVerifier
{
    /** @throws SmsDeliveryFailed */
    public function send(string $phoneE164): void;

    public function check(string $phoneE164, string $code): bool;
}
