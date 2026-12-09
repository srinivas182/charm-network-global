<?php

declare(strict_types=1);

namespace App\Domain\Members;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A distributor. The primary key IS the member ID people see (root 3333).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $sponsor_id
 * @property string|null $username
 * @property string $status
 * @property string|null $annual_plan
 * @property CarbonImmutable $joined_at
 * @property CarbonImmutable|null $activated_at
 * @property-read User $user
 * @property-read Member|null $sponsor
 */
final class Member extends Model
{
    /** Joined, first paid Books purchase not yet made (payment arrives in Week 2). */
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DORMANT = 'dormant';

    public const STATUS_FORFEITED = 'forfeited';

    public const STATUS_CANCELLED = 'cancelled';

    public const PLAN_LUMP_SUM = 'lump_sum';

    public const PLAN_INSTALMENTS = 'instalments';

    protected $table = 'members';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'joined_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sponsor_id');
    }

    /** @return HasMany<Member, $this> */
    public function directs(): HasMany
    {
        return $this->hasMany(self::class, 'sponsor_id');
    }

    public function isRoot(): bool
    {
        return $this->sponsor_id === null;
    }

    /** Can this member's link still place new members under them? */
    public function canSponsor(): bool
    {
        return ! in_array($this->status, [self::STATUS_FORFEITED, self::STATUS_CANCELLED], true);
    }

    /** The personal link path: friendly name when chosen, otherwise the ID. */
    public function linkSlug(): string
    {
        return $this->username ?? (string) $this->id;
    }
}
