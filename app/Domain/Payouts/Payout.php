<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $payout_batch_id
 * @property int $member_id
 * @property int $payout_account_id
 * @property int $amount_cents
 * @property string $status
 * @property string|null $provider_ref
 * @property string|null $failure
 * @property int $attempts
 * @property CarbonImmutable|null $created_at
 * @property-read Member $member
 * @property-read PayoutAccount $account
 * @property-read PayoutBatch $batch
 */
final class Payout extends Model
{
    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::PENDING, 'attempts' => 0];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'attempts' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<PayoutAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PayoutAccount::class, 'payout_account_id');
    }

    /** @return BelongsTo<PayoutBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(PayoutBatch::class, 'payout_batch_id');
    }
}
