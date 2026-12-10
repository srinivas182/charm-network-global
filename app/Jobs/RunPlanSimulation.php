<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\CompPlan\Simulation\PlanSimulation;
use App\Domain\CompPlan\Simulation\SimulationRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Runs a comp plan simulation in the background; the screen shows its progress. */
final class RunPlanSimulation implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $simulationId) {}

    public function uniqueId(): string
    {
        return (string) $this->simulationId;
    }

    public function handle(SimulationRunner $runner): void
    {
        $sim = PlanSimulation::query()->find($this->simulationId);

        if ($sim !== null && $sim->status === PlanSimulation::QUEUED) {
            $runner->run($sim);
        }
    }
}
