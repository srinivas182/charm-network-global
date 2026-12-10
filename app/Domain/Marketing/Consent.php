<?php

declare(strict_types=1);

namespace App\Domain\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One consent decision (append-only). The latest row per user and channel is the current state.
 *
 * @property int $id
 * @property int $user_id
 * @property string $channel
 * @property bool $granted
 * @property string|null $wording
 * @property string $source
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
final class Consent extends Model
{
    public const SMS = 'sms_marketing';

    public const EMAIL = 'email_marketing';

    public const CHANNELS = [self::SMS, self::EMAIL];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Consent records are append-only.'));
        self::deleting(fn () => throw new LogicException('Consent records are append-only.'));
    }
}
