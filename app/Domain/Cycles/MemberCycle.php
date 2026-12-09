<?php

declare(strict_types=1);

namespace App\Domain\Cycles;

use App\Domain\Members\Member;
use App\Support\Clock\BusinessDateCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One 30-day cycle of a member. starts_on is inclusive, ends_on exclusive (the next
 * cycle starts that day), both as business dates in the platform time zone.
 *
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property int $id
 * @property int $member_id
 * @property int $number
 * @property int|null $books_order_id
 * @property int $clothing_cents
 * @property int|null $cp_rank
 * @property CarbonImmutable|null $closed_at
 * @property-read Member $member
 */
final class MemberCycle extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['clothing_cents' => 0];

    protected function casts(): array
    {
        return [
            'starts_on' => BusinessDateCast::class,
            'ends_on' => BusinessDateCast::class,
            'closed_at' => 'immutable_datetime',
            'clothing_cents' => 'integer',
            'cp_rank' => 'integer',
            'number' => 'integer',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function hasBooks(): bool
    {
        return $this->books_order_id !== null;
    }

    /** Day number within the cycle (1–30) on a business date. */
    public function dayOn(CarbonImmutable $date): int
    {
        return (int) $this->starts_on->diffInDays($date->startOfDay()) + 1;
    }
}
