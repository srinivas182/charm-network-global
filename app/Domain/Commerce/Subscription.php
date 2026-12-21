<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's monthly Books auto-ship (Option 1).
 *
 * @property array<string, string> $ship_to
 * @property int $id
 * @property int $member_id
 * @property string $status
 * @property CarbonImmutable $next_charge_on
 * @property int $failed_attempts
 * @property CarbonImmutable|null $next_retry_on
 * @property CarbonImmutable|null $skip_until
 * @property int|null $payment_method_id
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $terms_accepted_at
 * @property string|null $terms_version
 * @property CarbonImmutable|null $confirmed_at
 * @property-read Member $member
 * @property-read PaymentMethod|null $paymentMethod
 */
final class Subscription extends Model
{
    public const ACTIVE = 'active';

    public const PAST_DUE = 'past_due';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::ACTIVE, 'failed_attempts' => 0];

    protected function casts(): array
    {
        return [
            'ship_to' => 'array',
            'next_charge_on' => BusinessDateCast::class,
            'next_retry_on' => BusinessDateCast::class,
            'skip_until' => BusinessDateCast::class,
            'reminded_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'terms_accepted_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'failed_attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** Auto-ship counts for clothing eligibility while active or within its retries. */
    public function isOn(): bool
    {
        return in_array($this->status, [self::ACTIVE, self::PAST_DUE], true);
    }

    public function shipTo(): Address
    {
        return Address::fromArray($this->ship_to);
    }
}
