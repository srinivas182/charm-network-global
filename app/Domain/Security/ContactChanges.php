<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Domain\Members\Member;
use App\Jobs\SyncShopifyCustomer;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\ContactChanged;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sprint 24d · Changing the email or mobile number on an account, each proven twice:
 *  - Email: the person proves it is them (SMS code to the current phone, or the password when the
 *    account has no phone), then clicks the link sent to the NEW address. The old address is told
 *    when the change is asked for and when it is done.
 *  - Phone: the password, then the code texted to the NEW number. The email address is told.
 * Nothing changes until the second proof. Every change is audited.
 */
final class ContactChanges
{
    public const EMAIL_HOURS = 24;

    public const PHONE_MINUTES = 15;

    public function __construct(private readonly TwoFactorService $twoFactor, private readonly AuditLogger $audit) {}

    /** Step 2 is the link in the email to the new address. The caller has checked the first proof. */
    public function requestEmail(User $user, string $email): void
    {
        $email = Str::lower(trim($email));

        if ($email === Str::lower($user->email)) {
            throw new InvalidArgumentException('That is already your email address.');
        }
        if (User::query()->where('email', $email)->exists()) {
            throw new InvalidArgumentException('That email address is already used by another account.');
        }

        $token = Str::random(48);

        DB::transaction(function () use ($user, $email, $token): void {
            ContactChange::query()->where(['user_id' => $user->id, 'kind' => ContactChange::EMAIL])->whereNull('completed_at')->delete();
            ContactChange::query()->create(['user_id' => $user->id, 'kind' => ContactChange::EMAIL, 'value' => $email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(self::EMAIL_HOURS)]);
            $this->audit->record('account.email_change_requested', $user, null, ['to' => self::mask($email)], $user);
        });

        Notification::route('mail', $email)->notify(new ConfirmNewEmail(route('email-change.confirm', $token), $user->name));
        $user->notify(new ContactChanged('email', self::mask($email), done: false));
    }

    /** The link in the email to the new address. Returns the user, or null if the link is not valid any more. */
    public function confirmEmail(string $token): ?User
    {
        return DB::transaction(function () use ($token): ?User {
            $change = ContactChange::query()->where('token_hash', hash('sha256', $token))->whereNull('completed_at')->where('expires_at', '>', now())->lockForUpdate()->first();

            if ($change === null || User::query()->where('email', $change->value)->whereKeyNot($change->user_id)->exists()) {
                return null;
            }

            $user = User::query()->findOrFail($change->user_id);
            $old = $user->email;
            $user->forceFill(['email' => $change->value, 'email_verified_at' => now()])->save();
            $change->forceFill(['completed_at' => now(), 'token_hash' => null])->save();
            $this->audit->record('account.email_changed', $user, null, ['from' => self::mask($old), 'to' => self::mask($change->value)], $user);
            Notification::route('mail', $old)->notify(new ContactChanged('email', self::mask($change->value), done: true));
            if (($memberId = Member::query()->where('user_id', $user->id)->value('id')) !== null) {
                SyncShopifyCustomer::dispatch((int) $memberId)->afterCommit(); // 25h: same email in the store
            }

            return $user;
        });
    }

    /** Step 2 is the code texted to the new number. The caller has checked the password. */
    public function requestPhone(User $user, string $phone): int
    {
        $e164 = PhoneNumber::normalise($phone) ?? throw new InvalidArgumentException('Enter a mobile number with its country code, e.g. +1 555 123 4567.');

        if ($e164 === $user->phone_e164) {
            throw new InvalidArgumentException('That is already your mobile number.');
        }
        if (User::query()->where('phone_e164', $e164)->exists()) {
            throw new InvalidArgumentException('This phone number is already linked to another account.');
        }

        ContactChange::query()->where(['user_id' => $user->id, 'kind' => ContactChange::PHONE])->whereNull('completed_at')->delete();
        ContactChange::query()->create(['user_id' => $user->id, 'kind' => ContactChange::PHONE, 'value' => $e164, 'expires_at' => now()->addMinutes(self::PHONE_MINUTES)]);

        return $this->twoFactor->send($e164);
    }

    public function confirmPhone(User $user, string $code): void
    {
        $change = ContactChange::query()->where(['user_id' => $user->id, 'kind' => ContactChange::PHONE])->whereNull('completed_at')->where('expires_at', '>', now())->latest('id')->first()
            ?? throw new InvalidArgumentException('Enter your new number first. Codes expire after 15 minutes.');

        if ($this->twoFactor->isLocked($change->value)) {
            throw new InvalidArgumentException('Too many wrong codes. Please wait 15 minutes and try again.');
        }
        if (! $this->twoFactor->verify($change->value, $code)) {
            throw new InvalidArgumentException('That code is not right. Check the latest text message on your new phone.');
        }

        $old = $user->phone_e164;
        DB::transaction(function () use ($user, $change, $old): void {
            $user->forceFill(['phone_e164' => $change->value, 'phone_verified_at' => now()])->save();
            $change->forceFill(['completed_at' => now()])->save();
            $this->audit->record('account.phone_changed', $user, null, ['from' => $old === null ? null : self::maskPhone($old), 'to' => self::maskPhone($change->value)], $user);
        });
        $user->notify(new ContactChanged('phone', self::maskPhone($change->value), done: true));
    }

    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'•••@'.$domain;
    }

    public static function maskPhone(string $e164): string
    {
        return '•••'.substr($e164, -4);
    }
}
