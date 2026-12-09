<?php

declare(strict_types=1);

namespace App\Domain\Security;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * SMS one-time codes with abuse limits (checklist 8.1b):
 * at most 1 send per 60 seconds and 5 per hour per number; 5 wrong codes lock
 * the number for 15 minutes.
 */
final class TwoFactorService
{
    public const RESEND_SECONDS = 60;

    public function __construct(private readonly SmsVerifier $sms) {}

    /**
     * @return int seconds until another code may be requested (0 when sent now)
     *
     * @throws SmsDeliveryFailed
     */
    public function send(string $phoneE164): int
    {
        $key = 'sms-send:'.hash('sha256', $phoneE164);
        $hourKey = $key.':hour';

        if (RateLimiter::tooManyAttempts($key, 1)) {
            return RateLimiter::availableIn($key);
        }

        if (RateLimiter::tooManyAttempts($hourKey, 5)) {
            return RateLimiter::availableIn($hourKey);
        }

        $this->sms->send($phoneE164);
        RateLimiter::hit($key, self::RESEND_SECONDS);
        RateLimiter::hit($hourKey, 3600);

        return 0;
    }

    public function verify(string $phoneE164, string $code): bool
    {
        $key = 'sms-check:'.hash('sha256', $phoneE164);

        if ($this->isLocked($phoneE164)) {
            return false;
        }

        $code = preg_replace('/\D+/', '', $code) ?? '';

        if (strlen($code) === 6 && $this->sms->check($phoneE164, $code)) {
            RateLimiter::clear($key);

            return true;
        }

        RateLimiter::hit($key, 900);

        return false;
    }

    public function isLocked(string $phoneE164): bool
    {
        return RateLimiter::tooManyAttempts('sms-check:'.hash('sha256', $phoneE164), 5);
    }

    /**
     * Eight single-use recovery codes, e.g. "K7Q2-9XMP". Store only the hashes.
     *
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public static function newRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $plain[] = Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        }

        return ['plain' => $plain, 'hashed' => array_map(fn (string $c): string => hash('sha256', $c), $plain)];
    }
}
