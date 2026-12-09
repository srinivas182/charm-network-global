<?php

declare(strict_types=1);

namespace App\Http\Auth;

use App\Domain\Security\SmsDeliveryFailed;
use App\Domain\Security\TwoFactorService;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A fresh SMS code to confirm a sensitive action: going live with payment keys, changing
 * plan rules or the time zone, cancelling auto-ship.
 */
final class StepUpCode
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /** @return array{sent: bool, retryIn: int} */
    public function send(User $user): array
    {
        $this->assertPhone($user);

        try {
            $wait = $this->twoFactor->send((string) $user->phone_e164);
        } catch (SmsDeliveryFailed $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return ['sent' => $wait === 0, 'retryIn' => $wait];
    }

    public function verify(User $user, ?string $code): void
    {
        $this->assertPhone($user);

        if ($this->twoFactor->isLocked((string) $user->phone_e164)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Please wait 15 minutes and try again.']);
        }

        if ($code === null || $code === '' || ! $this->twoFactor->verify((string) $user->phone_e164, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the latest text message.']);
        }
    }

    private function assertPhone(User $user): void
    {
        if (! $user->hasVerifiedPhone()) {
            throw ValidationException::withMessages(['code' => 'Your account has no verified mobile number.']);
        }
    }
}
