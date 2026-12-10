<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Domain\CompPlan\CompPlanValidator;
use App\Domain\CompPlan\CompPlanVersion;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Publishes a simulated draft as the next plan version, exactly as simulated. It starts at the
 * beginning of a future business day (New York time); commissions already worked out keep the
 * version that applied to them.
 */
final class DraftPublisher
{
    public function __construct(private readonly AuditLogger $audit, private readonly PlatformClock $clock) {}

    public function publish(PlanDraft $draft, string $effectiveOn, string $reason, User $actor): CompPlanVersion
    {
        if ($draft->isPublished()) {
            throw new InvalidArgumentException("This draft was already published as {$draft->published_version}.");
        }

        $simulated = $draft->simulations()->where('status', PlanSimulation::DONE)
            ->where('created_at', '>=', $draft->updated_at)->exists();

        if (! $simulated) {
            throw new InvalidArgumentException('Run a simulation of the draft as it is now before publishing it.');
        }

        $start = CarbonImmutable::parse($effectiveOn, $this->clock->timezone())->startOfDay();

        if ($start->lte($this->clock->today())) {
            throw new InvalidArgumentException('Choose a start date from tomorrow onwards.');
        }

        CompPlanValidator::assertValid($draft->settings);

        return DB::transaction(function () use ($draft, $start, $reason, $actor): CompPlanVersion {
            $latest = CompPlanVersion::query()->live()->orderByDesc('effective_at')->orderByDesc('id')->lockForUpdate()->firstOrFail();

            if ($latest->effective_at !== null && $latest->effective_at->gte($start->utc())) {
                throw new InvalidArgumentException("Plan {$latest->version} already starts on or after that date. Choose a later date.");
            }

            $root = explode('.', $latest->version)[0];
            $name = $root.'.'.(CompPlanVersion::query()->where('version', 'like', $root.'.%')->count() + 1);

            $version = CompPlanVersion::create([
                'version' => $name,
                'status' => CompPlanVersion::STATUS_LIVE,
                'effective_at' => $start->utc(),
                'activated_at' => now(),
                'settings' => $draft->settings,
                'notes' => "Published from draft \"{$draft->name}\": {$reason}",
                'created_by' => $actor->id,
            ]);

            $draft->forceFill(['published_version' => $name])->save();

            $this->audit->record('comp_plan.published', $version, $reason, [
                'draft_id' => $draft->id, 'draft' => $draft->name, 'from_version' => $latest->version,
                'effective_at' => $start->toIso8601String(),
            ], $actor);

            return $version;
        });
    }
}
