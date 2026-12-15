<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Whether a missing outside service may use its built-in test stand-in.
 *
 * Always outside production. On the live server only while pre-launch test mode is on
 * (config cng.test_mode), so CNG can test before every provider's keys arrive. Never once
 * test mode is switched off for go-live.
 */
final class TestMode
{
    public static function standInsAllowed(): bool
    {
        return ! app()->isProduction() || (bool) config('cng.test_mode');
    }
}
