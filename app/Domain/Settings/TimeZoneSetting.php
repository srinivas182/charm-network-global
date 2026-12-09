<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Commerce\Order;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/**
 * The single platform time zone (ADR-0005), set by the Owner on A10.
 *
 * Before the first paid order it can change at once. After that a change is scheduled
 * for the start of a future day in the new zone, so no open cycle, hold or report date
 * moves under anyone's feet. Members always see times in their own browser's zone.
 */
final class TimeZoneSetting
{
    private const KEY = 'timezone';

    public function __construct(private readonly AuditLogger $audit) {}

    /** The zone in force now (applies a scheduled change once its day has started). */
    public function current(): string
    {
        $setting = $this->read();
        $zone = (string) ($setting['zone'] ?? config('cng.timezone'));
        $next = $setting['next'] ?? null;

        if (is_array($next) && CarbonImmutable::parse((string) $next['from'])->isPast()) {
            return (string) $next['zone'];
        }

        return $zone;
    }

    /** @return array{zone: string, next: array{zone: string, from: string}|null, locked: bool} */
    public function describe(): array
    {
        $setting = $this->read();
        $next = $setting['next'] ?? null;
        $applied = is_array($next) && CarbonImmutable::parse((string) $next['from'])->isPast();

        return [
            'zone' => $this->current(),
            'next' => $applied || ! is_array($next) ? null : ['zone' => (string) $next['zone'], 'from' => (string) $next['from']],
            'locked' => $this->locked(),
        ];
    }

    public function change(string $zone, ?string $fromDate, string $reason, User $actor): void
    {
        if (! in_array($zone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('Choose a time zone from the list.');
        }

        $previous = $this->current();

        if (! $this->locked()) {
            $value = ['zone' => $zone, 'next' => null];
        } else {
            if ($fromDate === null) {
                throw new InvalidArgumentException('Orders exist, so choose the date the new time zone starts.');
            }

            $from = CarbonImmutable::parse($fromDate, $zone)->startOfDay();

            if (! $from->isAfter(CarbonImmutable::now($zone)->endOfDay())) {
                throw new InvalidArgumentException('The new time zone can start tomorrow at the earliest.');
            }

            $value = ['zone' => $previous, 'next' => ['zone' => $zone, 'from' => $from->utc()->toIso8601String()]];
        }

        PlatformSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => $value, 'updated_by' => $actor->id]);
        $this->audit->record('settings.timezone_changed', 'platform', $reason, ['from' => $previous] + $value, $actor);
    }

    public function locked(): bool
    {
        return Order::query()->where('status', Order::STATUS_PAID)->exists();
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        try {
            return (array) (PlatformSetting::query()->find(self::KEY)->value ?? []);
        } catch (QueryException) {
            return []; // first install, before migrations
        }
    }
}
