<?php

declare(strict_types=1);

namespace App\Domain\Security;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $device_hash
 * @property string|null $trust_token_hash
 * @property CarbonImmutable|null $trusted_until
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $last_seen_at
 */
final class KnownDevice extends Model
{
    protected $table = 'known_devices';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['trusted_until' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime'];
    }
}
