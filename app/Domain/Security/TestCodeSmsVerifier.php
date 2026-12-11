<?php

declare(strict_types=1);

namespace App\Domain\Security;

/**
 * Pre-launch test mode (CNG_TEST_SIGN_IN=true): no SMS is sent and the code is always 123456,
 * shown on the code screens so QA can sign in. Accounts are then protected by their password only,
 * so the go-live check fails while this is on. Turned off by adding the Twilio secrets and deploying.
 */
final class TestCodeSmsVerifier implements SmsVerifier
{
    public const CODE = '123456';

    public function send(string $phoneE164): void
    {
        // Nothing is sent in test mode.
    }

    public function check(string $phoneE164, string $code): bool
    {
        return hash_equals(self::CODE, $code);
    }
}
