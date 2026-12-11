<?php

declare(strict_types=1);

namespace App\Domain\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Local and test stand-in for Twilio Verify. Generates a 6-digit code, writes it
 * to the log (and the session flash, see TwoFactorService), and checks it.
 * Never used in production (AppServiceProvider refuses it there).
 */
final class LogSmsVerifier implements SmsVerifier
{
    public function send(string $phoneE164): void
    {
        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($phoneE164), $code, now()->addMinutes(10));
        Log::info("SMS code for {$phoneE164}: {$code}");
    }

    public function check(string $phoneE164, string $code): bool
    {
        $expected = Cache::get($this->key($phoneE164));

        if (is_string($expected) && hash_equals($expected, $code)) {
            Cache::forget($this->key($phoneE164));

            return true;
        }

        return false;
    }

    /** Shown on the code screens: the fixed code in pre-launch test mode, or (local development only) the code that would have been texted. */
    public static function localHint(string $phoneE164): ?string
    {
        if (config('cng.test_sign_in')) {
            return TestCodeSmsVerifier::CODE;
        }

        if (! app()->environment('local') || config('services.twilio.driver') !== 'log') {
            return null;
        }

        return app(self::class)->lastCode($phoneE164);
    }

    /** For tests and the local "your code is …" hint. */
    public function lastCode(string $phoneE164): ?string
    {
        $code = Cache::get($this->key($phoneE164));

        return is_string($code) ? $code : null;
    }

    private function key(string $phoneE164): string
    {
        return 'sms-code:'.hash('sha256', $phoneE164);
    }
}
