<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A D14 support request. Kept on the platform and mirrored to Zendesk when it is set up.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $member_id
 * @property string $category
 * @property string $subject
 * @property string $body
 * @property string|null $order_reference
 * @property string $status
 * @property int|null $zendesk_id
 * @property string|null $sync_error
 * @property Carbon|null $synced_at
 * @property Carbon|null $last_reply_at
 * @property bool $waiting_on_staff
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Collection<int, SupportTicketReply> $replies
 */
final class SupportTicket extends Model
{
    public const CATEGORIES = [
        'orders' => 'Books orders and shipping',
        'commissions' => 'Commissions',
        'payouts' => 'Payouts and tax forms',
        'account' => 'My account and sign-in',
        'other' => 'Something else',
    ];

    /** Statuses staff can set on A27: still open, waiting for the member, or solved. */
    public const STAFF_STATUSES = ['open', 'pending', 'solved'];

    /** Ticket statuses still waiting on someone. */
    public const OPEN = ['received', 'new', 'open', 'pending', 'hold'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime', 'last_reply_at' => 'datetime', 'waiting_on_staff' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SupportTicketReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(SupportTicketReply::class)->orderBy('id');
    }

    public function reference(): string
    {
        return 'CNG-T'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
