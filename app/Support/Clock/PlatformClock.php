<?php

declare(strict_types=1);

namespace App\Support\Clock;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The single source of "now" and business dates for the platform (ADR-0005).
 *
 * Timestamps are stored in UTC. Business rules — 30-day cycles, the 13-day
 * hold, restart windows, daily releases — are evaluated in the platform time
 * zone (config cng.timezone), so every member and report agrees on what
 * "today" is. Tests control time with CarbonImmutable::setTestNow().
 */
final class PlatformClock
{
    public function __construct(private readonly string $timezone) {}

    public function timezone(): string
    {
        return $this->timezone;
    }

    /** Current moment in the platform time zone. */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone);
    }

    /** Start of the current business day in the platform time zone. */
    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    /** Convert any stored (UTC) moment to the platform time zone. */
    public function local(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->timezone);
    }

    /** Business date (Y-m-d) of a moment, in the platform time zone. */
    public function businessDate(DateTimeInterface $moment): string
    {
        return $this->local($moment)->toDateString();
    }

    /**
     * Moment a held credit becomes withdrawable: the same local clock time
     * $days calendar days after the purchase (DST-safe, platform zone).
     */
    public function releaseAt(DateTimeInterface $purchasedAt, int $days): CarbonImmutable
    {
        return $this->local($purchasedAt)->addDays($days);
    }
}
