<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Domain\Security\LogSmsVerifier;
use App\Domain\Security\PhoneNumber;
use App\Domain\Security\SmsDeliveryFailed;
use App\Domain\Security\TwoFactorService;
use App\Http\Auth\SignInFlow;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Second step of sign-in: SMS code, recovery code, or first-time phone setup. */
final class TwoFactorController
{
    public function __construct(
        private readonly SignInFlow $flow,
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $this->flow->pendingUser($request);

        if ($user === null || ! $user->hasVerifiedPhone()) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge', [
            'maskedPhone' => PhoneNumber::mask((string) $user->phone_e164),
            'resendIn' => TwoFactorService::RESEND_SECONDS,
            'devCode' => LogSmsVerifier::localHint((string) $user->phone_e164),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->flow->pendingUser($request) ?? throw ValidationException::withMessages(['code' => 'Your sign-in expired. Please start again.']);
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:12'],
            'recovery_code' => ['nullable', 'string', 'max:12'],
            'trust_device' => ['boolean'],
        ]);

        // Whichever box the page sent: an SMS code wins if both are filled.
        if (empty($data['code']) && ! empty($data['recovery_code'])) {
            if (! $user->useRecoveryCode($data['recovery_code'])) {
                throw ValidationException::withMessages(['recovery_code' => $user->two_factor_recovery_codes === null || $user->two_factor_recovery_codes === []
                    ? 'This account has no recovery codes yet. Use the SMS code, then create recovery codes under Security & privacy.'
                    : 'That recovery code is not valid or was already used.']);
            }

            $this->audit->record('security.recovery_code_used', $user, actor: $user);
        } elseif ($this->twoFactor->isLocked((string) $user->phone_e164)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Please wait 15 minutes and try again.']);
        } elseif (! $this->twoFactor->verify((string) $user->phone_e164, (string) ($data['code'] ?? ''))) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the latest text message and try again.']);
        }

        return $this->flow->complete($request, $user, $this->flow->pendingRemember($request), (bool) ($data['trust_device'] ?? false));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->flow->pendingUser($request) ?? throw ValidationException::withMessages(['code' => 'Your sign-in expired. Please start again.']);

        return $this->sendTo((string) $user->phone_e164);
    }

    /** First sign-in without a verified phone (e.g. a newly invited staff member). */
    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $this->flow->pendingUser($request);

        if ($user === null) {
            return redirect()->route('login');
        }

        $phone = $request->session()->get('two-factor.setup-phone');

        return Inertia::render('auth/two-factor-setup', [
            'codeSentTo' => is_string($phone) ? PhoneNumber::mask($phone) : null,
            'devCode' => is_string($phone) ? LogSmsVerifier::localHint($phone) : null,
        ]);
    }

    public function setupSend(Request $request): RedirectResponse
    {
        $user = $this->flow->pendingUser($request) ?? throw ValidationException::withMessages(['phone' => 'Your sign-in expired. Please start again.']);
        $phone = PhoneNumber::normalise((string) $request->validate(['phone' => ['required', 'string', 'max:25']])['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Enter a mobile number with its country code, e.g. +1 555 123 4567.']);
        }

        if (User::query()->where('phone_e164', $phone)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'This phone number is already linked to another account.']);
        }

        $request->session()->put('two-factor.setup-phone', $phone);

        return $this->sendTo($phone, 'phone');
    }

    public function setupVerify(Request $request): RedirectResponse
    {
        $user = $this->flow->pendingUser($request) ?? throw ValidationException::withMessages(['code' => 'Your sign-in expired. Please start again.']);
        $phone = $request->session()->get('two-factor.setup-phone');
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:12']])['code'];

        if (! is_string($phone) || ! $this->twoFactor->verify($phone, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the latest text message and try again.']);
        }

        $codes = TwoFactorService::newRecoveryCodes();
        $user->forceFill(['phone_e164' => $phone, 'phone_verified_at' => now(), 'two_factor_recovery_codes' => $codes['hashed']])->save();
        $this->audit->record('security.phone_verified', $user, actor: $user);
        $request->session()->forget('two-factor.setup-phone');

        $response = $this->flow->complete($request, $user, $this->flow->pendingRemember($request), trustDevice: false);
        $request->session()->flash('recovery_codes', $codes['plain']);

        return redirect()->route('two-factor.recovery-codes')->with('intended', $response->getTargetUrl());
    }

    public function recoveryCodes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');

        if (! is_array($codes)) {
            return redirect()->route('dashboard');
        }

        $intended = $request->session()->get('intended');

        return Inertia::render('auth/recovery-codes', [
            'codes' => $codes,
            'continueTo' => is_string($intended) ? $intended : route('dashboard'),
        ]);
    }

    private function sendTo(string $phone, string $errorKey = 'code'): RedirectResponse
    {
        try {
            $wait = $this->twoFactor->send($phone);
        } catch (SmsDeliveryFailed $e) {
            throw ValidationException::withMessages([$errorKey => $e->getMessage()]);
        }

        return back()->with('status', $wait === 0 ? 'code-sent' : "wait:{$wait}");
    }
}
