<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Time buckets for dashboard charts: business days or months in the platform zone (America/New_York).
 * Rows are read as (UTC timestamp, integer amount) and summed per bucket, so money stays in cents.
 */
final class Buckets
{
    /** @var array<string, int> */
    private array $sums = [];

    /** @var list<string> */
    private array $keys = [];

    /** @param 'hour'|'day'|'month' $unit */
    public function __construct(private readonly PlatformClock $clock, private readonly CarbonImmutable $start, private readonly int $count, private readonly string $unit)
    {
        for ($i = 0; $i < $count; $i++) {
            $key = $this->key($this->step($start, $i));
            $this->keys[] = $key;
            $this->sums[$key] = 0;
        }
    }

    /** First local moment covered (inclusive), in UTC for queries. */
    public function from(): CarbonImmutable
    {
        return $this->start->utc();
    }

    /** First local moment after the last bucket, in UTC for queries. */
    public function until(): CarbonImmutable
    {
        return $this->step($this->start, $this->count)->utc();
    }

    /**
     * Sum $amount (a column or a raw "1" for counts) per bucket of $time.
     */
    public function fill(Builder $query, string $time, ?string $amount = null): self
    {
        $query->whereNotNull($time)->where($time, '>=', $this->from())->where($time, '<', $this->until())
            ->select($amount === null ? [$time.' as t'] : [$time.' as t', $amount.' as a'])
            ->orderBy($time)
            ->lazy(2000)
            ->each(function (object $row) use ($amount): void {
                /** @var object{t: string, a?: int|string|null} $row */
                $key = $this->key($this->clock->local(CarbonImmutable::parse($row->t, 'UTC')));
                if (array_key_exists($key, $this->sums)) {
                    $this->sums[$key] += $amount === null ? 1 : (int) ($row->a ?? 0);
                }
            });

        return $this;
    }

    /** @return list<int> */
    public function values(): array
    {
        return array_values($this->sums);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return $this->keys;
    }

    public function total(): int
    {
        return array_sum($this->sums);
    }

    private function step(CarbonImmutable $start, int $n): CarbonImmutable
    {
        return match ($this->unit) {
            'hour' => $start->addHours($n),
            'day' => $start->addDays($n),
            'month' => $start->addMonthsNoOverflow($n),
        };
    }

    private function key(CarbonImmutable $moment): string
    {
        return match ($this->unit) {
            'hour' => $moment->format('Y-m-d\TH:00'),
            'day' => $moment->toDateString(),
            'month' => $moment->format('Y-m'),
        };
    }
}
