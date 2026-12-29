<?php

declare(strict_types=1);

namespace App\Domain\Sites;

use App\Domain\Members\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's website. The builder edits the draft; visitors see the live copy. Since Sprint 24a a
 * member publishes instantly; wording the claim checker flags blocks the publish with an explanation.
 * A site staff took offline (or a first site, when CNG turns that review on) goes to review instead.
 *
 * @property int $id
 * @property int $member_id
 * @property string $status
 * @property array<string, mixed> $draft
 * @property string|null $draft_photo
 * @property array<string, mixed>|null $live
 * @property string|null $live_photo
 * @property list<array{field: string, category: string, phrase: string}>|null $flags
 * @property bool $approved_once
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $blocked_at
 * @property list<array{field: string, category: string, phrase: string}>|null $blocked_flags
 * @property bool $held_by_staff
 * @property array<string, string>|null $approved_texts
 * @property array<string, string>|null $custom_texts
 * @property-read Member $member
 * @property-read User|null $reviewer
 */
final class MemberSite extends Model
{
    public const DRAFT = 'draft';

    public const IN_REVIEW = 'in_review';

    public const PUBLISHED = 'published';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const UNPUBLISHED = 'unpublished';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'draft' => 'array', 'live' => 'array', 'flags' => 'array', 'approved_once' => 'boolean', 'blocked_flags' => 'array', 'held_by_staff' => 'boolean', 'approved_texts' => 'array', 'custom_texts' => 'array', 'blocked_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isLive(): bool
    {
        return $this->live !== null && $this->status !== self::UNPUBLISHED;
    }

    /** True when the draft differs from what visitors see. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->live === null || $this->live != $this->draft || $this->live_photo !== $this->draft_photo;
    }
}
