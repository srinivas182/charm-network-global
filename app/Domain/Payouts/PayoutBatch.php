<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $provider
 * @property string $status
 * @property int $count
 * @property int $total_cents
 * @property string|null $funding_reference
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $created_at
 * @property bool $automatic
 * @property-read Collection<int, Payout> $payouts
 */
final class PayoutBatch extends Model
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::DRAFT, 'count' => 0, 'total_cents' => 0];

    protected function casts(): array
    {
        return ['approved_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'total_cents' => 'integer', 'count' => 'integer', 'automatic' => 'boolean'];
    }

    /** @return HasMany<Payout, $this> */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }
}
