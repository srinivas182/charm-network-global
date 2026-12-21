<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Security\ContactChanges;
use App\Http\Auth\StepUpCode;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Sprint 24d · Change email or mobile number, each proven twice (see ContactChanges). */
final class ContactController
{
    public function __construct(private readonly ContactChanges $changes) {}

    public function requestEmail(Request $request, StepUpCode $stepUp): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'code' => [$user->hasVerifiedPhone() ? 'required' : 'nullable', 'string', 'max:12'],
            'password' => [$user->hasVerifiedPhone() ? 'nullable' : 'required', 'current_password'],
        ]);

        if ($user->hasVerifiedPhone()) {
            $stepUp->verify($user, (string) $data['code']);
        }

        try {
            $this->changes->requestEmail($user, (string) $data['email']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        return back()->with('status', __('Check :email and open the link we sent. Your email changes only then.', ['email' => $data['email']]));
    }

    /** The link in the email to the new address; works whether or not the person is signed in. */
    public function confirmEmail(Request $request, string $token): RedirectResponse
    {
        $user = $this->changes->confirmEmail($token);

        if ($user === null) {
            return redirect()->route($request->user() === null ? 'login' : 'profile.edit')->with('status', __('That link has expired or was already used. Ask for a new one in Profile settings.'));
        }

        return redirect()->route($request->user() === null ? 'login' : 'profile.edit')->with('status', __('Your email address is now :email.', ['email' => $user->email]));
    }

    public function requestPhone(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['phone' => ['required', 'string', 'max:25'], 'password' => ['required', 'current_password']]);

        try {
            $wait = $this->changes->requestPhone($user, (string) $data['phone']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }

        return back()->with('status', $wait === 0 ? 'phone-code-sent' : "wait:{$wait}");
    }

    public function confirmPhone(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:12']])['code'];

        try {
            $this->changes->confirmPhone($user, $code);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['phone_code' => $e->getMessage()]);
        }

        return back()->with('status', __('Your mobile number is changed. Sign-in codes now go to the new number.'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
