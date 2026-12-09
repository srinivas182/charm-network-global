<?php

declare(strict_types=1);

namespace App\Domain\CompPlan;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Changes the plan's business rules (A10) by publishing a new plan version that starts
 * at a chosen moment. Past and current versions are never edited (rule 2, ADR-0003), so
 * commissions already worked out keep the rule that applied to them.
 */
final class PlanRulesAmender
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $changes */
    public function amend(array $changes, CarbonImmutable $effectiveAt, string $reason, User $actor): CompPlanVersion
    {
        if ($effectiveAt->isPast()) {
            throw new InvalidArgumentException('Rule changes can only start now or in the future.');
        }

        return DB::transaction(function () use ($changes, $effectiveAt, $reason, $actor): CompPlanVersion {
            $base = $this->latest();
            $plan = $base->toPlan();
            $rules = array_merge($plan->rules(), array_intersect_key($changes, $plan->rules()));

            if ($rules === $plan->rules()) {
                throw new InvalidArgumentException('Nothing changed.');
            }

            $settings = $base->settings;
            $settings['rules'] = $rules;

            $version = CompPlanVersion::create([
                'version' => $this->nextName($base->version),
                'status' => CompPlanVersion::STATUS_LIVE,
                'effective_at' => $effectiveAt,
                'activated_at' => now(),
                'settings' => $settings,
                'notes' => 'Rule change: '.$reason,
            ]);

            $this->audit->record('comp_plan.rules_changed', $version, $reason, [
                'from_version' => $base->version,
                'changes' => array_diff_assoc(array_map('json_encode', $rules), array_map('json_encode', $plan->rules())),
                'effective_at' => $effectiveAt->toIso8601String(),
            ], $actor);

            return $version;
        });
    }

    /** The version with the latest start date: future rule changes build on each other. */
    private function latest(): CompPlanVersion
    {
        return CompPlanVersion::query()->live()->orderByDesc('effective_at')->orderByDesc('id')->firstOrFail();
    }

    private function nextName(string $base): string
    {
        $root = explode('.', $base)[0];
        $count = CompPlanVersion::query()->where('version', 'like', $root.'.%')->count();

        return $root.'.'.($count + 1);
    }
}
