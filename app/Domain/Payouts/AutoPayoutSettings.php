<?php

declare(strict_types=1);

namespace App\Domain\Payouts;

use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sprint 24b · Automatic payouts (A7): when the run happens, how much one member can be paid
 * without Finance, how much money Finance has put at the payout provider, and the pause switch.
 *
 * Operational settings, not comp plan values: the 13-day hold and the payout minimum stay in
 * the comp plan. Defaults (monthly on the 1st, $2,500 per member) are TO BE CONFIRMED by CNG.
 *
 * @phpstan-type Settings array{enabled: bool, paused: bool, frequency: 'monthly'|'weekly', day_of_month: int, weekday: int, auto_limit_cents: int, funded_cents: int, last_run_on: string|null}
 */
final class AutoPayoutSettings
{
    public const KEY = 'auto_payouts';

    public const DEFAULTS = [
        'enabled' => true,
        'paused' => false,
        'frequency' => 'monthly',
        'day_of_month' => 1,
        'weekday' => 5, // Friday (ISO 1 = Monday)
        'auto_limit_cents' => 250_000,
        'funded_cents' => 0,
        'last_run_on' => null,
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly PlatformClock $clock) {}

    /** @return Settings */
    public function get(): array
    {
        $saved = (array) (PlatformSetting::query()->find(self::KEY)->value ?? []);

        /** @var Settings */
        return array_replace(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    /** The next scheduled run on or after $from (platform dates). */
    public function nextRunOn(?CarbonImmutable $from = null): CarbonImmutable
    {
        $s = $this->get();
        $from = ($from ?? $this->clock->today())->startOfDay();

        if ($s['frequency'] === 'weekly') {
            $days = ($s['weekday'] - $from->dayOfWeekIso + 7) % 7;

            return $from->addDays($days);
        }

        $candidate = $from->setDay(min($s['day_of_month'], $from->daysInMonth));

        return $candidate->lessThan($from) ? $from->startOfMonth()->addMonth()->setDay($s['day_of_month']) : $candidate;
    }

    public function isDue(CarbonImmutable $today): bool
    {
        $s = $this->get();

        return $s['enabled'] && ! $s['paused'] && $s['last_run_on'] !== $today->toDateString() && $this->nextRunOn($today)->isSameDay($today);
    }

    /**
     * Saves the schedule, limit and pause switch. The caller has checked an SMS code.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values, string $reason, User $actor): void
    {
        $current = $this->get();
        $next = $current;

        if (array_key_exists('enabled', $values)) {
            $next['enabled'] = (bool) $values['enabled'];
        }
        if (array_key_exists('paused', $values)) {
            $next['paused'] = (bool) $values['paused'];
        }
        if (isset($values['frequency'])) {
            if (! in_array($values['frequency'], ['monthly', 'weekly'], true)) {
                throw new InvalidArgumentException('Choose monthly or weekly.');
            }
            $next['frequency'] = $values['frequency'];
        }
        if (isset($values['day_of_month'])) {
            $day = (int) $values['day_of_month'];
            if ($day < 1 || $day > 28) {
                throw new InvalidArgumentException('Choose a day from 1 to 28, so every month has it.');
            }
            $next['day_of_month'] = $day;
        }
        if (isset($values['weekday'])) {
            $day = (int) $values['weekday'];
            if ($day < 1 || $day > 7) {
                throw new InvalidArgumentException('Choose a weekday.');
            }
            $next['weekday'] = $day;
        }
        if (isset($values['auto_limit_cents'])) {
            $limit = (int) $values['auto_limit_cents'];
            if ($limit < 0 || $limit > 10_000_000) {
                throw new InvalidArgumentException('The automatic limit must be between $0 and $100,000.');
            }
            $next['auto_limit_cents'] = $limit;
        }

        $this->store($next);
        $this->audit->record('payouts.auto_settings_changed', self::KEY, $reason, ['from' => $this->describe($current), 'to' => $this->describe($next)], $actor);
    }

    /** Finance records money sent to the payout provider. The caller has checked an SMS code. */
    public function addFunding(int $cents, string $reference, User $actor): int
    {
        if ($cents < 1 || $cents > 100_000_000) {
            throw new InvalidArgumentException('Enter the amount you sent to the payout provider.');
        }

        return DB::transaction(function () use ($cents, $reference, $actor): int {
            PlatformSetting::query()->whereKey(self::KEY)->lockForUpdate()->first();
            $s = $this->get();
            $s['funded_cents'] += $cents;
            $this->store($s);
            $this->audit->record('payouts.funded', self::KEY, 'Funding reference '.$reference, ['added' => Money::cents($cents)->format(), 'funded' => Money::cents($s['funded_cents'])->format()], $actor);

            return $s['funded_cents'];
        });
    }

    /** Called by the run, inside its transaction. */
    public function afterRun(CarbonImmutable $today, int $spentCents): void
    {
        $s = $this->get();
        $s['funded_cents'] = max(0, $s['funded_cents'] - $spentCents);
        $s['last_run_on'] = $today->toDateString();
        $this->store($s);
    }

    /** @param Settings $s */
    private function store(array $s): void
    {
        PlatformSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => $s]);
    }

    /**
     * @param  Settings  $s
     * @return array<string, mixed>
     */
    private function describe(array $s): array
    {
        return [
            'enabled' => $s['enabled'],
            'paused' => $s['paused'],
            'schedule' => $s['frequency'] === 'weekly' ? 'weekly, day '.$s['weekday'] : 'monthly, day '.$s['day_of_month'],
            'auto_limit' => Money::cents($s['auto_limit_cents'])->format(),
        ];
    }
}
