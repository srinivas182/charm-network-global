<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property string $status
 * @property string|null $lulu_job_id
 * @property string|null $tracking_url
 * @property string|null $problem
 * @property int $attempts
 * @property-read Order $order
 */
final class Fulfilment extends Model
{
    public const QUEUED = 'queued';

    public const CREATED = 'created';

    public const IN_PRODUCTION = 'in_production';

    public const SHIPPED = 'shipped';

    public const PROBLEM = 'problem';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $attributes = ['status' => self::QUEUED, 'attempts' => 0];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Maps Lulu's print job status names to ours. */
    public static function fromLulu(string $status): string
    {
        return match (strtoupper($status)) {
            'SHIPPED' => self::SHIPPED,
            'IN_PRODUCTION', 'PRODUCTION_READY', 'PRODUCTION_DELAYED' => self::IN_PRODUCTION,
            'REJECTED', 'ERROR' => self::PROBLEM,
            'CANCELED', 'CANCELLED' => self::CANCELLED,
            default => self::CREATED,
        };
    }
}
