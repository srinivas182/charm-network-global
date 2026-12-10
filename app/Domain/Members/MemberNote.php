<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff note on a member (Member 360). Notes are never shown to the member.
 *
 * @property int $id
 * @property int $member_id
 * @property int|null $author_id
 * @property string $body
 * @property bool $pinned
 * @property CarbonImmutable $created_at
 * @property-read User|null $author
 * @property-read Member $member
 */
final class MemberNote extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pinned' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
