<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Members\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $member_id
 * @property string $gateway
 * @property string|null $provider_ref
 * @property int $amount_cents
 * @property int $fee_cents
 * @property string $status
 * @property string|null $reason
 * @property CarbonImmutable|null $created_at
 * @property-read Order $order
 * @property-read Member|null $member
 */
final class Chargeback extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'fee_cents' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
