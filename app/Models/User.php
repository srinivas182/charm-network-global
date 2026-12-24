<?php

namespace App\Models;

use App\Domain\Admin\Capability;
use App\Domain\Admin\StaffRole;
use App\Domain\Members\Member;
use App\Support\Locale\Locales;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * A person who can sign in: a member, a staff user, or both (William is member 3333 and Owner).
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $avatar_path
 * @property string|null $phone_e164
 * @property CarbonImmutable|null $phone_verified_at
 * @property CarbonImmutable|null $email_verified_at
 * @property list<string>|null $two_factor_recovery_codes
 * @property int|null $staff_role_id
 * @property CarbonImmutable|null $disabled_at
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable|null $anonymized_at
 * @property-read StaffRole|null $staffRole
 * @property-read Member|null $member
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /** Defaults so new, unsaved and factory-made users always have these attributes. */
    protected $attributes = [
        'phone_e164' => null,
        'phone_verified_at' => null,
        'two_factor_recovery_codes' => null,
        'staff_role_id' => null,
        'disabled_at' => null,
        'last_login_at' => null,
    ];

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'phone_e164',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'disabled_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    /** @return BelongsTo<StaffRole, $this> */
    public function staffRole(): BelongsTo
    {
        return $this->belongsTo(StaffRole::class);
    }

    /** @return HasOne<Member, $this> */
    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function isStaff(): bool
    {
        return ! $this->isDisabled() && $this->staffRole !== null;
    }

    public function hasCapability(Capability $capability): bool
    {
        return $this->isStaff() && $this->staffRole?->allows($capability) === true;
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_e164 !== null && $this->phone_verified_at !== null;
    }

    /** Use one recovery code; returns false when it does not match an unused code. */
    public function useRecoveryCode(string $code): bool
    {
        $hash = hash('sha256', strtoupper(trim($code)));
        $codes = $this->two_factor_recovery_codes ?? [];

        if (! in_array($hash, $codes, true)) {
            return false;
        }

        $this->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();

        return true;
    }

    /** Language for screens, emails, alerts and statements (en or es). */
    public function preferredLocale(): string
    {
        return Locales::normalise((string) ($this->getAttributes()['locale'] ?? 'en')); // new, unsaved users default to English
    }

    /** The stored profile picture path; null when none, or when this model was built without the column. */
    public function avatarPath(): ?string
    {
        $path = $this->getAttributes()['avatar_path'] ?? null;

        return is_string($path) ? $path : null;
    }
}
