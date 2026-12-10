<?php

declare(strict_types=1);

namespace App\Domain\Comms;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message to many members: from a leader to their team, or from CNG.
 *
 * @property int $id
 * @property int|null $sender_member_id
 * @property int|null $sender_user_id
 * @property string $scope
 * @property string $segment
 * @property array<string, string> $subject
 * @property array<string, string> $body
 * @property string $status
 * @property list<array{field: string, category: string, phrase: string}>|null $flags
 * @property CarbonImmutable|null $send_at
 * @property CarbonImmutable|null $sent_at
 * @property int $recipients
 * @property string|null $review_note
 * @property CarbonImmutable $created_at
 * @property-read Member|null $sender
 */
final class Broadcast extends Model
{
    public const PENDING = 'pending_review';

    public const SCHEDULED = 'scheduled';

    public const SENT = 'sent';

    public const REJECTED = 'rejected';

    public const REMOVED = 'removed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['subject' => 'array', 'body' => 'array', 'flags' => 'array', 'send_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'sender_member_id');
    }

    /**
     * Text in the reader's language, else English, else whatever was written.
     *
     * @param  array<string, string>  $texts
     */
    public static function pick(array $texts, string $locale): string
    {
        foreach ([$locale, 'en', 'es'] as $l) {
            if (($texts[$l] ?? '') !== '') {
                return $texts[$l];
            }
        }

        return '';
    }
}
