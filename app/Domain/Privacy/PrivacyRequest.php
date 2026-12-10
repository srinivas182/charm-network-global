<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A data request under the CCPA or UK GDPR.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $member_id
 * @property string $reference
 * @property string $type
 * @property string $status
 * @property string $jurisdiction
 * @property string $verified_by
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable|null $extended_to
 * @property string|null $extension_reason
 * @property string|null $file_path
 * @property Carbon|null $file_expires_at
 * @property string|null $response
 * @property int|null $handled_by
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read User|null $handler
 */
final class PrivacyRequest extends Model
{
    public const EXPORT = 'export';

    public const DELETE = 'delete';

    public const RECEIVED = 'received';

    public const COMPLETED = 'completed';

    public const DENIED = 'denied';

    public const CCPA = 'ccpa';

    public const UK_GDPR = 'uk_gdpr';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'extended_to' => 'immutable_date',
            'file_expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function deadline(): CarbonImmutable
    {
        return $this->extended_to ?? $this->due_on;
    }

    public function downloadable(): bool
    {
        return $this->type === self::EXPORT && $this->status === self::COMPLETED && $this->file_path !== null
            && $this->file_expires_at !== null && $this->file_expires_at->isFuture();
    }
}
