<?php

declare(strict_types=1);

namespace App\Domain\CompPlan;

use App\Support\Money\Money;
use InvalidArgumentException;

/**
 * Read-only, typed view of one compensation plan version's settings.
 * The commission engine only ever reads plan values through this class.
 */
final class CompPlan
{
    /** Who receives a share that a forfeited or unqualified member cannot take. */
    public const RECIPIENTS = ['roll_up', 'company', 'root'];

    public const MID_CYCLE_METHODS = ['difference', 'full', 'standalone'];

    /** Defaults for plan versions created before the rules section existed (v30 as first seeded). */
    public const RULE_DEFAULTS = [
        'forfeited_downline' => 'roll_up',
        'books_unqualified_upline' => 'roll_up',
        'clothing_unqualified_upline' => 'roll_up',
        'clothing_mid_cycle_method' => 'difference',
        'restart_purchase_pays' => false,
        'payout_minimum_cents' => 100,
        'kyc_required_for_payout' => true,
        'autoship_retry_days' => [2, 5],
        'autoship_reminder_days' => 3,
        'restart_reminder_days' => [14, 7, 3, 1],
        'shopify_manual_assign_days' => 14,
        // Sprint 25b · Whether clothing earnings need Books auto-ship on (true up to v30). From the 23 Dec
        // 2026 version a Books purchase in the cycle is enough; auto-ship is optional.
        'clothing_requires_autoship' => true,
        // Sprint 25d · Month-end retail bonus on customer clothing orders through a member's link or
        // website, in basis points (1000 = 10%), paid to that member only. 0 = off (up to v30).
        'retail_bonus_bps' => 0,
        // Joined on or before this day of the month: first retail bonus at the end of that month;
        // later: at the end of the next month.
        'retail_bonus_first_month_cutoff_day' => 10,
        // Whether customer (non-member) orders also pay the usual clothing commissions up the tree.
        // Off until William confirms his margin (MCS recommends on).
        'retail_orders_pay_upline' => false,
        // Sprint 29e · Monthly membership, for members who do not pay the annual fee up front (William, 27 Dec 2026).
        // The amount is TO BE CONFIRMED by William: 0 = monthly membership not offered.
        'monthly_fee_cents' => 0,
    ];

    /**
     * @param  array<string, mixed>  $settings
     */
    public function __construct(public readonly string $version, private readonly array $settings)
    {
        CompPlanValidator::assertValid($settings);
    }

    public function payableLevels(): int
    {
        return (int) $this->settings['payable_levels'];
    }

    public function rootMemberId(): int
    {
        return (int) $this->settings['root_member_id'];
    }

    public function booksPrice(): Money
    {
        return Money::cents((int) $this->settings['books']['price_cents']);
    }

    public function booksAmountForLevel(int $level): Money
    {
        $this->assertLevel($level);

        return Money::cents((int) $this->settings['books']['level_cents'][$level - 1]);
    }

    public function clothingQualifyingMinimum(): Money
    {
        return Money::cents((int) $this->settings['clothing']['qualifying_min_cents']);
    }

    /**
     * CP rank (1-13) for a member's cumulative clothing spend in the cycle, or null below CP1.
     */
    public function clothingRankForSpend(Money $spend): ?int
    {
        foreach ($this->clothingBrackets() as $bracket) {
            $max = $bracket['max_cents'];

            if ($spend->cents >= $bracket['min_cents'] && ($max === null || $spend->cents <= $max)) {
                return $bracket['rank'];
            }
        }

        return null;
    }

    public function clothingAmountFor(int $rank, int $level): Money
    {
        $this->assertLevel($level);

        foreach ($this->clothingBrackets() as $bracket) {
            if ($bracket['rank'] === $rank) {
                return Money::cents($bracket['level_cents'][$level - 1]);
            }
        }

        throw new InvalidArgumentException("Unknown clothing rank [CP{$rank}].");
    }

