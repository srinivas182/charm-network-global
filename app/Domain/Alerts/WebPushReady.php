<?php

declare(strict_types=1);

namespace App\Domain\Alerts;

/** Phone notifications need VAPID keys (Sprint 11). Until then, the push choice is stored but not sent. */
final class WebPushReady
{
    public static function check(): bool
    {
        return (string) config('webpush.vapid.public_key', '') !== '' && class_exists('NotificationChannels\\WebPush\\WebPushChannel');
    }
}
