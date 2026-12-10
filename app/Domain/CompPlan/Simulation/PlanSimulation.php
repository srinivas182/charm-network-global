<?php

declare(strict_types=1);

namespace App\Domain\CompPlan\Simulation;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One "what-if" run of a draft over a period of real orders.
 *
 * @property int $id
 * @property int $plan_draft_id
 * @property CarbonImmutable $period_from
 * @property CarbonImmutable $period_to
 * @property string $status
 * @property int $progress
 * @property array<string, mixed>|null $summary
 * @property string|null $error
 * @property int|null $created_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property-read PlanDraft $draft
 * @property-read User|null $creator
 */
final class PlanSimulation extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'immutable_date', 'period_to' => 'immutable_date', 'summary' => 'array', 'progress' => 'integer',
            'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PlanDraft, $this> */
    public function draft(): BelongsTo
    {
        return $this->belongsTo(PlanDraft::class, 'plan_draft_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
