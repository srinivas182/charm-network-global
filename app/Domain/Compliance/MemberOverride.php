<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Members\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Super Admin exception for one member (A9), always with a reason and, where it makes
 * sense, an expiry. Revoking keeps the row.
 *
 * @property int $id
 * @property int $member_id
 * @property string $type
 * @property array<string, mixed> $details
 * @property string $reason
 * @property CarbonImmutable|null $expires_at
 * @property int $created_by
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property-read Member $member
 * @property-read User $author
 */
final class MemberOverride extends Model
{
    public const EXTEND_RESTART = 'extend_restart';

    public const KEEP_POSITION = 'keep_position';

    public const WAIVE_INSTALMENT = 'waive_instalment';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
