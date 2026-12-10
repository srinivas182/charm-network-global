<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

/** Phone notifications are offered only once this environment has its VAPID keys. */
final class WebPushReady
{
    public static function check(): bool
    {
        return (string) config('webpush.vapid.public_key', '') !== '' && (string) config('webpush.vapid.private_key', '') !== '';
    }
}
