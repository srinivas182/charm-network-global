<?php

declare(strict_types=1);

namespace App\Domain\Security;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A pending email or phone change (Sprint 24d).
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property string $value
 * @property string|null $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $completed_at
 */
final class ContactChange extends Model
{
    public const EMAIL = 'email';

    public const PHONE = 'phone';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }
}
