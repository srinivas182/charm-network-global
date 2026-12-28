<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One annual-fee payment: the join fee or lump sum (paid at join), or an installment.
 * Fees never generate commissions.
 *
 * @property int $id
 * @property int $member_id
 * @property string $kind
 * @property int $sequence
 * @property CarbonImmutable $due_on
 * @property int $amount_cents
 * @property string $status
 * @property string|null $paid_via
 * @property int|null $order_id
 * @property int $failed_attempts
 * @property CarbonImmutable|null $paid_at
 * @property-read Member $member
 */
final class FeeSchedule extends Model
{
    public const DUE = 'due';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const WAIVED = 'waived';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::DUE, 'failed_attempts' => 0];

    protected function casts(): array
    {
        return ['due_on' => BusinessDateCast::class, 'paid_at' => 'immutable_datetime', 'amount_cents' => 'integer', 'failed_attempts' => 'integer'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
