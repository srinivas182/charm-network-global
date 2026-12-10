<?php

declare(strict_types=1);

namespace App\Domain\Security;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A signed-in browser session, so people can see where they are signed in and sign other
 * devices out. Works with any session store (Redis in production).
 *
 * @property int $id
 * @property int $user_id
 * @property string $session_hash
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $last_seen_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 */
final class UserSession extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
