<?php

declare(strict_types=1);

namespace App\Http\Auth;

use App\Domain\Security\KnownDevice;
use App\Models\User;
use App\Notifications\NewDeviceSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Recognises browsers a user has signed in from before:
 * - a new browser triggers a security email (not on a user's very first sign-in);
 * - "Trust this device for 30 days" skips the SMS code on that browser.
 * Only hashes of the cookie values are stored.
 */
final class DeviceRecognizer
{
    public const DEVICE_COOKIE = 'cng_device';

    public const TRUST_DAYS = 30;

    public function isTrusted(User $user, Request $request): bool
    {
        $device = $request->cookie(self::DEVICE_COOKIE);
        $token = $request->cookie($this->trustCookie($user));

        if (! is_string($device) || ! is_string($token)) {
            return false;
        }

        return KnownDevice::query()
            ->where('user_id', $user->id)
            ->where('device_hash', hash('sha256', $device))
            ->where('trust_token_hash', hash('sha256', $token))
            ->where('trusted_until', '>', now())
            ->exists();
    }

    /** Record a completed sign-in; returns true when the browser was new for this user. */
    public function signedIn(User $user, Request $request, bool $trust): bool
    {
        $device = $request->cookie(self::DEVICE_COOKIE);

        if (! is_string($device) || strlen($device) < 32) {
            $device = Str::random(48);
            Cookie::queue(Cookie::make(self::DEVICE_COOKIE, $device, 60 * 24 * 365 * 5, httpOnly: true, sameSite: 'lax'));
        }

        $hash = hash('sha256', $device);
        $existing = KnownDevice::query()->where('user_id', $user->id)->where('device_hash', $hash)->first();
        $isNew = $existing === null;
        $hadOtherDevices = $isNew && KnownDevice::query()->where('user_id', $user->id)->exists();

        $record = $existing ?? new KnownDevice(['user_id' => $user->id, 'device_hash' => $hash]);
        $record->fill([
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'last_seen_at' => now(),
        ]);

        if ($trust) {
            $token = Str::random(48);
            $record->fill(['trust_token_hash' => hash('sha256', $token), 'trusted_until' => now()->addDays(self::TRUST_DAYS)]);
            Cookie::queue(Cookie::make($this->trustCookie($user), $token, 60 * 24 * self::TRUST_DAYS, httpOnly: true, sameSite: 'lax'));
        }

        $record->save();

        if ($hadOtherDevices) {
            $user->notify(new NewDeviceSignIn((string) $request->ip(), (string) $request->userAgent()));
        }

        return $isNew;
    }

    /** Forget every trusted browser, e.g. after a password reset. */
    public function revokeTrust(User $user): void
    {
        KnownDevice::query()->where('user_id', $user->id)->update(['trust_token_hash' => null, 'trusted_until' => null]);
    }

    private function trustCookie(User $user): string
    {
        return 'cng_trust_'.$user->id;
    }
}
