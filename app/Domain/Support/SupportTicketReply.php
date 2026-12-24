<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message in a support conversation, from staff (A27) or from the member (D14).
 *
 * @property int $id
 * @property int $support_ticket_id
 * @property int $user_id
 * @property bool $from_staff
 * @property string $body
 * @property Carbon|null $created_at
 * @property-read User $user
 */
final class SupportTicketReply extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_staff' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
