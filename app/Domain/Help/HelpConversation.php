<?php

declare(strict_types=1);

namespace App\Domain\Help;

use App\Domain\Members\Member;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $member_id
 * @property string $locale
 * @property int|null $support_ticket_id
 * @property-read Member $member
 */
final class HelpConversation extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return HasMany<HelpMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(HelpMessage::class);
    }
}