    public function deflationBracket(): Money
    {
        return Money::cents((int) $this->settings['deflation']['bracket_cents']);
    }

    /** @return list<int> */
    public function deflatedLevels(): array
    {
        return array_values(array_map('intval', $this->settings['deflation']['levels']));
    }

    public function cycleDays(): int
    {
        return (int) $this->settings['cycle']['days'];
    }

    public function restartWindowDays(): int
    {
        return (int) $this->settings['cycle']['restart_window_days'];
    }

    public function holdDays(): int
    {
        return (int) $this->settings['payouts']['hold_days'];
    }

    public function chargebackFee(): Money
    {
        return Money::cents((int) $this->settings['fees']['chargeback_fee_cents']);
    }

    public function shippingFor(bool $unitedStates): Money
    {
        return Money::cents((int) $this->settings['books'][$unitedStates ? 'shipping_us_cents' : 'shipping_international_cents']);
    }

    public function lumpSum(): Money
    {
        return Money::cents((int) $this->settings['fees']['lump_sum_cents']);
    }

    public function joinFee(): Money
    {
        return Money::cents((int) $this->settings['fees']['join_fee_cents']);
    }

    public function instalment(): Money
    {
        return Money::cents((int) $this->settings['fees']['instalment_cents']);
    }

    /** Sprint 29e · The monthly membership fee, or null while CNG has not set one (not offered). */
    public function monthlyFee(): ?Money
    {
        $cents = (int) $this->rule('monthly_fee_cents');

        return $cents > 0 ? Money::cents($cents) : null;
    }

    public function instalmentCount(): int
    {
        return (int) $this->settings['fees']['instalments'];
    }

    /** @return array<string, mixed> every business rule, with defaults filled in */
    public function rules(): array
    {
        return array_merge(self::RULE_DEFAULTS, (array) ($this->settings['rules'] ?? []));
    }

    public function rule(string $key): mixed
    {
        return $this->rules()[$key] ?? throw new InvalidArgumentException("Unknown plan rule [{$key}].");
    }

    /** @return list<int> */
    public function autoshipRetryDays(): array
    {
        return array_values(array_map('intval', (array) $this->rule('autoship_retry_days')));
    }

    /** @return list<int> */
    public function restartReminderDays(): array
    {
        return array_values(array_map('intval', (array) $this->rule('restart_reminder_days')));
    }

    /**
     * Prices shown to visitors and joiners (D0, D1), all integer cents.
     *
     * @return array{books_cents: int, shipping_us_cents: int, shipping_international_cents: int, lump_sum_cents: int, join_fee_cents: int, instalment_cents: int, instalments: int, monthly_cents: int|null}
     */
    public function publicPrices(): array
    {
        return [
            'books_cents' => (int) $this->settings['books']['price_cents'],
            'shipping_us_cents' => (int) $this->settings['books']['shipping_us_cents'],
            'shipping_international_cents' => (int) $this->settings['books']['shipping_international_cents'],
            'lump_sum_cents' => (int) $this->settings['fees']['lump_sum_cents'],
            'join_fee_cents' => (int) $this->settings['fees']['join_fee_cents'],
            'instalment_cents' => (int) $this->settings['fees']['instalment_cents'],
            'instalments' => (int) $this->settings['fees']['instalments'],
            'monthly_cents' => $this->monthlyFee()?->cents,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->settings;
    }

    /**
     * @return list<array{rank: int, min_cents: int, max_cents: int|null, level_cents: list<int>}>
     */
    private function clothingBrackets(): array
    {
        /** @var list<array{rank: int, min_cents: int, max_cents: int|null, level_cents: list<int>}> $brackets */
        $brackets = $this->settings['clothing']['brackets'];

        return $brackets;
    }

    private function assertLevel(int $level): void
    {
        if ($level < 1 || $level > $this->payableLevels()) {
            throw new InvalidArgumentException("Level [{$level}] is outside the payable levels.");
        }
    }
}
