<?php

declare(strict_types=1);

namespace App\Domain\Enrollment;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A join in progress (D1). Saved after every step so the visitor can resume
 * from the emailed link. Holds a password HASH only; expires after 7 days.
 *
 * @property string $id
 * @property string $resume_token_hash
 * @property int $sponsor_id
 * @property string $step
 * @property string $name
 * @property string $email
 * @property string $password_hash
 * @property string|null $username
 * @property string|null $country
 * @property bool $country_terms
 * @property string|null $phone_e164
 * @property CarbonImmutable|null $phone_verified_at
 * @property int|null $member_id
 * @property string|null $annual_plan
 * @property bool $sms_consent
 * @property bool $marketing_sms
 * @property bool $marketing_email
 * @property CarbonImmutable|null $agreements_accepted_at
 * @property CarbonImmutable $expires_at
 * @property-read Member $sponsor
 */
final class EnrollmentDraft extends Model
{
    use HasUuids;

    public const STEP_PHONE = 'phone';

    public const STEP_PLAN = 'plan';

    public const STEP_BOOKS = 'books';

    public const STEP_DONE = 'done';

    protected $table = 'enrollment_drafts';

    protected $guarded = [];

    protected $hidden = ['password_hash', 'resume_token_hash'];

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'agreements_accepted_at' => 'immutable_datetime',
            'sms_consent' => 'boolean',
            'marketing_sms' => 'boolean',
            'marketing_email' => 'boolean',
            'country_terms' => 'boolean',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'sponsor_id');
    }

    public function isUsable(): bool
    {
        return $this->step !== self::STEP_DONE && $this->expires_at->isFuture();
    }
}
