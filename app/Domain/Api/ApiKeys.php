<?php

declare(strict_types=1);

namespace App\Domain\Api;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Creates, checks and revokes API keys (A24). Keys look like cng_ab12cd34_<40 characters>. */
final class ApiKeys
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $scopes
     * @return array{key: ApiKey, secret: string} the full key, to show once
     */
    public function create(string $name, array $scopes, ?CarbonImmutable $expiresAt, User $actor): array
    {
        $name = mb_substr(trim($name), 0, 80);
        $scopes = array_values(array_intersect(ApiScope::values(), $scopes));
        if ($name === '' || $scopes === []) {
            throw new InvalidArgumentException('Give the key a name and at least one permission.');
        }
        if (in_array(ApiScope::Contact->value, $scopes, true) && ! in_array(ApiScope::Members->value, $scopes, true)) {
            $scopes[] = ApiScope::Members->value;
        }
        if ($expiresAt !== null && $expiresAt->isPast()) {
            throw new InvalidArgumentException('Choose an expiry date in the future.');
        }

        $prefix = bin2hex(random_bytes(4));
        $full = 'cng_'.$prefix.'_'.bin2hex(random_bytes(20));
        $key = ApiKey::query()->create([
            'name' => $name, 'prefix' => $prefix, 'secret_hash' => hash('sha256', $full), 'scopes' => $scopes,
            'expires_at' => $expiresAt, 'created_by' => $actor->id,
        ]);
        $this->audit->record('api.key_created', $key, 'API key created: '.$name, ['scopes' => $scopes, 'expires_at' => $expiresAt?->toDateString()], $actor);

        return ['key' => $key, 'secret' => $full];
    }

    /** The usable key for a bearer token, or null. Compared in constant time. */
    public function find(string $token): ?ApiKey
    {
        if (preg_match('/^cng_([0-9a-f]{8})_[0-9a-f]{40}$/', $token, $m) !== 1) {
            return null;
        }
        $key = ApiKey::query()->where('prefix', $m[1])->first();

        return $key !== null && hash_equals($key->secret_hash, hash('sha256', $token)) && $key->isUsable() ? $key : null;
    }

    public function revoke(ApiKey $key, string $reason, User $actor): void
    {
        if ($key->revoked_at !== null) {
            return;
        }
        $key->forceFill(['revoked_at' => now()])->save();
        $this->audit->record('api.key_revoked', $key, $reason, ['name' => $key->name], $actor);
    }
}
