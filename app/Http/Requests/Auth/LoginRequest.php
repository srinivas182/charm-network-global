<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // An email address, or a member ID (test observation: members know their ID).
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Check the email (or member ID) and password WITHOUT signing in: the session only starts
     * after the SMS code (SignInFlow). Disabled accounts get the same generic
     * message as wrong credentials, so the form never reveals which accounts exist.
     *
     * @throws ValidationException
     */
    public function validateCredentials(): User
    {
        $this->ensureIsNotRateLimited();

        $login = trim($this->string('email')->toString());
        $user = ctype_digit($login) && strlen($login) <= 10
            ? User::query()->whereHas('member', fn ($q) => $q->whereKey((int) $login))->first()
            : User::query()->where('email', Str::lower($login))->first();
        // Check a password even when the email is unknown, so response times don't reveal which accounts exist.
        $passwordOk = Hash::check($this->string('password')->toString(), $user->password ?? self::dummyHash());

        if ($user === null || $user->isDisabled() || ! $passwordOk) {
            RateLimiter::hit($this->throttleKey());
            RateLimiter::hit($this->accountKey(), 15 * 60);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        RateLimiter::clear($this->accountKey());

        return $user;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        // 5 tries per email and address, and 10 per email from anywhere in 15 minutes.
        $key = RateLimiter::tooManyAttempts($this->throttleKey(), 5) ? $this->throttleKey()
            : (RateLimiter::tooManyAttempts($this->accountKey(), 10) ? $this->accountKey() : null);

        if ($key === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    /** One account, from any address: stops spreading guesses over many IPs. */
    public function accountKey(): string
    {
        return 'login-account|'.hash('sha256', Str::lower($this->string('email')->toString()));
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('not-a-real-password');
    }
}
