<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $provider
 * @property string $event_id
 * @property string|null $type
 * @property string $payload_hash
 * @property string $status
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $processed_at
 */
final class WebhookEvent extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_FAILED = 'failed';

    protected $table = 'webhook_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
