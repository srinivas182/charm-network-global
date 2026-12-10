<?php

declare(strict_types=1);

namespace App\Domain\Comms;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An online or in-person event, hosted by CNG or by a leader for their team.
 *
 * @property int $id
 * @property int|null $host_member_id
 * @property int|null $host_user_id
 * @property string $title
 * @property string $description
 * @property string $language
 * @property string $kind
 * @property string|null $meeting_url
 * @property string|null $address
 * @property CarbonImmutable $starts_at
 * @property int $minutes
 * @property int|null $capacity
 * @property string $status
 * @property list<array{field: string, category: string, phrase: string}>|null $flags
 * @property string $checkin_code
 * @property string|null $replay_url
 * @property string|null $review_note
 * @property-read Member|null $host
 */
final class Event extends Model
{
    public const PENDING = 'pending_review';

    public const PUBLISHED = 'published';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $hidden = ['meeting_url', 'checkin_code'];

    protected function casts(): array
    {
        return ['meeting_url' => 'encrypted', 'flags' => 'array', 'starts_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'host_member_id');
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->starts_at->addMinutes($this->minutes);
    }
}
