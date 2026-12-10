<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property Carbon|null $created_at
 * @property-read User $user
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

    /** Ticket statuses still waiting on someone. */
    public const OPEN = ['received', 'new', 'open', 'pending', 'hold'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): string
    {
        return 'CNG-T'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
