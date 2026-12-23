<?php

declare(strict_types=1);

namespace App\Domain\CompPlan;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 25b/25d · CNG's change of 23 Dec 2026, published as a new plan version so earlier
 * commissions keep the rules they were worked out under (rule 2):
 *  - auto-ship is optional: a Books purchase in the cycle opens clothing earnings;
 *  - 10% month-end retail bonus on customer clothing orders through a member's link or website;
 *  - customer orders do not (yet) pay the tree: switch on in A10 once CNG confirms its margin.
 */
final class RetailFocusUpdate
{
    public const RULES = [
        'clothing_requires_autoship' => false,
        'retail_bonus_bps' => 1000,
        'retail_bonus_first_month_cutoff_day' => 10,
        'retail_orders_pay_upline' => false,
    ];

    /** Publishes the version (once). Returns its name, or null when there is no plan yet or it exists. */
    public static function apply(?CarbonImmutable $effectiveAt = null): ?string
    {
        return DB::transaction(function () use ($effectiveAt): ?string {
            $base = CompPlanVersion::query()->live()->orderByDesc('effective_at')->orderByDesc('id')->first();
            if ($base === null || CompPlanVersion::query()->where('notes', 'like', 'Sprint 25%')->exists()) {
                return null;
            }

            $settings = $base->settings;
            $settings['rules'] = array_merge(CompPlan::RULE_DEFAULTS, (array) ($settings['rules'] ?? []), self::RULES);
            new CompPlan('check', $settings); // validates

            $root = explode('.', $base->version)[0];
            $name = $root.'.'.(CompPlanVersion::query()->where('version', 'like', $root.'.%')->count() + 1);
            $at = $effectiveAt ?? CarbonImmutable::now();

            CompPlanVersion::query()->create([
                'version' => $name,
                'status' => CompPlanVersion::STATUS_LIVE,
                'effective_at' => $base->effective_at !== null && $at->isBefore($base->effective_at) ? $base->effective_at : $at,
                'activated_at' => now(),
                'settings' => $settings,
                'notes' => 'Sprint 25: CNG change request of 21–23 Dec 2026. Auto-ship optional for clothing; 10% month-end retail bonus; customer orders do not pay the tree until CNG switches it on.',
            ]);

            return $name;
        });
    }
}
