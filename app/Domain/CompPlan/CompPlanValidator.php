<?php

declare(strict_types=1);

namespace App\Domain\CompPlan;

use InvalidArgumentException;

/**
 * Structural checks a plan version must pass before it can be saved or go live:
 * required keys present, amounts non-negative, clothing brackets contiguous
 * with no gaps or overlaps, one amount per payable level.
 */
final class CompPlanValidator
{
    /**
     * @param  array<string, mixed>  $s
     *
     * @throws InvalidArgumentException
     */
    public static function assertValid(array $s): void
    {
        foreach (['payable_levels', 'root_member_id', 'books', 'clothing', 'deflation', 'cycle', 'payouts', 'fees'] as $key) {
            if (! array_key_exists($key, $s)) {
                throw new InvalidArgumentException("Comp plan is missing [{$key}].");
            }
        }

        $levels = (int) $s['payable_levels'];

        if ($levels < 1) {
            throw new InvalidArgumentException('Comp plan must pay at least one level.');
        }

        self::assertAmounts($s['books']['level_cents'] ?? null, $levels, 'books.level_cents');

        $previousMax = null;

        foreach ($s['clothing']['brackets'] ?? [] as $i => $bracket) {
            self::assertAmounts($bracket['level_cents'] ?? null, $levels, "clothing.brackets.{$i}.level_cents");

            if ($previousMax !== null && $bracket['min_cents'] !== $previousMax + 1) {
                throw new InvalidArgumentException("Clothing bracket CP{$bracket['rank']} must start 1 cent after the previous bracket ends.");
            }

            $isLast = $i === count($s['clothing']['brackets']) - 1;

            if (! $isLast && $bracket['max_cents'] === null) {
                throw new InvalidArgumentException("Only the top clothing bracket may be open-ended (CP{$bracket['rank']}).");
            }

            $previousMax = $bracket['max_cents'];
        }

        if ((int) ($s['deflation']['bracket_cents'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Deflation bracket size must be positive.');
        }

        foreach (['days', 'restart_window_days'] as $key) {
            if ((int) ($s['cycle'][$key] ?? 0) <= 0) {
                throw new InvalidArgumentException("cycle.{$key} must be positive.");
            }
        }

        self::assertRules($s['rules'] ?? []);

        if ((int) ($s['payouts']['hold_days'] ?? -1) < 0) {
            throw new InvalidArgumentException('payouts.hold_days cannot be negative.');
        }
    }

    /** @param array<string, mixed> $rules */
    private static function assertRules(array $rules): void
    {
        $choices = [
            'forfeited_downline' => CompPlan::RECIPIENTS,
            'books_unqualified_upline' => ['roll_up', 'company'],
            'clothing_unqualified_upline' => ['roll_up', 'company'],
            'clothing_mid_cycle_method' => CompPlan::MID_CYCLE_METHODS,
        ];

        if (array_key_exists('retail_bonus_bps', $rules) && (! is_int($rules['retail_bonus_bps']) || $rules['retail_bonus_bps'] < 0 || $rules['retail_bonus_bps'] > 3000)) {
            throw new InvalidArgumentException('rules.retail_bonus_bps must be between 0 and 3000 (0–30%).');
        }
        if (array_key_exists('retail_bonus_first_month_cutoff_day', $rules) && (! is_int($rules['retail_bonus_first_month_cutoff_day']) || $rules['retail_bonus_first_month_cutoff_day'] < 1 || $rules['retail_bonus_first_month_cutoff_day'] > 28)) {
            throw new InvalidArgumentException('rules.retail_bonus_first_month_cutoff_day must be a day from 1 to 28.');
        }

        foreach (['restart_purchase_pays', 'kyc_required_for_payout', 'clothing_requires_autoship', 'retail_orders_pay_upline'] as $flag) {
            if (array_key_exists($flag, $rules) && ! is_bool($rules[$flag])) {
                throw new InvalidArgumentException("rules.{$flag} must be true or false.");
            }
        }

        if (array_key_exists('monthly_fee_cents', $rules) && (! is_int($rules['monthly_fee_cents']) || $rules['monthly_fee_cents'] < 0 || $rules['monthly_fee_cents'] > 100000)) {
            throw new InvalidArgumentException('rules.monthly_fee_cents must be between 0 and 100000 (0 = not offered).');
        }
        if (array_key_exists('payout_minimum_cents', $rules) && (! is_int($rules['payout_minimum_cents']) || $rules['payout_minimum_cents'] < 1)) {
            throw new InvalidArgumentException('rules.payout_minimum_cents must be at least 1 cent.');
        }

        foreach ($choices as $key => $allowed) {
            if (array_key_exists($key, $rules) && ! in_array($rules[$key], $allowed, true)) {
                throw new InvalidArgumentException("rules.{$key} must be one of: ".implode(', ', $allowed).'.');
            }
        }

        foreach (['autoship_retry_days', 'restart_reminder_days'] as $key) {
            foreach ((array) ($rules[$key] ?? []) as $day) {
                if (! is_int($day) || $day < 1 || $day > 60) {
                    throw new InvalidArgumentException("rules.{$key} must be whole days between 1 and 60.");
                }
            }
        }
    }

    private static function assertAmounts(mixed $amounts, int $levels, string $path): void
    {
        if (! is_array($amounts) || count($amounts) !== $levels) {
            throw new InvalidArgumentException("{$path} must have exactly {$levels} amounts.");
        }

        foreach ($amounts as $amount) {
            if (! is_int($amount) || $amount < 0) {
                throw new InvalidArgumentException("{$path} amounts must be non-negative integer cents.");
            }
        }
    }
}
