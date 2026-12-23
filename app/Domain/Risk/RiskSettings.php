<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Settings\PlatformSetting;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use InvalidArgumentException;

/** Thresholds for the fraud and abuse checks, and which rules hold payouts automatically. */
final class RiskSettings
{
    public const KEY = 'risk';

    public const DEFAULTS = [
        'max_accounts_per_card' => 1,
        'max_accounts_per_device' => 2,     // a shared family computer is normal
        'max_accounts_per_address' => 3,    // households
        'chargebacks' => 2,
        'chargeback_days' => 180,
        'join_burst_accounts' => 3,
        'join_burst_hours' => 24,
        'hold' => [
            'shared_tax_id' => true, 'self_referral' => true, 'chargebacks' => true,
            'shared_card' => false, 'shared_device' => false, 'shared_address' => false, 'join_burst' => false,
            'retail_disputed' => false, 'shared_retail_customer' => false,
        ],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{max_accounts_per_card: int, max_accounts_per_device: int, max_accounts_per_address: int, chargebacks: int, chargeback_days: int, join_burst_accounts: int, join_burst_hours: int, hold: array<string, bool>} */
    public function get(): array
    {
        $saved = (array) (PlatformSetting::query()->find(self::KEY)->value ?? []);
        $merged = array_replace_recursive(self::DEFAULTS, $saved);

        /** @var array{max_accounts_per_card: int, max_accounts_per_device: int, max_accounts_per_address: int, chargebacks: int, chargeback_days: int, join_burst_accounts: int, join_burst_hours: int, hold: array<string, bool>} */
        return $merged;
    }

    /** @param array<string, mixed> $values */
    public function save(array $values, string $reason, User $actor): void
    {
        $current = $this->get();
        $next = $current;

        foreach (['max_accounts_per_card', 'max_accounts_per_device', 'max_accounts_per_address', 'chargebacks', 'chargeback_days', 'join_burst_accounts', 'join_burst_hours'] as $key) {
            if (isset($values[$key])) {
                $v = (int) $values[$key];
                if ($v < 1 || $v > 3650) {
                    throw new InvalidArgumentException("{$key} must be between 1 and 3650.");
                }
                $next[$key] = $v;
            }
        }

        foreach (array_keys(RiskCase::RULES) as $rule) {
            if (isset($values['hold'][$rule])) {
                $next['hold'][$rule] = (bool) $values['hold'][$rule];
            }
        }

        PlatformSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => $next]);
        $this->audit->record('risk.settings_changed', null, $reason, ['from' => $current, 'to' => $next], $actor);
    }
}
