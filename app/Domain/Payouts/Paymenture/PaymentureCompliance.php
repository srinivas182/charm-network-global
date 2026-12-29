<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Paymenture;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sprint 29c · A member's identity check and tax-form confirmation with Paymenture.
 * Only statuses and dates are kept here; documents and tax numbers stay with Paymenture.
 *
 * @property int $id
 * @property int $member_id
 * @property string $kyc_status
 * @property CarbonImmutable|null $kyc_started_at
 * @property CarbonImmutable|null $kyc_checked_at
 * @property CarbonImmutable|null $kyc_verified_at
 * @property CarbonImmutable|null $w9_confirmed_at
 * @property string|null $w9_confirmed_name
 * @property string|null $w9_confirmed_ip
 * @property-read Member $member
 */
final class PaymentureCompliance extends Model
{
    public const NOT_STARTED = 'not_started';

    public const PENDING = 'pending';

    public const VERIFIED = 'verified';

    /** Statuses Paymenture reports; anything else is stored as pending. */
    public const STATUSES = ['not_started', 'pending', 'verified', 'rejected', 'cancelled', 'expired', 'blacklisted'];

    /** The member can start a new check from these. */
    public const CAN_RETRY = ['not_started', 'rejected', 'cancelled', 'expired'];

    protected $table = 'paymenture_compliance';

    protected $guarded = ['id'];

    protected $attributes = ['kyc_status' => self::NOT_STARTED];

    protected function casts(): array
    {
        return [
            'kyc_started_at' => 'immutable_datetime',
            'kyc_checked_at' => 'immutable_datetime',
            'kyc_verified_at' => 'immutable_datetime',
            'w9_confirmed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public static function for(Member $member): self
    {
        return self::query()->firstOrCreate(['member_id' => $member->id]);
    }
}
