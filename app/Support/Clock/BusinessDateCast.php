<?php

declare(strict_types=1);

namespace App\Support\Clock;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A business date (cycle start, renewal date, deadline …) stored as plain "Y-m-d".
 *
 * Laravel's date cast stores "Y-m-d 00:00:00", which on SQLite does not compare equal to
 * "Y-m-d". Storing one format everywhere keeps date queries (<=, =, IN) correct on every
 * database, and query-builder updates match what models write.
 *
 * @implements CastsAttributes<CarbonImmutable, CarbonImmutable|DateTimeInterface|string>
 */
final class BusinessDateCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        // Midnight in the platform time zone, so date arithmetic with PlatformClock::today() is exact.
        return $value === null ? null : CarbonImmutable::parse(substr((string) $value, 0, 10), app(PlatformClock::class)->timezone())->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 => substr($value, 0, 10),
            default => throw new InvalidArgumentException("Invalid business date for [{$key}]."),
        };
    }
}
