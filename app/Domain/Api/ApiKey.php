<?php

declare(strict_types=1);

namespace App\Domain\Api;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An API key created by CNG staff. Only a SHA-256 hash of the secret is stored; the full key is
 * shown once, when it is created.
 *
 * @property int $id
 * @property string $name
 * @property string $prefix
 * @property string $secret_hash
 * @property list<string> $scopes
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 */
final class ApiKey extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scopes' => 'array', 'expires_at' => 'immutable_datetime', 'last_used_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function allows(ApiScope $scope): bool
    {
        return in_array($scope->value, $this->scopes, true);
    }
}
