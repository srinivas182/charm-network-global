<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Alerts\WebPushReady;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Turns phone notifications on or off for this device (the browser's push subscription). */
final class PushSubscriptionController
{
    use CurrentMember;

    /** Browser push services only: never let a subscription point the platform at an arbitrary host. */
    private const PUSH_HOSTS = [
        'fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com',
        'wns2-*.notify.windows.com', '*.notify.windows.com', '*.push.apple.com',
    ];

    public function store(Request $request): JsonResponse
    {
        abort_unless(WebPushReady::check(), 404);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);
        $endpoint = (string) $data['endpoint'];

        if (! self::isPushService($endpoint)) {
            throw ValidationException::withMessages(['endpoint' => 'This browser\'s notification service is not supported.']);
        }

        $this->user($request)->updatePushSubscription($endpoint, (string) $data['keys']['p256dh'], (string) $data['keys']['auth'], (string) ($data['contentEncoding'] ?? 'aes128gcm'));

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        $this->user($request)->deletePushSubscription((string) $data['endpoint']);

        return response()->json(['ok' => true]);
    }

    public static function isPushService(string $endpoint): bool
    {
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));

        foreach (self::PUSH_HOSTS as $pattern) {
            if (fnmatch($pattern, $host)) {
                return true;
            }
        }

        return false;
    }
}
