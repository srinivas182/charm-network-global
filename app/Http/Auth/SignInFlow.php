<?php

declare(strict_types=1);

namespace App\Http\Auth;

use App\Domain\Security\SmsDeliveryFailed;
use App\Domain\Security\TwoFactorService;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;

/**
 * Two-step sign-in (A0 / D2): password first, then an SMS code. The session
 * only becomes authenticated after the second step. A browser trusted in the
 * last 30 days skips the code; a user without a verified phone must add one.
 */
final class SignInFlow
{
    private const PENDING = 'login.pending';

    private const PENDING_MINUTES = 10;

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly DeviceRecognizer $devices,
        private readonly AuditLogger $audit,
    ) {}

    public function begin(Request $request, User $user, bool $remember): RedirectResponse
    {
        if ($user->hasVerifiedPhone() && $this->devices->isTrusted($user, $request)) {
            return $this->complete($request, $user, $remember, trustDevice: false);
        }

        $request->session()->put(self::PENDING, [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);

        if (! $user->hasVerifiedPhone()) {
            return redirect()->route('two-factor.setup');
        }

        try {
            $wait = $this->twoFactor->send((string) $user->phone_e164);
        } catch (SmsDeliveryFailed $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        // A code was sent less than a minute ago: the latest text is still valid.
        return redirect()->route('two-factor.challenge')->with('status', $wait === 0 ? 'code-sent' : "wait:{$wait}");
    }

    public function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->whereKey((int) ($pending['user_id'] ?? 0))->first();

        return $user !== null && ! $user->isDisabled() ? $user : null;
    }

    public function pendingRemember(Request $request): bool
    {
        $pending = $request->session()->get(self::PENDING);

        return is_array($pending) && ($pending['remember'] ?? false) === true;
    }

    public const SIGNED_OUT_COOKIE = 'cng_signed_out';

    public function complete(Request $request, User $user, bool $remember, bool $trustDevice): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->forget(self::PENDING);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $newDevice = $this->devices->signedIn($user, $request, $trustDevice);
        $this->audit->record('security.signed_in', $user, meta: ['new_device' => $newDevice, 'trusted' => $trustDevice], actor: $user);

        $home = $user->member()->exists() ? route('dashboard', absolute: false) : route('admin.overview', absolute: false);

        // Signed out on purpose on this browser: start on the home page (test observation). A link opened
        // while signed out (for example from an email) still lands where it points.
        if ($request->cookies->has(self::SIGNED_OUT_COOKIE)) {
            $request->session()->forget('url.intended');
            Cookie::queue(Cookie::forget(self::SIGNED_OUT_COOKIE));

            return redirect($home);
        }

        return redirect()->intended($home);
    }
}
